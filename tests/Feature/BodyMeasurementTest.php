<?php

use App\Models\BodyMeasurement;
use App\Models\FitnessGoalTarget;
use App\Models\FitnessPhase;
use App\Models\FitnessProfile;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

test('an existing account starts empty and can log weight alone without a profile, goal or phase', function () {
    $user = User::factory()->onboarded()->create();
    $this->actingAs($user)->get(route('fitness.body-progress'))->assertOk()->assertSeeText('No reading yet');
    $this->assertDatabaseEmpty('body_measurements');

    $page = Livewire::test('pages::fitness.body-progress')->call('newMeasurement')
        ->assertSet('values.weight_kg', null)
        ->set('values.weight_kg', '61.25')->call('saveMeasurement')->assertHasNoErrors()
        ->assertDispatched('toast-show', slots: ['text' => 'Measurements saved.']);

    $record = $user->bodyMeasurements()->sole();
    expect($record->weight_kg)->toBe('61.25')->and($record->waist_cm)->toBeNull();
    expect($record->toArray()['measurement_date'])->toBe($user->preferences->localDate()->toDateString());
    $this->assertDatabaseEmpty('fitness_profiles');
    $this->assertDatabaseEmpty('fitness_phases');
    $this->assertDatabaseEmpty('goals');
});

test('recent records can be edited and selecting their day loads existing fields and notes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-02 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $old = BodyMeasurement::factory()->for($user)->create([
        'measurement_date' => '2026-06-01', 'weight_kg' => '62.00', 'waist_cm' => '78.35',
        'neck_cm' => '33.25', 'notes' => '<b>Saved on day one</b>',
    ]);
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->set('measurementDate', '2026-06-01')->assertSet('editingMeasurementId', $old->id)
        ->assertSet('editorBaseline.values', fn (array $values): bool => $values['values.weight_kg'] === '62' && $values['notes'] === '<b>Saved on day one</b>')
        ->assertSet('values.weight_kg', '62')->assertSet('values.neck_cm', '33.25')
        ->assertSet('notes', '<b>Saved on day one</b>')->assertSeeText('A saved record was loaded for this date. You can edit its measurements.')
        ->assertSeeHtml('wire:key="measurement-section-upper" open')
        ->set('values.waist_cm', '')->set('values.right_upper_arm_cm', '29.25')
        ->call('saveMeasurement')->assertHasNoErrors()->assertSet('editorBaseline', null);

    expect($old->refresh()->waist_cm)->toBeNull()
        ->and($old->weight_kg)->toBe('62.00')
        ->and($old->neck_cm)->toBe('33.25')
        ->and($old->right_upper_arm_cm)->toBe('29.25')
        ->and($old->notes)->toBe('<b>Saved on day one</b>');
    $page->call('editMeasurement', $old->id)->assertSet('choosingDate', false)
        ->set('measurementDate', '2026-06-02')->call('saveMeasurement')->assertHasErrors(['measurementDate']);
    $this->assertDatabaseHas('body_measurements', ['id' => $old->id, 'measurement_date' => '2026-06-01']);
    $page->call('newMeasurement')->set('values.waist_cm', '75')->call('saveMeasurement')->assertHasNoErrors();
    expect($user->bodyMeasurements()->onDate('2026-06-02')->sole()->weight_kg)->toBeNull();
    $this->assertDatabaseCount('body_measurements', 2);
});

test('a notes-only record and clearing its final remaining measurement are rejected', function () {
    $user = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->call('saveMeasurement')->assertHasErrors(['values'])
        ->set('notes', 'A note without measurements')->call('saveMeasurement')->assertHasErrors(['values'])
        ->assertSeeText('Enter at least one measurement.');
    $this->assertDatabaseEmpty('body_measurements');
    $record = BodyMeasurement::factory()->for($user)->create();
    $page->call('editMeasurement', $record->id)->set('values.weight_kg', null)->call('saveMeasurement')->assertHasErrors(['values']);
    expect($record->refresh()->weight_kg)->toBe('65.00');
});

test('a newer same-second edit is preserved and a stale blank form can only recover by reloading', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-02 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $first = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement');
    $second = Livewire::test('pages::fitness.body-progress')->call('newMeasurement')->set('values.weight_kg', '85');
    $first->set('values.waist_cm', '78.12')->call('saveMeasurement')->assertHasNoErrors();
    $record = $user->bodyMeasurements()->sole();

    $second->call('saveMeasurement')->assertHasErrors(['record'])
        ->assertSeeText('A record already exists for this date. Reload the saved entry before editing.')
        ->call('reloadMeasurement')->assertSet('values.waist_cm', '78.12')->assertSet('values.weight_kg', null);
    $otherEditor = Livewire::test('pages::fitness.body-progress')->call('editMeasurement', $record->id);
    $second->set('values.weight_kg', '63.75')->call('saveMeasurement')->assertHasNoErrors();
    $otherEditor->set('values.waist_cm', '75')->call('saveMeasurement')->assertHasErrors(['record'])
        ->assertSeeText('This record was updated elsewhere. Reload the saved entry before editing.');
    expect($record->refresh()->weight_kg)->toBe('63.75')->and($record->waist_cm)->toBe('78.12');
    $this->assertDatabaseCount('body_measurements', 1);
});

test('measurements use canonical decimal limits and round-trip through the selected unit system', function (string $field, string $system, string $input, string $canonical) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => $system]);
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->set('values.'.$field, $input)->call('saveMeasurement')->assertHasNoErrors();

    $record = $user->bodyMeasurements()->sole();
    expect($record->getAttribute($field))->toBe($canonical);
    $page->call('editMeasurement', $record->id)->call('saveMeasurement')->assertHasNoErrors();
    expect($record->refresh()->getAttribute($field))->toBe($canonical);
})->with([
    'minimum metric weight' => ['weight_kg', 'metric', '20', '20.00'],
    'maximum metric weight' => ['weight_kg', 'metric', '500', '500.00'],
    'minimum metric waist' => ['waist_cm', 'metric', '30', '30.00'],
    'maximum metric waist' => ['waist_cm', 'metric', '300', '300.00'],
    'pounds' => ['weight_kg', 'imperial', '150.125', '68.10'],
    'lower pound bound' => ['weight_kg', 'imperial', '44.093', '20.00'],
    'upper inch bound' => ['waist_cm', 'imperial', '118.11', '300.00'],
    'inches' => ['waist_cm', 'imperial', '30.125', '76.52'],
    'other circumference minimum' => ['left_calf_cm', 'imperial', '0.394', '1.00'],
    'percentage minimum' => ['body_fat_percentage', 'imperial', '0.01', '0.01'],
    'percentage maximum' => ['body_fat_percentage', 'metric', '100', '100.00'],
]);

test('invalid or excess-precision inputs leave a daily record unsaved', function (string $field, string $system, mixed $value) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => $system]);
    Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->set('values.'.$field, $value)->call('saveMeasurement')->assertHasErrors(['values.'.$field]);
    $this->assertDatabaseEmpty('body_measurements');
})->with([
    'zero' => ['weight_kg', 'metric', '0'],
    'negative' => ['waist_cm', 'metric', '-40'],
    'nonfinite' => ['weight_kg', 'metric', 'Infinity'],
    'malformed' => ['chest_cm', 'metric', '75cm'],
    'scientific notation' => ['weight_kg', 'metric', '6e1'],
    'metric precision' => ['weight_kg', 'metric', '65.111'],
    'imperial precision' => ['neck_cm', 'imperial', '40.1234'],
    'percentage precision' => ['body_fat_percentage', 'imperial', '19.125'],
    'percentage above maximum' => ['body_fat_percentage', 'metric', '100.01'],
    'percentage zero' => ['body_fat_percentage', 'metric', '0'],
    'weight below minimum' => ['weight_kg', 'metric', '19.99'],
    'weight above maximum' => ['weight_kg', 'metric', '500.01'],
    'waist below minimum' => ['waist_cm', 'metric', '29.99'],
    'other circumference below minimum' => ['right_thigh_cm', 'metric', '0.99'],
    'other circumference above maximum' => ['hip_cm', 'metric', '300.01'],
    'pounds below the canonical minimum before rounding' => ['weight_kg', 'imperial', '44.092'],
    'inches above the canonical maximum before rounding' => ['waist_cm', 'imperial', '118.111'],
]);

test('optional sections expand for saved data and validation errors', function () {
    $user = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->assertDontSeeHtml('wire:key="measurement-section-lower" open')
        ->set('values.waist_cm', '76')->set('values.right_calf_cm', 'bad')->call('saveMeasurement')
        ->assertHasErrors(['values.right_calf_cm'])->assertSeeHtml('wire:key="measurement-section-lower" open')
        ->set('values.right_calf_cm', '32.5')->set('values.body_fat_percentage', '22.5')->call('saveMeasurement')->assertHasNoErrors();
    $page->call('editMeasurement', $user->bodyMeasurements()->sole()->id)
        ->assertSeeHtml('wire:key="measurement-section-lower" open')
        ->assertSeeHtml('wire:key="measurement-section-composition" open');
});

test('notes over the limit and unsupported measurement keys are rejected', function () {
    $user = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->set('values.weight_kg', '66')->set('notes', str_repeat('x', 2001))
        ->call('saveMeasurement')->assertHasErrors(['notes' => 'max'])
        ->set('notes', null)->set('values.height_cm', '170')->call('saveMeasurement')->assertHasErrors(['values' => 'array']);
    $this->assertDatabaseEmpty('body_measurements');
});

test('a stale unit preference rejects a save and reloading converts existing values without changing storage', function () {
    $user = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($user)->create();
    $record = BodyMeasurement::factory()->for($user)->create(['weight_kg' => '68.04', 'waist_cm' => '76.20']);
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('editMeasurement', $record->id)
        ->assertSet('values.waist_cm', '76.2');
    $preferences->update(['measurement_system' => 'imperial']);

    $page->set('values.waist_cm', '79')->call('saveMeasurement')->assertHasErrors(['record'])
        ->assertSeeText('Your measurement units changed. Reload the form before saving.');
    expect($record->refresh()->waist_cm)->toBe('76.20');
    $page->call('reloadMeasurement')->assertSet('formSystem', 'imperial')->assertSet('values.waist_cm', '30')
        ->call('saveMeasurement')->assertHasNoErrors();
    expect($record->refresh()->waist_cm)->toBe('76.20')->and($record->weight_kg)->toBe('68.04');
});

test('measurement dates use the local calendar and remain editable after a timezone shift', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-02T00:30:00+07:00'));
    $user = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($user)->create(['timezone' => 'Asia/Phnom_Penh']);
    $page = Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->assertSet('measurementDate', '2026-06-02')->set('values.weight_kg', '60')->call('saveMeasurement')->assertHasNoErrors();
    $record = $user->bodyMeasurements()->sole();
    $preferences->update(['timezone' => 'America/Los_Angeles']);
    $user->unsetRelation('preferences');

    $page->call('newMeasurement')->assertSet('measurementDate', '2026-06-01')
        ->set('measurementDate', '2026-06-03')->set('values.weight_kg', '64')->call('saveMeasurement')->assertHasErrors(['measurementDate'])
        ->assertSeeText('The measurement date cannot be in the future.')
        ->set('measurementDate', '0999-12-31')->call('saveMeasurement')->assertHasErrors(['measurementDate' => 'after_or_equal'])
        ->set('measurementDate', '2026-06-02')->assertSet('editingMeasurementId', $record->id)
        ->set('values.weight_kg', '60.5')->call('saveMeasurement')->assertHasNoErrors();
    expect($record->refresh()->measurement_date->toDateString())->toBe('2026-06-02')->and($record->weight_kg)->toBe('60.50');
    $this->assertDatabaseHas('body_measurements', ['id' => $record->id, 'measurement_date' => '2026-06-02']);
});

test('latest non-null measurements resolve independently by civil date and remain account-scoped', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-01', 'weight_kg' => '60', 'waist_cm' => '78']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'weight_kg' => '61']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-05-31', 'weight_kg' => '59', 'waist_cm' => '80', 'hip_cm' => '95']);
    BodyMeasurement::factory()->for($other)->create(['measurement_date' => '2026-06-03', 'weight_kg' => '90', 'body_fat_percentage' => '30']);

    $latest = BodyMeasurement::latestValuesFor($owner, [...BodyMeasurement::SUMMARY_FIELDS, 'hip_cm']);
    expect($latest['weight_kg']['value'])->toBe('61.00')
        ->and($latest['weight_kg']['date']->toDateString())->toBe('2026-06-02')
        ->and($latest['waist_cm']['value'])->toBe('78.00')
        ->and($latest['waist_cm']['date']->toDateString())->toBe('2026-06-01')
        ->and($latest['body_fat_percentage'])->toBeNull()
        ->and($latest['hip_cm']['value'])->toBe('95.00');
    expect(fn () => BodyMeasurement::latestValuesFor($owner, ['notes']))->toThrow(InvalidArgumentException::class);
    $this->actingAs($owner)->get(route('fitness.body-progress'))->assertOk()
        ->assertSeeText(['61', '02/06/2026', '78', '01/06/2026', 'No reading yet'])->assertDontSeeText('03/06/2026');
});

test('the recent list is limited to the latest five civil dates and shows reference height only when saved', function () {
    $user = User::factory()->onboarded()->create();
    FitnessProfile::factory()->for($user)->create(['height_cm' => '172.15']);
    foreach ([4, 7, 3, 2, 6, 5] as $day) {
        BodyMeasurement::factory()->for($user)->create(['measurement_date' => sprintf('2026-06-%02d', $day)]);
    }

    $this->actingAs($user)->get(route('fitness.body-progress'))->assertOk()
        ->assertSeeText(['Reference height', '172.15 cm'])
        ->assertSeeInOrder(['07/06/2026', '06/06/2026', '05/06/2026', '04/06/2026', '03/06/2026'])
        ->assertDontSeeText('02/06/2026');
});

test('phase context follows inclusive starts and exclusive ends without changing goals or phases', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-06 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $earlier = FitnessPhase::factory()->for($user)->ended('2026-06-05')->create(['title' => 'Earlier phase', 'start_date' => '2026-06-01']);
    $zero = FitnessPhase::factory()->for($user)->ended('2026-06-05')->create(['title' => 'Zero-day phase', 'start_date' => '2026-06-05']);
    $current = FitnessPhase::factory()->for($user)->create(['title' => 'Current block', 'start_date' => '2026-06-05']);
    $goal = Goal::factory()->for($user)->create(['kind' => 'body_weight']);
    $target = FitnessGoalTarget::factory()->for($goal)->create();
    $current->goals()->attach($goal);
    $storedGoal = $goal->refresh()->toArray();
    $storedTarget = $target->refresh()->toArray();
    $storedPhases = $user->fitnessPhases()->orderBy('id')->get()->toArray();

    Livewire::actingAs($user)->test('pages::fitness.body-progress')->call('newMeasurement')
        ->set('measurementDate', '2026-05-31')->assertDontSeeText('Fitness phase for this date')
        ->set('measurementDate', '2026-06-01')->assertSeeText($earlier->title)
        ->set('measurementDate', '2026-06-05')->assertSeeText($current->title)->assertDontSeeText([$zero->title, $earlier->title])
        ->set('values.weight_kg', '66')->call('saveMeasurement')->assertHasNoErrors();
    expect($goal->refresh()->toArray())->toBe($storedGoal)
        ->and($target->refresh()->toArray())->toBe($storedTarget)
        ->and($user->fitnessPhases()->orderBy('id')->get()->toArray())->toBe($storedPhases);
    $this->assertDatabaseHas('fitness_phase_goal', ['fitness_phase_id' => $current->id, 'goal_id' => $goal->id]);
});

test('daily uniqueness is scoped to the owner and account deletion only removes that owners data', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $date = '2026-06-02';
    $first = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => $date]);
    $second = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-03']);
    $foreign = BodyMeasurement::factory()->for($other)->create(['measurement_date' => $date]);

    expect(fn () => BodyMeasurement::factory()->for($owner)->create(['measurement_date' => $date]))
        ->toThrow(UniqueConstraintViolationException::class);
    $owner->delete();
    $this->assertModelMissing($first);
    $this->assertModelMissing($second);
    $this->assertModelExists($foreign);
    $this->assertDatabaseCount('body_measurements', 1);
});

test('guests and accounts with incomplete onboarding cannot open body progress', function () {
    $this->get(route('fitness.body-progress'))->assertRedirect(route('login'));
    Livewire::test('pages::fitness.body-progress')->assertForbidden();

    $this->actingAs(User::factory()->create())->get(route('fitness.body-progress'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.body-progress')->assertForbidden();
});

test('unverified accounts can save body measurements only in the local environment', function (string $environment) {
    $user = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($user);
    app()->detectEnvironment(fn (): string => $environment);

    if ($environment === 'local') {
        $this->get(route('fitness.body-progress'))->assertOk();
        Livewire::test('pages::fitness.body-progress')->call('newMeasurement')
            ->set('values.waist_cm', '72.5')->call('saveMeasurement')->assertHasNoErrors();
        $this->assertDatabaseHas('body_measurements', ['user_id' => $user->id, 'waist_cm' => 72.5]);
        expect($user->refresh()->email_verified_at)->toBeNull();
    } else {
        $this->get(route('fitness.body-progress'))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.body-progress')->assertForbidden();
        $this->assertDatabaseEmpty('body_measurements');
    }
})->with(['local', 'production', 'staging']);

test('private measurements cannot be read or edited by another account or from a stale mounted page', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $private = BodyMeasurement::factory()->for($owner)->create(['notes' => 'Private note', 'weight_kg' => '67.85']);
    $draft = Livewire::actingAs($owner)->test('pages::fitness.body-progress')->call('editMeasurement', $private->id)
        ->set('values.weight_kg', '77');

    $this->actingAs($other)->get(route('fitness.body-progress'))->assertOk()
        ->assertSeeText('No reading yet')->assertDontSeeText([$private->notes, '67.85']);
    Livewire::test('pages::fitness.body-progress')->call('editMeasurement', $private->id)->assertNotFound();
    $draft->call('saveMeasurement')->assertForbidden();
    expect($private->refresh()->weight_kg)->toBe('67.85');
    $this->assertDatabaseCount('body_measurements', 1);
});

test('workspace and dashboard visibility respect the body progress and parent settings without affecting records', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    BodyMeasurement::factory()->for($other)->create(['measurement_date' => '2026-06-03']);
    $link = 'href="'.route('fitness.body-progress').'"';
    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()->assertSeeHtml($link)
        ->assertSeeText('You have no measurement records yet.')->assertDontSeeText('03/06/2026');
    $own = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'notes' => 'Private notes']);
    $this->get(route('fitness.index'))->assertSeeText('Latest measurement date 02/06/2026')->assertDontSeeText($own->notes);

    $settings = Livewire::test('pages::settings.modules')->assertSet('visibility.body_progress', true)
        ->call('saveVisibility', 'body_progress', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertDontSeeHtml($link);
    $this->get(route('fitness.body-progress'))->assertOk()->assertSeeText('02/06/2026');
    $settings->call('saveVisibility', 'body_progress', true)->assertReturned(true)
        ->call('saveVisibility', 'health_fitness', false)->assertReturned(true);
    $this->get(route('dashboard'))->assertDontSeeHtml($link);
    Livewire::test('pages::settings.modules')->assertSet('visibility.body_progress', true)
        ->call('saveVisibility', 'health_fitness', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertSeeHtml($link);
    $this->get(route('dashboard'))->assertSeeHtml($link);
    $this->assertModelExists($own);
});

test('Khmer body progress localizes labels and validation while preserving personal notes', function () {
    $user = User::factory()->onboarded()->create(['locale' => 'km']);
    $this->actingAs($user)->get(route('fitness.body-progress'))->assertOk()
        ->assertSeeHtml('<html lang="km"')->assertSeeText('កត់ត្រារង្វាស់');
    Livewire::test('pages::fitness.body-progress')->call('newMeasurement')
        ->call('saveMeasurement')->assertHasErrors(['values'])->assertSeeText('បញ្ចូលរង្វាស់យ៉ាងតិចមួយ។')
        ->set('values.waist_cm', '73')->set('notes', 'Owner note')->call('saveMeasurement')->assertHasNoErrors()
        ->assertDispatched('toast-show', slots: ['text' => 'បានរក្សាទុករង្វាស់។']);
    Livewire::test('pages::fitness.body-progress')->call('editMeasurement', $user->bodyMeasurements()->sole()->id)
        ->assertSet('notes', 'Owner note');
});
