<?php

use App\Actions\ManageWorkoutSession;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

test('empty workout overviews lead to workout selection without creating a session', function () {
    $owner = User::factory()->onboarded()->create();
    $selection = route('fitness.workouts');

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSeeText(['Start workout', 'Last 7 days', 'Finish a workout to see it here.'])
        ->assertDontSeeText('Resume workout')->assertSee($selection);
    $this->get(route('fitness.index'))->assertOk()
        ->assertSeeText(['Last 30 days', 'No completed workouts in this period.', 'Finish a workout to see it here.'])
        ->assertSee(array_map(route(...), [
            'fitness.workouts', 'fitness.workouts.history', 'fitness.workouts.progression',
            'fitness.workouts.records', 'fitness.workouts.analytics', 'fitness.exercises', 'fitness.programs',
        ]));
    $this->get($selection)->assertOk()->assertSeeText('Start empty workout');
    $this->assertDatabaseCount('workout_sessions', 0);
});

test('both overviews resume only the owners active workout and distinguish its set statuses', function () {
    $this->freezeTime();
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $active = WorkoutSession::factory()->for($owner)->create(['name' => 'Owner active workout', 'workout_date' => '2026-06-12']);
    $foreign = WorkoutSession::factory()->for($other)->create(['name' => 'Foreign active workout']);
    WorkoutSession::factory()->for($other)->completed()->create(['name' => 'Foreign completed workout']);
    $entry = WorkoutSessionExercise::factory()->for($active)->create();
    WorkoutSet::factory()->for($entry)->completed()->create();
    WorkoutSet::factory()->for($entry)->count(2)->sequence(['position' => 2], ['position' => 3])->create();
    WorkoutSet::factory()->for($entry)->create(['position' => 4, 'status' => 'skipped']);
    $resume = route('fitness.workouts.show', $active);

    foreach (['dashboard', 'fitness.index'] as $overview) {
        $response = $this->actingAs($owner)->get(route($overview))->assertOk()
            ->assertSee($resume)->assertSeeText([
                'Resume workout', 'Owner active workout', 'In progress', 'Completed sets', 'Pending sets', 'Skipped sets', '12/06/2026',
            ])->assertDontSeeText(['Start workout', 'Foreign active workout', 'Foreign completed workout'])
            ->assertDontSee(route('fitness.workouts.show', $foreign));
        $summary = $response['fitness']['workouts'];
        expect($summary['count'])->toBe(0)
            ->and($summary['recent'])->toBe([])
            ->and($summary['active']->only(['completed_sets', 'pending_sets', 'skipped_sets']))
            ->toBe(['completed_sets' => 1, 'pending_sets' => 2, 'skipped_sets' => 1]);
    }

    $this->get($resume)->assertOk()->assertSeeText('Owner active workout');
    $this->get(route('fitness.workouts.show', $foreign))->assertNotFound();
    $this->assertDatabaseCount('workout_sessions', 3);
    expect($active->fresh()->status)->toBe('active');
});

test('workout totals use inclusive local calendar windows and saved elapsed time and working sets', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-18T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    $completed = WorkoutSession::factory()->for($owner)->completed();
    $edge = $completed->create([
        'workout_date' => '2026-05-19', 'started_at' => now()->subMinutes(10), 'completed_at' => now(),
    ]);
    foreach (['2026-05-18', '2026-06-10', '2026-06-11', '2026-06-17', '2026-06-17', '2026-06-18'] as $date) {
        $completed->create(['workout_date' => $date]);
    }
    $cancelled = WorkoutSession::factory()->for($owner)->create([
        'workout_date' => '2026-06-17', 'name' => 'Cancelled workout', 'status' => 'cancelled', 'cancelled_at' => now(),
    ]);
    $entry = WorkoutSessionExercise::factory()->for($edge)->create();
    $entry->exercise()->firstOrFail()->delete();
    WorkoutSet::factory()->for($entry)->completed()->create();
    WorkoutSet::factory()->for($entry)->completed()->create(['position' => 2, 'set_type' => 'warmup']);
    WorkoutSet::factory()->for($entry)->create(['position' => 3, 'status' => 'skipped']);
    WorkoutSet::factory()->for($entry)->create(['position' => 4]);
    WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($cancelled))->completed()->create();

    $dashboard = $this->actingAs($owner)->get(route('dashboard'))->assertOk();
    expect($dashboard['fitness']['workouts']['count'])->toBe(3);

    $workspace = $this->get(route('fitness.index'))->assertOk()->assertSeeText([
        '19/05/2026 – 17/06/2026', 'Elapsed time includes rest and interruptions.', '4:10:00', 'View weekly values', 'Partial week',
    ])->assertDontSeeText('Cancelled workout');
    $workouts = $workspace['fitness']['workouts'];
    expect($workouts['statistics'])->toMatchArray(['workouts' => 5, 'trainingDays' => 4, 'working' => 1, 'elapsed' => 15000])
        ->and(array_column($workouts['weeks'], 'workouts'))->toBe([1, 0, 0, 2, 2])
        ->and(array_column($workouts['weeks'], 'partial'))->toBe([true, false, false, false, true])
        ->and(array_keys($workouts['weeks']))->toBe(['2026-05-18', '2026-05-25', '2026-06-01', '2026-06-08', '2026-06-15']);
});

test('recent workouts sort by civil date completion time and id independently of totals windows', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
    $owner = User::factory()->onboarded()->create();
    $completed = WorkoutSession::factory()->for($owner)->completed();
    $older = $completed->create(['name' => 'Older civil day', 'workout_date' => '2026-10-14']);
    $firstFinish = $completed->create([
        'name' => 'Earlier finish', 'workout_date' => '2026-10-15', 'completed_at' => now()->subMinutes(20),
    ]);
    $secondFinish = $completed->create(['name' => 'Earlier ID', 'workout_date' => '2026-10-15']);
    $latest = $completed->create(['name' => 'Latest saved <workout>', 'workout_date' => '2026-10-15']);
    WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($latest))->completed()->create();

    $dashboard = $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSeeText(['Latest saved <workout>', '15/10/2026', 'Elapsed time 1:00:00', '1 working set'])
        ->assertDontSeeHtml('Latest saved <workout>')->assertDontSeeText([$secondFinish->name, $firstFinish->name, $older->name]);
    expect(array_column($dashboard['fitness']['workouts']['recent'], 'id'))->toBe([$latest->id])
        ->and($dashboard['fitness']['workouts']['count'])->toBe(0);

    $workspace = $this->get(route('fitness.index'))->assertOk()
        ->assertSeeInOrder([$latest->name, $secondFinish->name, $firstFinish->name])
        ->assertDontSeeText($older->name)->assertSeeText('No completed workouts in this period.');
    expect(array_column($workspace['fitness']['workouts']['recent'], 'id'))->toBe([$latest->id, $secondFinish->id, $firstFinish->id]);
});

test('workout corrections and deletion appear on the next overview request', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 09:00:00'));
    $owner = User::factory()->onboarded()->create();
    $workout = WorkoutSession::factory()->for($owner)->completed()->create(['name' => 'Before correction']);
    $set = WorkoutSet::factory()->for(WorkoutSessionExercise::factory()->for($workout))->completed()->create();
    $this->actingAs($owner)->get(route('dashboard'))->assertSeeText(['Before correction', '1 working set', '15/06/2026']);

    $history = app(ManageWorkoutSession::class);
    $revision = $history->correct($owner, $workout->id, 0, 'session', null, 'metric', [
        'name' => 'Corrected training', 'workout_date' => '2026-06-01', 'notes' => '',
    ]);
    $revision = $history->correct($owner, $workout->id, $revision, 'set', $set->id, 'metric', ['set_type' => 'warmup', 'load' => '44', 'reps' => '10']);

    $dashboard = $this->get(route('dashboard'))->assertSeeText(['Corrected training', '01/06/2026', '0 working sets']);
    expect($dashboard['fitness']['workouts']['count'])->toBe(0);
    $workspace = $this->get(route('fitness.index'));
    expect($workspace['fitness']['workouts']['statistics'])->toMatchArray(['workouts' => 1, 'working' => 0]);

    $history->delete($owner, $workout->id, $revision);
    $this->get(route('dashboard'))->assertDontSeeText('Corrected training')->assertSeeText('Finish a workout to see it here.');
    $workspace = $this->get(route('fitness.index'))->assertDontSeeText('Corrected training');
    expect($workspace['fitness']['workouts']['statistics'])->toMatchArray(['workouts' => 0, 'working' => 0, 'elapsed' => 0]);
});

test('invisible workouts are not queried or rendered in either overview', function (string $hidden) {
    $owner = User::factory()->onboarded()->create();
    $active = WorkoutSession::factory()->for($owner)->create(['name' => 'Hidden active workout']);
    WorkoutSession::factory()->for($owner)->completed()->create(['name' => 'Hidden completed workout']);
    app(FeatureRegistry::class)->setVisibility($owner, $hidden, false);

    DB::enableQueryLog();
    foreach (['dashboard', 'fitness.index'] as $overview) {
        $response = $this->actingAs($owner)->get(route($overview))->assertOk()
            ->assertDontSeeText(['Hidden active workout', 'Hidden completed workout', 'Resume workout', 'Start workout'])
            ->assertDontSeeHtml(['data-fitness-module="workouts"', 'fitness-overview-workout-weeks-title'])
            ->assertDontSee(route('fitness.workouts'));
        if ($hidden === FeatureRegistry::WORKOUTS) {
            $response->assertSee([route('fitness.exercises'), route('fitness.programs')]);
        } else {
            $response->assertDontSeeHtml('data-fitness-module=');
        }
    }
    $queriedWorkouts = collect(DB::getQueryLog())->contains(fn (array $query): bool => str_contains($query['query'], 'workout_sessions'));
    DB::disableQueryLog();
    expect($queriedWorkouts)->toBeFalse();

    $this->get(route('fitness.workouts.show', $active))->assertOk()->assertSeeText('Hidden active workout');
    app(FeatureRegistry::class)->setVisibility($owner, $hidden, true);
    $this->get(route('fitness.index'))->assertSeeText(['Hidden active workout', 'Hidden completed workout', 'Resume workout']);
})->with([FeatureRegistry::WORKOUTS, FeatureRegistry::HEALTH_FITNESS]);

test('the workout session policy can deny otherwise visible workout summaries', function () {
    $owner = User::factory()->onboarded()->create();
    WorkoutSession::factory()->for($owner)->create(['name' => 'Policy restricted workout']);
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [WorkoutSession::class] ? false : null);

    foreach (['dashboard', 'fitness.index'] as $overview) {
        $this->actingAs($owner)->get(route($overview))->assertOk()
            ->assertDontSeeText('Policy restricted workout')->assertDontSeeHtml('data-fitness-module="workouts"');
    }
    $this->get(route('fitness.workouts'))->assertForbidden();
});
