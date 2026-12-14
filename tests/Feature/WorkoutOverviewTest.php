<?php

use App\Models\CardioActivity;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('workout summaries and their queries follow independent module visibility on every overview', function (bool $strength, bool $cardio) {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::WORKOUTS, $strength);
    $registry->setVisibility($owner, FeatureRegistry::CARDIO, $cardio);
    WorkoutSession::factory()->for($owner)->completed()->create();
    CardioActivity::factory()->for($owner)->create();

    $this->actingAs($owner);
    DB::enableQueryLog();
    foreach (['fitness.workouts.overview', 'dashboard', 'fitness.index', 'journal.index'] as $route) {
        DB::flushQueryLog();
        $response = $this->get(route($route))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
        $attribute = $route === 'journal.index' ? 'data-daily-activity' : 'data-fitness-module';
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $navigation = $document->querySelector('[data-workouts-navigation]');

        expect($document->querySelector('['.$attribute.'="workouts"]') !== null)->toBe($strength)
            ->and($document->querySelector('['.$attribute.'="cardio"]') !== null)->toBe($cardio)
            ->and(str_contains($queries, 'workout_sessions'))->toBe($strength)
            ->and(str_contains($queries, 'cardio_activities'))->toBe($cardio)
            ->and($navigation !== null)->toBe($strength || $cardio);
        if ($navigation !== null) {
            expect($navigation->querySelector('a[href="'.route('fitness.workouts.overview').'"]'))->not->toBeNull()
                ->and($navigation->querySelector('a[href="'.route('fitness.workouts').'"]') !== null)->toBe($strength)
                ->and($navigation->querySelector('a[href="'.route('fitness.workouts.cardio').'"]') !== null)->toBe($cardio);
        }
    }
    DB::disableQueryLog();

    if (! $strength && ! $cardio) {
        $this->get(route('fitness.workouts.overview'))->assertSeeText('No workout modules are visible');
        $this->get(route('fitness.workouts'))->assertOk()->assertSeeText('Start empty workout');
        $this->get(route('fitness.workouts.cardio.history'))->assertOk()->assertSeeText('Activities found: 1');
    }
})->with([
    'both visible' => [true, true],
    'strength only' => [true, false],
    'cardio only' => [false, true],
    'both hidden' => [false, false],
]);

test('workouts overview and dashboards share separate owner totals and the existing strength resume destination', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12T01:00:00+00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles', 'measurement_system' => 'imperial']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::CARDIO, true);

    $activities = CardioActivity::factory()->for($owner);
    $run = $activities->create(['activity_date' => '2026-12-11', 'distance_metres' => 5000, 'duration_seconds' => 1800]);
    $rope = $activities->create(['activity_date' => '2026-12-05', 'activity_type' => 'skipping_rope', 'activity_count' => 720, 'duration_seconds' => 300]);
    $boxing = $activities->create(['activity_date' => '2026-11-12', 'activity_type' => 'boxing', 'activity_count' => 4, 'duration_seconds' => 60]);
    $activities->create(['activity_date' => '2026-11-11']);
    $activities->create(['activity_date' => '2026-12-12', 'activity_type' => 'cycling']);
    CardioActivity::factory()->for($other)->create(['activity_date' => '2026-12-11', 'distance_metres' => 99000]);

    $active = WorkoutSession::factory()->for($owner)->create(['name' => 'Active upper body', 'workout_date' => '2026-12-11']);
    WorkoutSession::factory()->for($owner)->completed()->create(['name' => 'Completed lower body', 'workout_date' => '2026-12-11']);
    WorkoutSession::factory()->for($other)->completed()->create(['name' => 'Another account session', 'workout_date' => '2026-12-11']);

    $this->actingAs($owner);
    foreach ([
        ['dashboard', 'fitness', 2, 2100, [$run->id]],
        ['fitness.index', 'fitness', 3, 2160, [$run->id, $rope->id, $boxing->id]],
        ['fitness.workouts.overview', 'training', 3, 2160, [$run->id, $rope->id, $boxing->id]],
    ] as [$route, $data, $count, $duration, $ids]) {
        $response = $this->get(route($route))->assertOk()
            ->assertSeeText(['Active upper body', 'Completed lower body', 'Resume workout', '3.107 mi'])
            ->assertSee(route('fitness.workouts.show', $active))
            ->assertSee(route('fitness.workouts.cardio.analytics'))
            ->assertDontSeeText(['Another account session', 'Cycling']);
        $summary = $response[$data];

        expect($summary['workouts']['count'])->toBe(1)
            ->and($summary['cardio']['preview'])->toMatchArray(['activities' => $count, 'activeDays' => $count, 'duration' => $duration])
            ->and(array_column($summary['cardio']['preview']['recent'], 'id'))->toBe($ids);
    }

    $this->get(route('fitness.workouts'))->assertOk()->assertSeeText(['Active upper body', 'Resume workout'])
        ->assertDontSeeText('Start empty workout');
    $this->assertDatabaseCount('workout_sessions', 3);
});

test('journal cardio follows the selected civil date and limits its previews independently of totals', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 10:00', 'Asia/Phnom_Penh'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::CARDIO, true);
    $day = '2026-12-13';
    $activities = CardioActivity::factory()->for($owner)->state(['activity_date' => $day, 'duration_seconds' => 60]);
    $activities->create(['activity_type' => 'cycling', 'distance_metres' => 3000]);
    $activities->create(['activity_type' => 'skipping_rope', 'activity_count' => 42]);
    $activities->create(['activity_type' => 'walking', 'distance_metres' => 100]);
    $activities->create(['activity_type' => 'boxing', 'activity_count' => 2]);
    $activities->for($other)->create(['activity_type' => 'cycling', 'distance_metres' => 99000]);
    WorkoutSession::factory()->for($owner)->completed()->create(['workout_date' => $day, 'name' => 'Journal strength session']);

    $response = $this->actingAs($owner)->get(route('journal.index', ['date' => $day]))->assertOk();
    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $card = $document->querySelector('[data-daily-activity="cardio"]');
    expect($card->textContent)->toContain('4 cardio activities', '0:04:00', 'Showing 3 of 4 cardio activities.', 'Boxing', 'Walking', 'Skipping rope')
        ->not->toContain('Cycling', '99 km', 'Journal strength session')
        ->and($document->querySelector('[data-daily-activity="workouts"]')->textContent)->toContain('Journal strength session');

    $this->get(route('journal.index'))->assertOk()->assertSeeText('No cardio activities for this date.')
        ->assertDontSeeText('Journal strength session');
});

test('cardio log shortcut reuses the existing editor without writing and honors visibility and authorization', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $link = route('fitness.workouts.cardio', ['action' => 'log']);
    $registry = app(FeatureRegistry::class);

    $this->get(route('fitness.workouts.overview'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('fitness.workouts.overview'))->assertRedirect(route('onboarding.index'));
    $this->actingAs($owner)->get($link)->assertOk()->assertDontSeeHtml('wire:init="newActivity"');

    $registry->setVisibility($owner, FeatureRegistry::CARDIO, true);
    $this->get(route('fitness.workouts.overview'))->assertOk()->assertSeeHtml('href="'.$link.'"')
        ->assertSeeText(['ហាត់កម្លាំង', 'លំហាត់បេះដូងថ្មីៗ']);
    $this->get($link)->assertOk()->assertSeeHtml('wire:init="newActivity"');

    Livewire::withQueryParams(['action' => 'log'])->test('pages::fitness.cardio')
        ->assertSet('openShortcut', true)->call('newActivity')->assertSet('openShortcut', false)
        ->assertDispatched('modal-show', name: 'cardio-editor');

    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'create' && $arguments === [CardioActivity::class] ? false : null);
    $this->get(route('fitness.workouts.overview'))->assertDontSee($link)->assertSeeHtml('data-fitness-module="cardio"');
    $this->get($link)->assertOk()->assertDontSeeHtml('wire:init="newActivity"');
    $this->assertDatabaseEmpty('cardio_activities');
});

test('policy denied cardio is not queried even when visible and strength remains available', function () {
    $owner = User::factory()->onboarded()->create();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::CARDIO, true);
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [CardioActivity::class] ? false : null);

    $this->actingAs($owner);
    DB::enableQueryLog();
    foreach (['fitness.workouts.overview', 'dashboard', 'fitness.index', 'journal.index'] as $route) {
        $this->get(route($route))->assertOk()->assertDontSeeHtml(['data-fitness-module="cardio"', 'data-daily-activity="cardio"']);
    }
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();
    expect($queries)->not->toContain('cardio_activities')->toContain('workout_sessions');
    $this->get(route('fitness.workouts.cardio'))->assertForbidden();
});
