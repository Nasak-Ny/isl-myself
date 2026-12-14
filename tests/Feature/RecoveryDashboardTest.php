<?php

use App\Models\JournalEntry;
use App\Models\RecoveryEntry;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

test('the dashboard shows only the owners local recovery day and opens the existing editor', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T01:00:00+00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::RECOVERY, true);
    RecoveryEntry::factory()->for($other)->create(['recovery_date' => '2026-12-14', 'sleep_duration_seconds' => 79200]);
    $entries = RecoveryEntry::factory()->for($owner);
    $entries->create(['recovery_date' => '2026-12-15', 'sleep_duration_seconds' => 82800]);
    $entries->create(['recovery_date' => '2026-12-13', 'sleep_duration_seconds' => 39600]);

    $date = ['date' => '2026-12-14'];
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSeeText(["Today's recovery", 'No recovery check-in for this date.', 'Log a check-in'])
        ->assertSee(route('fitness.recovery', $date))->assertDontSeeText(['22 h 0 min', '23 h 0 min', '11 h 0 min']);
    $this->get(route('fitness.recovery', $date))->assertOk()->assertSeeText(['New recovery check-in', 'Save check-in']);
    $entries->create(['recovery_date' => '2026-12-14', 'sleep_duration_seconds' => 0, 'sleep_quality' => 4, 'notes' => 'Private recovery details']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->get(route('dashboard'))->assertOk()
        ->assertSeeText(['Recovery check-in is saved.', '0 h 0 min', '4 · Good', 'Not recorded', 'Edit recovery check-in'])
        ->assertDontSeeText(['Private recovery details', '22 h 0 min', '23 h 0 min', '11 h 0 min', 'Sleep duration trend']);
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'recovery_entries'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
    expect($queries->first())->not->toContain('notes', '*');
    expect($response['fitness']['recovery']['readings'])->toBe([
        'sleep_duration_seconds' => 0, 'sleep_quality' => 4, 'energy' => null, 'muscle_soreness' => null,
    ]);

    $editor = route('fitness.recovery', $date + ['edit' => '1']);
    $response->assertSee($editor);
    $this->get($editor)->assertOk()->assertSeeText(['Edit recovery check-in', 'Save check-in']);
    $this->assertDatabaseCount('recovery_entries', 4);
});

test('the fitness dashboard uses one inclusive seven-day recovery report and shows per-metric coverage', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T01:00:00+00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::RECOVERY, true);
    $entries = RecoveryEntry::factory()->for($owner);
    $entries->create(['recovery_date' => '2026-12-07', 'sleep_duration_seconds' => 72000]);
    $entries->create(['recovery_date' => '2026-12-15', 'sleep_duration_seconds' => 75600]);
    RecoveryEntry::factory()->for($other)->create(['recovery_date' => '2026-12-09', 'sleep_duration_seconds' => 79200, 'energy' => 1]);

    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()
        ->assertSeeText(['Logged on 0 of 7 days', 'No recovery check-ins in the selected period.']);
    $entries->create(['recovery_date' => '2026-12-12', 'sleep_duration_seconds' => null, 'notes' => 'Private notes-only day']);
    $this->get(route('fitness.index'))->assertOk()
        ->assertSeeText(['Logged on 1 of 7 days', 'No sleep duration recorded in the selected period.'])
        ->assertDontSeeText('Private notes-only day');

    $entries->create(['recovery_date' => '2026-12-08', 'sleep_duration_seconds' => 0, 'sleep_quality' => 2]);
    $entries->create(['recovery_date' => '2026-12-10', 'sleep_duration_seconds' => 21600, 'sleep_quality' => 5, 'energy' => 2]);
    $entries->create(['recovery_date' => '2026-12-13', 'sleep_duration_seconds' => null, 'energy' => 5, 'muscle_soreness' => 3]);
    $entries->create(['recovery_date' => '2026-12-14', 'sleep_duration_seconds' => 25200]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->get(route('fitness.index'))->assertOk()
        ->assertSeeText(['08/12/2026 – 14/12/2026', 'Logged on 5 of 7 days', 'Sleep duration trend', 'Recorded on 3 of 7 days',
            'Average sleep quality', 'Average energy', 'Average muscle soreness', '3.5 / 5', '3.0 / 5',
            'Recorded on 2 of 7 days', 'Recorded on 1 of 7 days', '0 h 0 min', 'Not recorded'])
        ->assertSee(route('fitness.recovery.analytics'))
        ->assertDontSeeText(['20 h 0 min', '21 h 0 min', '22 h 0 min', 'Private notes-only day']);
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'recovery_entries'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
    expect($queries->first())->not->toContain('notes', '*');

    $week = $response['fitness']['recovery']['week'];
    expect(array_column($week['sleep'], 'average'))->toBe([0.0, null, 21600.0, null, null, null, 25200.0])
        ->and($week['metrics']['sleep_quality'])->toBe(['average' => 3.5, 'days' => 2])
        ->and($week['metrics']['energy'])->toBe(['average' => 3.5, 'days' => 2])
        ->and($week['metrics']['muscle_soreness'])->toBe(['average' => 3.0, 'days' => 1]);
});

test('journal recovery uses the selected date without an existing journal entry and keeps notes private', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 09:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::RECOVERY, true);
    $date = ['date' => '2026-12-12'];
    RecoveryEntry::factory()->for($owner)->create(['recovery_date' => $date['date'], 'sleep_duration_seconds' => 0,
        'energy' => 2, 'notes' => 'Private own recovery note']);
    RecoveryEntry::factory()->for($owner)->create(['recovery_date' => '2026-12-15', 'sleep_duration_seconds' => 18000]);
    RecoveryEntry::factory()->for($other)->create(['recovery_date' => $date['date'], 'sleep_duration_seconds' => 79200, 'notes' => 'Private foreign recovery note']);

    $url = route('fitness.recovery', $date + ['edit' => '1']);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->actingAs($owner)->get(route('journal.index', $date))->assertOk()
        ->assertSeeText('No journal entry for this date.')->assertDontSeeText(['Private own recovery note', 'Private foreign recovery note']);
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'recovery_entries'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
    expect($queries->first())->not->toContain('notes', '*');
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $recovery = $document->querySelector('[data-daily-activity="recovery"]');
    expect($recovery->textContent)->toContain('0 h 0 min', '2 · Low', 'Not recorded')->not->toContain('22 h 0 min', '5 h 0 min');
    expect($recovery->querySelector('a')->getAttribute('href'))->toBe($url);
    $this->get($url)->assertOk()->assertSeeText('Save check-in');
    $this->get(route('journal.index', ['date' => '2026-12-11']))->assertSeeText('No recovery check-in for this date.')
        ->assertSee(route('fitness.recovery', ['date' => '2026-12-11']));
});

test('the journal keeps a saved recovery day accessible when a timezone change places it after local today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::RECOVERY, true);
    $date = ['date' => '2026-12-15'];
    JournalEntry::factory()->for($owner)->create(['journal_date' => $date['date']]);
    $url = route('journal.index', $date);

    $this->actingAs($owner)->get($url)->assertOk()->assertSeeText('មិនមានកំណត់ត្រាការស្តារកម្លាំងសម្រាប់ថ្ងៃនេះទេ។')
        ->assertDontSee(route('fitness.recovery', $date));
    RecoveryEntry::factory()->for($owner)->create(['recovery_date' => $date['date'], 'sleep_duration_seconds' => 0]);
    $editor = route('fitness.recovery', $date + ['edit' => '1']);
    $this->get($url)->assertSeeText(['កំណត់ត្រាការស្តារកម្លាំងត្រូវបានរក្សាទុក។', '0 ម៉ោង 0 នាទី'])->assertSee($editor);
    $this->get($editor)->assertOk()->assertSeeText('រក្សាទុកកំណត់ត្រា');
});

test('health and fitness renders recovery when it is the only visible module', function () {
    $owner = User::factory()->onboarded()->create();
    $registry = app(FeatureRegistry::class);
    foreach (array_keys(config('workspace.features')) as $module) {
        if (config('workspace.features.'.$module.'.parent') === FeatureRegistry::HEALTH_FITNESS) {
            $registry->setVisibility($owner, $module, $module === FeatureRegistry::RECOVERY);
        }
    }

    foreach (['dashboard', 'fitness.index'] as $route) {
        $response = $this->actingAs($owner)->get(route($route))->assertOk()->assertDontSeeText('No fitness modules are visible');
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $cards = $document->querySelectorAll('[data-fitness-module]');
        expect($cards->length)->toBe(1)
            ->and($cards->item(0)->getAttribute('data-fitness-module'))->toBe('recovery');
    }
});

test('all three recovery summaries skip record queries when visibility or read access is missing', function (string $restriction) {
    $owner = User::factory()->onboarded()->create();
    RecoveryEntry::factory()->for($owner)->create();
    $registry = app(FeatureRegistry::class);
    if ($restriction !== 'default hidden') {
        $registry->setVisibility($owner, FeatureRegistry::RECOVERY, true);
    }
    if ($restriction === 'parent hidden') {
        $registry->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, false);
    }
    if ($restriction === 'read denied') {
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [RecoveryEntry::class] ? false : null);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    foreach (['dashboard', 'fitness.index', 'journal.index'] as $route) {
        $this->actingAs($owner)->get(route($route))->assertOk()
            ->assertDontSeeHtml(['data-fitness-module="recovery"', 'data-daily-activity="recovery"']);
    }
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();
    expect($queries)->not->toContain('recovery_entries');
})->with(['default hidden', 'parent hidden', 'read denied']);
