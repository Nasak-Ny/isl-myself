<?php

use App\Models\BodyMeasurement;
use App\Models\FoodDiaryEntry;
use App\Models\Goal;
use App\Models\JournalEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\FeatureRegistry;
use App\Support\FoodCatalog;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

function dailyOverviewDocument(TestResponse $response): HTMLDocument
{
    return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
}

test('daily workouts use the saved date and show an accurate completed count with bounded authorized previews', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:30'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $date = '2026-12-06';
    $sessions = WorkoutSession::factory()->completed()->for($owner);
    foreach (range(1, 3) as $index) {
        $sessions->create(['workout_date' => $date, 'name' => 'Completed preview '.$index, 'completed_at' => now()->subHours(6 - $index)]);
    }
    $newest = $sessions->create(['workout_date' => $date, 'name' => 'Latest matching session',
        'started_at' => now()->subSeconds(3723), 'completed_at' => now()]);
    $sessionExercise = WorkoutSessionExercise::factory()->for($newest)->create();
    WorkoutSessionExercise::factory()->for($newest)->create(['position' => 2]);
    WorkoutSet::factory()->completed()->for($sessionExercise)->create();
    WorkoutSet::factory()->completed()->for($sessionExercise)->create(['position' => 2, 'set_type' => 'warmup']);
    WorkoutSet::factory()->for($sessionExercise)->create(['position' => 3]);
    WorkoutSet::factory()->for($sessionExercise)->create(['position' => 4, 'status' => 'skipped']);
    WorkoutSession::factory()->for($owner)->create(['workout_date' => $date, 'name' => 'Active exclusion']);
    WorkoutSession::factory()->for($owner)->create(['workout_date' => $date, 'name' => 'Cancelled exclusion',
        'status' => 'cancelled', 'cancelled_at' => now()]);
    $sessions->create(['name' => 'Another date session']);
    $foreign = WorkoutSession::factory()->completed()->for($other)->create(['workout_date' => $date, 'name' => 'Foreign session']);

    $response = $this->actingAs($owner)->get(route('journal.index', ['date' => $date]))->assertOk()
        ->assertSeeText(['No journal entry for this date.', '4 completed workouts', 'Showing 3 of 4 completed workouts.'])
        ->assertSeeText(['Latest matching session', 'Completed preview 3', 'Completed preview 2'])
        ->assertDontSeeText(['Completed preview 1', 'Active exclusion', 'Cancelled exclusion', 'Another date session', 'Foreign session'])
        ->assertSee(route('fitness.workouts.history'))->assertDontSee(route('fitness.workouts.show', $foreign));
    $card = dailyOverviewDocument($response)->querySelector('[data-daily-activity="workouts"]');
    $preview = $card->querySelector('a[href="'.route('fitness.workouts.show', $newest).'"]')->parentElement;
    expect($preview->textContent)->toContain('1:02:03', '2 exercises', '1 working set')->not->toContain('2 working sets');
    $this->assertDatabaseEmpty('journal_entries');
});

test('nutrition matches the selected diary and uses same-day revisions and stopped targets with missing data intact', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:30'));
    $owner = User::factory()->onboarded()->create();
    $nutrition = FoodDiaryEntry::factory()->for($owner);
    $nutrition->create(['diary_date' => '2026-12-05', 'calories_kcal' => '120', 'protein_g' => '12.345', 'carbohydrates_g' => '0', 'is_estimated' => true]);
    $nutrition->create(['diary_date' => '2026-12-05', 'calories_kcal' => '30.125', 'protein_g' => null, 'carbohydrates_g' => '0', 'is_estimated' => false]);
    $nutrition->create(['diary_date' => '2026-12-06', 'calories_kcal' => '80', 'is_estimated' => false]);
    $targets = NutritionTarget::factory()->for($owner);
    $targets->create(['effective_from' => '2026-12-05', 'calories_kcal' => '999']);
    $targets->create(['effective_from' => '2026-12-05', 'calories_kcal' => '200', 'protein_g' => '50', 'carbohydrates_g' => '100', 'fat_g' => '60']);
    $targets->create(['effective_from' => '2026-12-06', 'calories_kcal' => null]);
    NutritionTarget::factory()->create(['effective_from' => '2026-12-05', 'calories_kcal' => '4321']);

    $query = ['date' => '2026-12-05'];
    $journal = $this->actingAs($owner)->get(route('journal.index', $query))->assertOk()
        ->assertSee(route('fitness.nutrition', $query))->assertSeeText(['2 food entries', 'Includes estimates', '150.125 kcal', '75.1%', '49.875 kcal remaining', '12.345 g', 'Known subtotal · incomplete'])
        ->assertDontSeeText(['999 kcal', '4321 kcal']);
    $diary = $this->get(route('fitness.nutrition', $query))->assertOk();
    $overview = dailyOverviewDocument($journal)->querySelector('[data-daily-activity="nutrition"]');
    $diaryDay = dailyOverviewDocument($diary)->querySelector('[data-diary-total="day"]');
    foreach (array_keys(FoodCatalog::NUTRIENTS) as $nutrient) {
        $selector = '[data-diary-nutrient="'.$nutrient.'"]';
        expect(trim($overview->querySelector($selector)->textContent))->toBe(trim($diaryDay->querySelector($selector)->textContent));
    }
    expect(trim($overview->querySelector('[data-diary-nutrient="fat_g"]')->textContent))->toBe('Unknown');
    expect($overview->querySelector('[data-nutrition-target="protein_g"] progress'))->toBeNull()
        ->and($overview->querySelector('[data-nutrition-target="fat_g"] progress'))->toBeNull()
        ->and($overview->querySelector('[data-nutrition-target="carbohydrates_g"] progress')->getAttribute('value'))->toBe('0.0');

    $stopped = $this->get(route('journal.index', ['date' => '2026-12-06']))->assertSeeText(['80 kcal', 'No targets apply to this date.']);
    expect(dailyOverviewDocument($stopped)->querySelector('[data-daily-activity="nutrition"] progress'))->toBeNull();
    $this->get(route('journal.index'))->assertSeeText('No food logged for this date.')->assertDontSeeText(['80 kcal', '150.125 kcal']);
});

test('measurements stay on their civil date and expose only primary values and the additional count', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 12:30'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-12-06', 'weight_kg' => '70', 'waist_cm' => '76.20',
        'neck_cm' => '37.50', 'notes' => 'Private measurement note']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-12-07', 'weight_kg' => '90', 'waist_cm' => null]);
    BodyMeasurement::factory()->create(['measurement_date' => '2026-12-06', 'weight_kg' => '100']);

    $this->actingAs($owner)->get(route('journal.index', ['date' => '2026-12-06']))->assertOk()
        ->assertSeeText(['154.324 lb', '30 in', '1 additional measurement'])->assertSee(route('fitness.body-progress.history'))
        ->assertDontSeeText(['Private measurement note', 'Neck circumference', '198.416 lb', '220.462 lb']);
    $this->get(route('journal.index'))->assertSeeText('198.416 lb')->assertDontSeeText('30 in');
    $this->get(route('journal.index', ['date' => '2026-12-05']))->assertSeeText('No measurements for this date.')->assertDontSeeText('198.416 lb');
});

test('goal milestones use civil start dates and a half-open local day even when DST changes', function () {
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $goals = Goal::factory()->for($owner);
    $goals->create(['start_date' => '2026-03-08', 'title' => 'Recorded private start', 'kind' => 'body_weight', 'status' => 'paused']);
    $goals->create(['start_date' => '2026-03-07', 'title' => 'Changed but not completed', 'status' => 'completed', 'updated_at' => '2026-03-08 17:00:00']);
    foreach ([
        ['Before local start', '2026-03-08 14:59:59', 'completed'],
        ['At local start', '2026-03-08 15:00:00', 'completed'],
        ['Before local end', '2026-03-09 13:59:59', 'archived'],
        ['At next local start', '2026-03-09 14:00:00', 'completed'],
    ] as [$title, $completedAt, $status]) {
        $goals->create(['start_date' => '2026-03-07', 'title' => $title, 'status' => $status, 'completed_at' => $completedAt]);
    }
    Goal::factory()->create(['start_date' => '2026-03-08', 'title' => 'Foreign goal']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-03-08', 'weight_kg' => '78.94']);
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::BODY_PROGRESS, false);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($owner)->get(route('journal.index', ['date' => '2026-03-08']))->assertOk()
        ->assertSeeText(['Recorded starts', 'Recorded private start', 'Recorded completions', 'At local start', 'Before local end'])
        ->assertDontSeeText(['Before local start', 'At next local start', 'Changed but not completed', 'Foreign goal', '78.94 kg'])
        ->assertDontSeeHtml('data-daily-activity="measurements"');
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();
    expect($queries)->not->toContain('body_measurements', 'fitness_goal_targets');
});

test('source changes appear on the next date read including dates opened from journal history', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $date = '2026-12-07';
    JournalEntry::factory()->for($owner)->create(['journal_date' => $date, 'content' => 'Saved before a timezone change']);
    $workout = WorkoutSession::factory()->completed()->for($owner)->create(['workout_date' => $date, 'name' => 'Future civil session']);
    $meal = FoodDiaryEntry::factory()->for($owner)->create(['diary_date' => $date, 'calories_kcal' => '123.45']);
    $measure = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => $date, 'weight_kg' => '68.95']);
    $goal = Goal::factory()->for($owner)->create(['start_date' => $date, 'title' => 'Moved recorded start']);
    $url = route('journal.index', ['date' => $date]);

    $this->actingAs($owner)->get(route('journal.history'))->assertSee($url);
    $this->get($url)->assertOk()->assertSeeText(['Saved before a timezone change', 'Future civil session', '123.45 kcal', '68.95 kg', 'Moved recorded start']);

    $workout->delete();
    $meal->forceFill(['calories_kcal' => '90.75'])->save();
    $measure->forceFill(['measurement_date' => '2026-12-06'])->save();
    $goal->forceFill(['start_date' => '2026-12-06'])->save();

    $this->get($url)->assertSeeText(['90.75 kcal', 'No completed workouts for this date.', 'No measurements for this date.'])
        ->assertDontSeeText(['Future civil session', '123.45 kcal', '68.95 kg', 'Moved recorded start']);
    $this->get(route('journal.index'))->assertSeeText(['68.95 kg', 'Moved recorded start'])
        ->assertDontSeeText('90.75 kcal');
});

test('hidden fitness modules suppress their journal queries even when a hidden journal is opened directly', function (string $feature, array $sections, array $tables) {
    $owner = User::factory()->onboarded()->create();
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, $feature, false);
    $registry->setVisibility($owner, FeatureRegistry::DAILY_JOURNAL, false);
    $registry->setVisibility($owner, FeatureRegistry::FOOD_LIBRARY, false);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->actingAs($owner)->get(route('journal.index'))->assertOk();
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();

    foreach ($sections as $section) {
        $response->assertDontSeeHtml('data-daily-activity="'.$section.'"');
    }
    foreach ($tables as $table) {
        expect($queries)->not->toContain($table);
    }
    if (! in_array('nutrition', $sections, true)) {
        $response->assertSeeHtml('data-daily-activity="nutrition"');
    }
})->with([
    'workouts' => [FeatureRegistry::WORKOUTS, ['workouts'], ['workout_sessions', 'workout_sets']],
    'diary' => [FeatureRegistry::FOOD_DIARY, ['nutrition'], ['food_diary_entries', 'nutrition_targets']],
    'measurements' => [FeatureRegistry::BODY_PROGRESS, ['measurements'], ['body_measurements']],
    'goals' => [FeatureRegistry::FITNESS_GOALS, ['goals'], ['"goals"']],
    'all fitness' => [FeatureRegistry::HEALTH_FITNESS, ['workouts', 'nutrition', 'measurements', 'goals'],
        ['workout_sessions', 'food_diary_entries', 'nutrition_targets', 'body_measurements', '"goals"']],
]);

test('visible modules still obey their read policies and the journal editor does not requery activity', function () {
    $this->freezeTime();
    $owner = User::factory()->onboarded()->create();
    WorkoutSession::factory()->completed()->for($owner)->create(['name' => 'Workout behind policy']);
    Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [WorkoutSession::class] ? false : null);

    $page = Livewire::actingAs($owner)->test('pages::journal.index')
        ->assertDontSee('Workout behind policy')->assertDontSeeHtml('data-daily-activity="workouts"')
        ->assertSeeHtml('data-daily-activity="nutrition"');
    DB::flushQueryLog();
    DB::enableQueryLog();
    $page->set('journalDraft.content', 'Private draft')->call('saveEntry')->assertHasNoErrors()
        ->call('editEntry')->assertSet('journalDraft.content', 'Private draft');
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();
    expect($queries)->not->toContain('workout_sessions', 'food_diary_entries', 'nutrition_targets', 'body_measurements', '"goals"');
});

test('the main dashboard journal card reads local-day existence without loading private journal text', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-07T01:00:00+00:00'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    JournalEntry::factory()->for($other)->create(['journal_date' => '2026-12-06', 'content' => 'Foreign private journal']);
    JournalEntry::factory()->for($owner)->create(['journal_date' => '2026-12-07', 'content' => 'Different local date']);

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSeeText(['No journal entry for today.', 'Write journal'])->assertSee(route('journal.index').'#daily-activity')
        ->assertDontSeeText(['Foreign private journal', 'Different local date']);
    JournalEntry::factory()->for($owner)->create(['journal_date' => '2026-12-06', 'content' => 'Owned private journal']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('dashboard'))->assertSeeText(["Today's journal entry is saved.", 'Open journal'])
        ->assertDontSeeText(['Owned private journal', 'Foreign private journal', 'Different local date']);
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'journal_entries'));
    DB::disableQueryLog();
    expect($queries)->toHaveCount(1);
    expect($queries->first())->toContain('exists')->not->toContain('"content"');
    $this->get(route('fitness.index'))->assertDontSeeHtml('data-daily-journal-card');

    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::DAILY_JOURNAL, false);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('dashboard'))->assertDontSeeHtml('data-daily-journal-card')->assertDontSee(route('journal.index'));
    $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    DB::disableQueryLog();
    expect($queries)->not->toContain('journal_entries');
    $this->get(route('journal.index'))->assertOk()->assertSeeText('Owned private journal');
});
