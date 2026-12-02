<?php

use App\Models\BodyMeasurement;
use App\Models\FitnessGoalTarget;
use App\Models\FitnessPhase;
use App\Models\FitnessProfile;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Livewire\Livewire;

test('body progress links to private empty measurement history and back', function () {
    $owner = User::factory()->onboarded()->create();
    $this->actingAs($owner)->get(route('fitness.body-progress'))->assertOk()
        ->assertSee(route('fitness.body-progress.history'))->assertSeeText('View history');
    $this->get(route('fitness.body-progress.history'))->assertOk()
        ->assertSee(route('fitness.body-progress'))->assertSeeText(['Measurement History', 'Return to Body Progress', '0 records', 'You have no measurement records yet.']);
});

test('history paginates fifteen records by civil date and resets to the first page when the order changes', function () {
    $owner = User::factory()->onboarded()->create();
    for ($day = 17; $day > 0; $day--) {
        BodyMeasurement::factory()->for($owner)->create(['measurement_date' => sprintf('2026-06-%02d', $day)]);
    }
    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')
        ->assertSeeText('17 records')->assertSeeHtmlInOrder(['<time datetime="2026-06-17">17/06/2026</time>', '<time datetime="2026-06-16">16/06/2026</time>', '<time datetime="2026-06-03">03/06/2026</time>'])
        ->assertDontSeeText('02/06/2026');
    $page->call('gotoPage', 2)->assertSeeHtmlInOrder(['<time datetime="2026-06-02">02/06/2026</time>', '<time datetime="2026-06-01">01/06/2026</time>'])->assertDontSeeText('03/06/2026');
    $page->set('filterSort', 'oldest')->assertHasNoErrors()->assertSet('paginators.page', 1)
        ->assertSeeHtmlInOrder(['<time datetime="2026-06-01">01/06/2026</time>', '<time datetime="2026-06-02">02/06/2026</time>', '<time datetime="2026-06-15">15/06/2026</time>'])->assertDontSeeText('16/06/2026');
    $page->call('gotoPage', 2)->call('resetFilters')->assertSet('paginators.page', 1)->assertSet('filterSort', 'newest')
        ->assertSeeText('17/06/2026')->assertDontSeeText('02/06/2026');
});

test('the date range includes its endpoints and can be narrowed to a saved secondary reading', function () {
    $owner = User::factory()->onboarded()->create();
    foreach (range(1, 5) as $day) {
        BodyMeasurement::factory()->for($owner)->create([
            'measurement_date' => '2026-06-0'.$day,
            'neck_cm' => $day === 3 ? '39.65' : null,
        ]);
    }

    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')
        ->set('filterStart', '2026-06-02')->set('filterEnd', '2026-06-04')->assertHasNoErrors()
        ->assertSeeText('3 records')->assertSeeHtmlInOrder(['<time datetime="2026-06-04">04/06/2026</time>', '<time datetime="2026-06-03">03/06/2026</time>', '<time datetime="2026-06-02">02/06/2026</time>'])
        ->assertDontSeeText(['01/06/2026', '05/06/2026']);
    $page->set('filterField', 'neck_cm')->assertHasNoErrors()
        ->assertSeeText(['1 record', '39.65', '03/06/2026'])->assertDontSeeText(['02/06/2026', '04/06/2026']);
    $page->set('filterStart', '2026-06-04')->assertHasNoErrors()
        ->assertSeeText('No records match these filters.');
    $page->call('resetFilters')->assertSet('filterField', 'all')->assertSeeText('5 records');
});

test('invalid filters preserve the previous results', function (string $field, mixed $value, string $error, ?string $start) {
    $owner = User::factory()->onboarded()->create();
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history');
    if ($start !== null) {
        $page->set('filterStart', $start);
    }

    $page->set($field, $value)->assertHasErrors([$error])
        ->assertSet('filters.filterField', 'all')
        ->assertSeeText(['Showing results for the last valid filters.', '1 record', '02/06/2026']);
})->with([
    'invalid start' => ['filterStart', '2026-02-30', 'filterStart', null],
    'below database range' => ['filterStart', '0999-12-31', 'filterStart', null],
    'invalid end' => ['filterEnd', '04/06/2026', 'filterEnd', null],
    'reversed' => ['filterEnd', '2026-06-01', 'filterEnd', '2026-06-02'],
    'unsupported measurement' => ['filterField', 'notes', 'filterField', null],
    'invalid sort' => ['filterSort', 'updated_at', 'filterSort', null],
]);

test('correcting a reversed history range refreshes results without resetting valid filters', function () {
    $owner = User::factory()->onboarded()->create();
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-03']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-04']);

    Livewire::actingAs($owner)->test('pages::fitness.measurement-history')
        ->set('filterStart', '2026-06-03')
        ->set('filterEnd', '2026-06-02')->assertHasErrors('filterEnd')
        ->assertSeeText(['2 records', 'The end date must be on or after the start date.'])
        ->set('filterEnd', '2026-06-03')->assertHasNoErrors()
        ->assertSeeText(['1 record', '03/06/2026'])
        ->assertDontSeeText(['04/06/2026', 'Showing results for the last valid filters.'])
        ->set('filterStart', '')->set('filterEnd', '')->assertHasNoErrors()->assertSeeText('2 records');
});

test('owned phase filters apply inclusive starts and exclusive ends including zero-day and outside-phase dates', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $closed = FitnessPhase::factory()->for($owner)->ended('2026-06-04')->create(['start_date' => '2026-06-02', 'title' => 'Ended block']);
    $zero = FitnessPhase::factory()->for($owner)->ended('2026-06-05')->create(['start_date' => '2026-06-05', 'title' => 'Zero day']);
    $open = FitnessPhase::factory()->for($owner)->create(['start_date' => '2026-06-06', 'title' => 'Active block']);
    $foreign = FitnessPhase::factory()->for($other)->create(['start_date' => '2026-06-01', 'title' => 'Foreign phase']);
    foreach (range(1, 7) as $day) {
        BodyMeasurement::factory()->for($owner)->create([
            'measurement_date' => '2026-06-0'.$day,
            'waist_cm' => $day === 6 ? '79.25' : null,
        ]);
    }

    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')->assertDontSeeText('Foreign phase');
    $page->set('filterPhase', (string) $closed->id)->assertHasNoErrors()
        ->assertSeeText('2 records')->assertSeeHtmlInOrder(['<time datetime="2026-06-03">03/06/2026</time>', '<time datetime="2026-06-02">02/06/2026</time>'])->assertDontSeeText('04/06/2026');
    $page->set('filterPhase', (string) $zero->id)->assertHasNoErrors()->assertSeeText('0 records');
    $page->set('filterPhase', 'outside')->assertHasNoErrors()
        ->assertSeeText('3 records')->assertSeeHtmlInOrder(['<time datetime="2026-06-05">05/06/2026</time>', '<time datetime="2026-06-04">04/06/2026</time>', '<time datetime="2026-06-01">01/06/2026</time>']);
    $page->set('filterPhase', (string) $open->id)->assertHasNoErrors()->assertSeeText('2 records');
    $page->set('filterField', 'waist_cm')->set('filterStart', '2026-06-06')->set('filterEnd', '2026-06-06')->assertHasNoErrors()->assertSeeText(['1 record', '79.25'])->assertDontSeeText('07/06/2026');
    $page->set('filterPhase', (string) $foreign->id)->assertHasErrors(['filterPhase'])
        ->assertSet('filters.filterPhase', (string) $open->id)->assertSeeText('1 record');
    $this->assertDatabaseCount('body_measurements', 7);
});

test('details show only saved readings in account units, an owned phase, and escaped notes', function () {
    $owner = User::factory()->onboarded()->create();
    UserPreference::factory()->for($owner)->create(['measurement_system' => 'imperial']);
    FitnessPhase::factory()->for($owner)->create(['start_date' => '2026-06-01', 'title' => 'Current block']);
    $record = BodyMeasurement::factory()->for($owner)->create([
        'measurement_date' => '2026-06-02', 'weight_kg' => null, 'waist_cm' => '76.20',
        'body_fat_percentage' => '22.50', 'neck_cm' => '38.10', 'left_thigh_cm' => '50.80',
        'notes' => '<b>Private notes</b>',
    ]);
    Livewire::actingAs($owner)->test('pages::fitness.measurement-history')
        ->assertSeeText('Not recorded')->assertDontSeeText($record->notes)
        ->call('showDetails', $record->id)->assertSeeText([
            'Measurement details', '02/06/2026', 'Current block', 'Primary measurements', 'Body composition',
            'Reported body fat', 'Upper body', 'Lower body', '22.5', '30', '15', '20', 'in',
        ])->assertSee($record->notes)->assertDontSeeHtml($record->notes)
        ->assertSeeHtml('wire:key="history-details-waist_cm"')->assertDontSeeHtml('wire:key="history-details-weight_kg"');
});

test('history edits share validation conversion and protection against stale values and units', function () {
    $owner = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($owner)->create(['measurement_system' => 'imperial']);
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'weight_kg' => '68.04', 'waist_cm' => '76.20']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')->call('editMeasurement', $record->id)
        ->assertSet('choosingDate', false)->assertSet('values.waist_cm', '30');
    $page->set('values.waist_cm', 'invalid')->call('saveMeasurement')->assertHasErrors(['values.waist_cm'])
        ->set('values.waist_cm', '31')->call('saveMeasurement')->assertHasNoErrors();
    expect($record->refresh()->weight_kg)->toBe('68.04')->and($record->waist_cm)->toBe('78.74');

    $stale = Livewire::test('pages::fitness.measurement-history')->call('editMeasurement', $record->id);
    $page->call('editMeasurement', $record->id)->set('notes', 'Newer note')->call('saveMeasurement')->assertHasNoErrors();
    $stale->set('values.waist_cm', '32')->call('saveMeasurement')->assertHasErrors(['record'])
        ->call('reloadMeasurement')->assertSet('notes', 'Newer note');
    $preferences->update(['measurement_system' => 'metric']);
    $stale->call('saveMeasurement')->assertHasErrors(['record'])
        ->assertSeeText('Your measurement units changed. Reload the form before saving.');
    expect($record->refresh()->waist_cm)->toBe('78.74')->and($record->notes)->toBe('Newer note');
});

test('correcting a backdate preserves the record and updates chronology and phase context', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    $owner = User::factory()->onboarded()->create();
    $prior = FitnessPhase::factory()->for($owner)->ended('2026-06-03')->create(['start_date' => '2026-06-01', 'title' => 'Earlier phase']);
    $next = FitnessPhase::factory()->for($owner)->create(['start_date' => '2026-06-03', 'title' => 'Following phase']);
    $goal = Goal::factory()->for($owner)->create(['kind' => 'body_weight']);
    $target = FitnessGoalTarget::factory()->for($goal)->create();
    $next->goals()->attach($goal);
    $record = BodyMeasurement::factory()->for($owner)->create([
        'measurement_date' => '2026-06-10', 'weight_kg' => '67.25', 'left_thigh_cm' => '50.50', 'notes' => 'Keep this note',
    ]);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-08', 'weight_kg' => '65']);
    $before = Arr::except($record->refresh()->getRawOriginal(), ['measurement_date', 'updated_at']);
    $goalState = $goal->refresh()->getRawOriginal();
    $targetState = $target->refresh()->getRawOriginal();
    $phases = $owner->fitnessPhases()->orderBy('id')->get()->toArray();
    $this->travel(1)->minutes();

    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')
        ->call('confirmDateCorrection', $record->id)->assertSeeText('Measurement recorded on 10/06/2026.')
        ->set('correctedDate', '2026-06-02')->call('correctDate')->assertHasNoErrors()
        ->assertDispatched('toast-show', slots: ['text' => 'Measurement date corrected.'])
        ->assertSeeHtmlInOrder(['<time datetime="2026-06-08">08/06/2026</time>', '<time datetime="2026-06-02">02/06/2026</time>'])->assertDontSeeText('10/06/2026');
    $page->set('filterPhase', (string) $prior->id)->assertHasNoErrors()->assertSeeText('1 record')
        ->call('showDetails', $record->id)->assertSeeText('Fitness phase for this date');
    expect($record->refresh()->measurement_date->toDateString())->toBe('2026-06-02')
        ->and(Arr::except($record->getRawOriginal(), ['measurement_date', 'updated_at']))->toBe($before)
        ->and($record->updated_at->toDateTimeString())->toBe('2026-06-15 12:01:00')
        ->and($goal->refresh()->getRawOriginal())->toBe($goalState)
        ->and($target->refresh()->getRawOriginal())->toBe($targetState)
        ->and($owner->fitnessPhases()->orderBy('id')->get()->toArray())->toBe($phases);
    $this->assertDatabaseHas('fitness_phase_goal', ['fitness_phase_id' => $next->id, 'goal_id' => $goal->id]);
    $this->get(route('fitness.index'))->assertSeeText('Latest measurement date 08/06/2026');
});

test('civil date correction rejects occupied future and invalid dates atomically', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-06T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02']);
    $occupied = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-03', 'weight_kg' => '80']);
    $state = $record->refresh()->getRawOriginal();
    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')->call('confirmDateCorrection', $record->id);
    $page->set('correctedDate', '2026-06-03')->call('correctDate')->assertHasErrors(['correctedDate'])
        ->assertSeeText('A measurement record already exists on this date. Choose a different date.');
    $page->set('correctedDate', '2026-06-06')->call('correctDate')->assertHasErrors(['correctedDate'])
        ->assertSeeText('The measurement date cannot be in the future.');
    $page->set('correctedDate', '2026-02-30')->call('correctDate')->assertHasErrors(['correctedDate' => 'date_format']);
    expect($record->refresh()->getRawOriginal())->toBe($state)->and($occupied->refresh()->weight_kg)->toBe('80.00');
    $this->assertDatabaseCount('body_measurements', 2);
});

test('submitting the unchanged date is a no-op even after a timezone shift', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-06T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-06']);
    $state = $record->refresh()->getRawOriginal();
    $this->travel(1)->minutes();

    $page = Livewire::actingAs($owner)->test('pages::fitness.measurement-history');
    for ($submission = 0; $submission < 2; $submission++) {
        $page->call('confirmDateCorrection', $record->id)->call('correctDate')->assertHasNoErrors()
            ->assertDispatched('toast-show', slots: ['text' => 'The measurement date is unchanged.']);
    }
    expect($record->refresh()->getRawOriginal())->toBe($state);
});

test('a corrected date invalidates an open editor and the editor can reload the same record at its new day', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-06 12:00:00'));
    $owner = User::factory()->onboarded()->create();
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-06']);
    $editor = Livewire::actingAs($owner)->test('pages::fitness.body-progress')->call('newMeasurement');
    Livewire::test('pages::fitness.measurement-history')->call('confirmDateCorrection', $record->id)
        ->set('correctedDate', '2026-06-05')->call('correctDate')->assertHasNoErrors();
    $editor->set('values.weight_kg', '70')->call('saveMeasurement')->assertHasErrors(['record'])
        ->call('reloadMeasurement')->assertSet('measurementDate', '2026-06-05')->assertSet('values.weight_kg', '65');
    expect($record->refresh()->weight_kg)->toBe('65.00');
});

test('date correction and deletion both reject a stale confirmation and preserve newer edits', function () {
    $owner = User::factory()->onboarded()->create();
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02']);
    $correction = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')->call('confirmDateCorrection', $record->id)
        ->set('correctedDate', '2026-06-01');
    $deletion = Livewire::test('pages::fitness.measurement-history')->call('confirmDeletion', $record->id);
    Livewire::test('pages::fitness.body-progress')->call('editMeasurement', $record->id)
        ->set('notes', 'Saved elsewhere')->call('saveMeasurement')->assertHasNoErrors();
    $correction->call('correctDate')->assertHasErrors(['record'])->assertSeeText('This record changed elsewhere.');
    $deletion->call('deleteRecord')->assertHasErrors(['record'])->assertSeeText('This record changed elsewhere.');
    expect($record->refresh()->notes)->toBe('Saved elsewhere')->and($record->measurement_date->toDateString())->toBe('2026-06-02');
});

test('deletion requires confirmation and updates latest readings and the workspace date', function () {
    $owner = User::factory()->onboarded()->create();
    $profile = FitnessProfile::factory()->for($owner)->create();
    $older = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-01', 'weight_kg' => '61', 'notes' => 'Older entry']);
    $latest = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'weight_kg' => '62', 'body_fat_percentage' => '20']);

    Livewire::actingAs($owner)->test('pages::fitness.measurement-history')->call('deleteRecord')->assertNotFound();
    $page = Livewire::test('pages::fitness.measurement-history')->call('confirmDeletion', $latest->id)
        ->assertSeeText(['Measurement recorded on 02/06/2026.', 'This permanently removes all measurements and notes for this date.']);
    $this->assertModelExists($latest);
    $page->call('closeConfirmation')->assertSet('confirmation', null);
    $this->assertModelExists($latest);
    $duplicate = Livewire::test('pages::fitness.measurement-history')->call('confirmDeletion', $latest->id);
    $page->call('confirmDeletion', $latest->id)->call('deleteRecord')->assertHasNoErrors()
        ->assertDispatched('toast-show', slots: ['text' => 'Measurement record deleted.'])
        ->assertSeeText('1 record')->assertDontSeeText('02/06/2026');
    $duplicate->call('deleteRecord')->assertNotFound();
    $this->assertModelMissing($latest);
    $this->assertModelExists($profile);
    expect($older->refresh()->notes)->toBe('Older entry');
    $this->get(route('fitness.body-progress'))->assertSeeText(['61', '01/06/2026', 'No reading yet'])->assertDontSeeText('02/06/2026');
    $this->get(route('fitness.index'))->assertSeeText('Latest measurement date 01/06/2026');
    $page->call('confirmDeletion', $older->id)->call('deleteRecord')->assertHasNoErrors()
        ->assertSeeText('You have no measurement records yet.');
    expect(BodyMeasurement::latestValuesFor($owner, BodyMeasurement::SUMMARY_FIELDS))
        ->toBe(['weight_kg' => null, 'waist_cm' => null, 'body_fat_percentage' => null]);
    $this->get(route('fitness.body-progress'))->assertSeeText('No reading yet')->assertDontSeeText('01/06/2026');
});

test('deleting the last row on the last page returns the user to the preceding page', function () {
    $owner = User::factory()->onboarded()->create();
    $oldest = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-01']);
    for ($day = 2; $day <= 16; $day++) {
        BodyMeasurement::factory()->for($owner)->create(['measurement_date' => sprintf('2026-06-%02d', $day)]);
    }
    Livewire::actingAs($owner)->test('pages::fitness.measurement-history')->call('gotoPage', 2)
        ->assertSeeText('01/06/2026')->call('confirmDeletion', $oldest->id)->call('deleteRecord')->assertHasNoErrors()
        ->assertSet('paginators.page', 1)->assertSeeText(['15 records', '16/06/2026'])->assertDontSeeText('01/06/2026');
});

test('guests and accounts with incomplete onboarding cannot access measurement history', function () {
    $this->get(route('fitness.body-progress.history'))->assertRedirect(route('login'));
    Livewire::test('pages::fitness.measurement-history')->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('fitness.body-progress.history'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.measurement-history')->assertForbidden();
});

test('unverified users can access history and manage records only in local development', function (string $environment) {
    $owner = User::factory()->unverified()->onboarded()->create();
    $record = BodyMeasurement::factory()->for($owner)->create();
    $this->actingAs($owner);
    app()->detectEnvironment(fn (): string => $environment);

    if ($environment === 'local') {
        $this->get(route('fitness.body-progress.history'))->assertOk();
        Livewire::test('pages::fitness.measurement-history')->call('confirmDeletion', $record->id)
            ->call('deleteRecord')->assertHasNoErrors();
        $this->assertModelMissing($record);
        expect($owner->refresh()->email_verified_at)->toBeNull();
    } else {
        $this->get(route('fitness.body-progress.history'))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.measurement-history')->assertForbidden();
        $this->assertModelExists($record);
    }
})->with(['local', 'staging', 'production']);

test('foreign records are absent from history and return 404 for every record action', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $foreign = BodyMeasurement::factory()->for($other)->create(['measurement_date' => '2026-06-20', 'notes' => 'Other account note']);
    $this->actingAs($owner)->get(route('fitness.body-progress.history'))->assertOk()
        ->assertSeeText('0 records')->assertDontSeeText(['20/06/2026', 'Other account note']);

    foreach (['showDetails', 'editMeasurement', 'confirmDateCorrection', 'confirmDeletion'] as $action) {
        Livewire::test('pages::fitness.measurement-history')->call($action, $foreign->id)->assertNotFound();
    }
    $this->assertModelExists($foreign);
});

test('stale confirmations from a different mounted account cannot mutate either account', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02']);
    $correction = Livewire::actingAs($owner)->test('pages::fitness.measurement-history')
        ->call('confirmDateCorrection', $record->id)->set('correctedDate', '2026-06-01');
    $deletion = Livewire::test('pages::fitness.measurement-history')->call('confirmDeletion', $record->id);
    Livewire::actingAs($other);

    $correction->call('correctDate')->assertForbidden();
    $deletion->call('deleteRecord')->assertForbidden();
    expect($record->refresh()->measurement_date->toDateString())->toBe('2026-06-02');
    $this->assertDatabaseCount('body_measurements', 1);
});

test('history uses the existing module visibility and renders Khmer routes, filters, and feedback', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $record = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02']);
    $this->actingAs($owner);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::BODY_PROGRESS, false);

    $this->get(route('fitness.index'))->assertDontSee(route('fitness.body-progress'));
    $this->get(route('fitness.body-progress'))->assertOk()->assertSee(route('fitness.body-progress.history'))->assertSeeText('មើលប្រវត្តិ');
    $this->get(route('fitness.body-progress.history'))->assertOk()->assertSeeHtml('<html lang="km"')
        ->assertSeeText(['ប្រវត្តិរង្វាស់', 'ត្រងរង្វាស់', '1 កំណត់ត្រា', '02/06/2026'])
        ->assertDontSeeText('អនុវត្តតម្រង');
    Livewire::test('pages::fitness.measurement-history')->call('confirmDeletion', $record->id)->call('deleteRecord')
        ->assertHasNoErrors()->assertDispatched('toast-show', slots: ['text' => 'បានលុបកំណត់ត្រារង្វាស់។']);
});
