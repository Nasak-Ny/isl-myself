<?php

use App\Actions\ManageBodyMeasurement;
use App\Actions\SaveBodyMeasurement;
use App\Models\BodyMeasurement;
use App\Models\FitnessGoalTarget;
use App\Models\FitnessPhase;
use App\Models\FitnessProfile;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

function fitnessOverviewDocument(TestResponse $response): HTMLDocument
{
    return HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
}

test('empty fitness overviews show optional next steps and real destinations', function () {
    $owner = User::factory()->onboarded()->create();

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSeeText([
        'You have no measurement records yet.', 'No reading yet', 'You have no active fitness goals.',
        'No active phase', 'Log measurements', 'Create goal', 'Start phase', 'View progress analytics',
    ])->assertDontSeeHtml('data-recent-measurement=');

    $this->get(route('fitness.index'))->assertOk()
        ->assertSeeText(['No readings are available for this analysis period.', 'Add optional details about your height, activity, and training.'])
        ->assertSee(route('fitness.body-progress.history'))
        ->assertSee(route('fitness.body-progress.analytics'));
});

test('dashboard shows independently dated readings and at most three recent records in either unit system', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    foreach ([
        ['measurement_date' => '2026-06-15', 'weight_kg' => '68.04', 'neck_cm' => '35', 'chest_cm' => '88'],
        ['measurement_date' => '2026-06-12', 'weight_kg' => null, 'left_calf_cm' => '34'],
        ['measurement_date' => '2026-06-10', 'weight_kg' => null, 'waist_cm' => '76.20'],
        ['measurement_date' => '2026-06-08', 'weight_kg' => '65', 'body_fat_percentage' => '23.75'],
    ] as $reading) {
        BodyMeasurement::factory()->for($owner)->create($reading);
    }

    $metric = $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSeeHtml('<time datetime="2026-06-14">14/06/2026</time>')
        ->assertSeeText(['68.04 kg', '76.2 cm', '2 additional measurements', '1 additional measurement']);
    $document = fitnessOverviewDocument($metric);
    expect($document->querySelector('[data-latest-reading="weight_kg"] time')->getAttribute('datetime'))->toBe('2026-06-15')
        ->and($document->querySelector('[data-latest-reading="waist_cm"] time')->getAttribute('datetime'))->toBe('2026-06-10')
        ->and(array_map(fn ($row): string => $row->getAttribute('data-recent-measurement'), iterator_to_array($document->querySelectorAll('[data-recent-measurement]'))))
        ->toBe(['2026-06-15', '2026-06-12', '2026-06-10']);
    $preferences->update(['measurement_system' => 'imperial']);
    $owner->unsetRelation('preferences');
    $this->get(route('dashboard'))->assertSeeText(['150.003 lb', '30 in'])->assertDontSeeText('68.04 kg');
    $this->get(route('fitness.index'))->assertSeeText(['150.003 lb', '30 in', '23.75 %', 'Latest measurement date 15/06/2026']);
});

test('workspace trends use an inclusive thirty day local period and keep empty and single field series distinct', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    FitnessProfile::factory()->for($owner)->create(['height_cm' => '171']);
    FitnessPhase::factory()->for($owner)->create(['title' => 'Current training block', 'type' => 'strength', 'start_date' => '2026-06-08']);
    foreach ([
        ['measurement_date' => '2026-05-15', 'weight_kg' => '50', 'body_fat_percentage' => '22.5'],
        ['measurement_date' => '2026-05-16', 'weight_kg' => '61'],
        ['measurement_date' => '2026-06-14', 'weight_kg' => '64', 'waist_cm' => '79'],
        ['measurement_date' => '2026-06-15', 'weight_kg' => '70'],
    ] as $reading) {
        BodyMeasurement::factory()->for($owner)->create($reading);
    }

    $response = $this->actingAs($owner)->get(route('fitness.index'))->assertOk()->assertSeeText([
        'You have saved fitness details.', 'Current training block', 'Strength development',
        '16/05/2026 – 14/06/2026', '70 kg', '79 cm', '22.5 %',
    ]);
    $document = fitnessOverviewDocument($response);
    expect($document->querySelector('[data-fitness-trend="weight_kg"]')->textContent)->toContain('+3 kg', '2 readings')
        ->and($document->querySelector('[data-fitness-trend="waist_cm"]')->textContent)->toContain('79 cm', 'Single reading')
        ->and($document->querySelector('[data-fitness-trend="body_fat_percentage"]')->textContent)->toContain('No reading yet')
        ->and(trim($document->querySelector('[data-fitness-module="phases"] dl div:last-child dd')->textContent))->toBe('6');
    $this->get(route('dashboard'))->assertSeeText('View current phase')->assertDontSee(route('fitness.phases', ['action' => 'start']));
});

test('overviews count all active goals and summarize the three highest IDs with the same progress rules as analytics', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    $owner = User::factory()->onboarded()->create();
    Goal::factory()->for($owner)->create(['title' => 'Oldest active goal']);
    $numeric = Goal::factory()->for($owner)->create(['title' => 'Weight threshold', 'kind' => 'body_weight', 'start_date' => '2026-06-01']);
    $range = Goal::factory()->for($owner)->create(['title' => 'Waist interval', 'kind' => 'waist_circumference', 'start_date' => '2026-06-01']);
    $custom = Goal::factory()->for($owner)->create(['title' => 'Manual routine']);
    foreach (['paused', 'completed', 'archived'] as $status) {
        Goal::factory()->for($owner)->create(['title' => 'Unavailable '.$status.' goal', 'status' => $status]);
    }
    FitnessGoalTarget::factory()->for($numeric)->create(['effective_from' => '2026-06-01', 'target_value' => '70']);
    FitnessGoalTarget::factory()->for($range)->create([
        'effective_from' => '2026-06-01', 'comparison' => 'range', 'target_value' => '76', 'target_upper_value' => '78',
    ]);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-02', 'weight_kg' => '60', 'waist_cm' => '80']);
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-12', 'weight_kg' => '65', 'waist_cm' => '78']);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $response = $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertSeeText(['Active goals: 4', '65 kg · 12/06/2026', '5 kg remaining', 'Not yet reached', 'Within range'])
        ->assertDontSeeText(['Oldest active goal', 'Unavailable paused goal', 'Unavailable completed goal', 'Unavailable archived goal']);
    $measurementQueries = collect(DB::getQueryLog())->filter(fn (array $query): bool => str_contains($query['query'], 'body_measurements'));
    DB::disableQueryLog();
    expect($measurementQueries->count())->toBeLessThanOrEqual(5);

    $document = fitnessOverviewDocument($response);
    expect(array_map(fn ($row): string => $row->getAttribute('data-fitness-goal'), iterator_to_array($document->querySelectorAll('[data-fitness-goal]'))))
        ->toBe(array_map('strval', [$custom->id, $range->id, $numeric->id]))
        ->and($document->querySelector('[data-fitness-goal="'.$numeric->id.'"] progress')->getAttribute('value'))->toBe('50.0')
        ->and($document->querySelector('[data-fitness-goal="'.$range->id.'"] progress'))->toBeNull()
        ->and($document->querySelector('[data-fitness-goal="'.$custom->id.'"]')->textContent)->toContain('Custom goal', 'Active');
    $this->get(route('fitness.index'))->assertSeeText(['50%', 'Within range'])->assertSee(route('fitness.body-progress.analytics', ['tab' => 'goals']));
    $this->get(route('fitness.body-progress.analytics', ['tab' => 'goals', 'goal' => $numeric->id]))
        ->assertSeeText(['65 kg · 12/06/2026', '5 kg remaining', '50%']);
});

test('numeric summary states distinguish missing targets missing readings and a single eligible reading', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00'));
    $owner = User::factory()->onboarded()->create();
    $goals = Goal::factory()->for($owner)->count(3)->create(['kind' => 'body_weight', 'start_date' => '2026-06-01']);
    foreach (['2026-06-16', '2026-06-14', '2026-06-02'] as $index => $date) {
        FitnessGoalTarget::factory()->for($goals[$index])->create(['effective_from' => $date, 'target_value' => '65']);
    }
    BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-10', 'weight_kg' => '66']);
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSeeText([
        'No target is effective today.', 'No readings are available for the current target version.',
        'Target reached on latest reading', '0 kg remaining',
    ])->assertDontSeeHtml('<progress');
});

test('revisiting the overviews reflects edits date corrections deletion target revisions and timezone changes', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-15T00:30:00+07:00'));
    $owner = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($owner)->create(['timezone' => 'Asia/Phnom_Penh']);
    $goal = Goal::factory()->for($owner)->create(['kind' => 'body_weight', 'start_date' => '2026-06-01']);
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-06-01', 'target_value' => '70']);
    $first = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-10', 'weight_kg' => '65']);
    $recent = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-06-15', 'weight_kg' => '67'])->refresh();
    $this->actingAs($owner)->get(route('fitness.index'))->assertSeeText(['+2 kg', '17/05/2026 – 15/06/2026']);

    app(SaveBodyMeasurement::class)->execute($owner, '2026-06-15', 'metric', ['weight_kg' => '68'], null, $recent->id, $recent->snapshot());
    $this->get(route('dashboard'))->assertSeeText('68 kg')->assertDontSeeText('67 kg');
    $this->get(route('fitness.body-progress'))->assertSeeText('68');
    $this->get(route('fitness.index'))->assertSeeText('+3 kg');

    $preferences->update(['timezone' => 'America/Los_Angeles']);
    $owner->unsetRelation('preferences');
    $this->get(route('fitness.index'))->assertSeeText(['16/05/2026 – 14/06/2026', 'Single reading', 'Latest measurement date 15/06/2026'])
        ->assertDontSeeText('+3 kg');
    $this->get(route('dashboard'))->assertSeeText('65 kg · 10/06/2026');

    app(ManageBodyMeasurement::class)->correctDate($owner, $recent->id, $recent->refresh()->snapshot(), '2026-06-09');
    $updated = $this->get(route('dashboard'))->assertSeeText('65 kg');
    $document = fitnessOverviewDocument($updated);
    expect(array_map(fn ($row): string => $row->getAttribute('data-recent-measurement'), iterator_to_array($document->querySelectorAll('[data-recent-measurement]'))))
        ->toBe(['2026-06-10', '2026-06-09']);
    $this->get(route('fitness.index'))->assertSeeText('-3 kg')->assertDontSeeText('Latest measurement date 15/06/2026');
    $this->get(route('fitness.body-progress.analytics'))->assertSeeText('-3 kg');

    app(ManageBodyMeasurement::class)->delete($owner, $first->id, $first->refresh()->snapshot());
    $this->get(route('dashboard'))->assertSeeText('68 kg')->assertDontSeeText('65 kg');
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-06-13', 'target_value' => '72']);
    $this->get(route('dashboard'))->assertSeeText(['At least 72 kg', 'No readings are available for the current target version.'])
        ->assertDontSeeText('At least 70 kg');
    $this->get(route('fitness.index'))->assertSeeText(['Latest measurement date 09/06/2026', 'Single reading']);
    expect($goal->refresh()->status)->toBe('active');
});

test('the dashboard links to authorized form-opening shortcuts without writing through GET', function () {
    $owner = User::factory()->onboarded()->create();
    $this->actingAs($owner)->get(route('dashboard'))->assertOk();

    foreach ([
        ['fitness.body-progress', 'log', 'pages::fitness.body-progress', 'newMeasurement', 'body-measurement-form'],
        ['fitness.goals', 'create', 'pages::fitness.goals', 'newGoal', 'goal-form'],
        ['fitness.phases', 'start', 'pages::fitness.phases', 'newPhase', 'fitness-phase-form'],
    ] as [$route, $action, $component, $method, $modal]) {
        $link = route($route, ['action' => $action]);
        $this->get(route('dashboard'))->assertSeeHtml('href="'.$link.'"');
        $this->get($link)->assertOk()->assertSeeHtml('wire:init="'.$method.'"');
        $this->get(route($route, ['action' => ['unknown']]))->assertOk()->assertDontSeeHtml('wire:init="'.$method.'"');
        Livewire::withQueryParams(['action' => $action])->test($component)
            ->assertSet('openShortcut', true)->call($method)->assertSet('openShortcut', false)
            ->assertDispatched('modal-show', name: $modal);
    }

    $this->assertDatabaseEmpty('body_measurements');
    $this->assertDatabaseEmpty('goals');
    $this->assertDatabaseEmpty('fitness_phases');
});

test('the phase shortcut lands on the current phase and does not open a stale create form', function () {
    $owner = User::factory()->onboarded()->create();
    $draft = Livewire::actingAs($owner)->withQueryParams(['action' => 'start'])
        ->test('pages::fitness.phases')->assertSet('openShortcut', true);
    FitnessPhase::factory()->for($owner)->create(['title' => 'Newly active phase']);
    $draft->call('newPhase')->assertNotDispatched('modal-show')->assertSet('openShortcut', false);
    $this->get(route('dashboard'))->assertSeeText(['Newly active phase', 'View current phase'])
        ->assertDontSee(route('fitness.phases', ['action' => 'start']));
    $this->get(route('fitness.phases', ['action' => 'start']))->assertOk()->assertDontSeeHtml('wire:init="newPhase"');
    $this->assertDatabaseCount('fitness_phases', 1);
});

test('readable modules keep their overview links when their create policies deny shortcuts', function () {
    $owner = User::factory()->onboarded()->create();
    Gate::before(fn (User $user, string $ability): ?bool => $ability === 'create' ? false : null);

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertDontSeeText(['Log measurements', 'Create goal', 'Start phase'])
        ->assertSeeText('View progress analytics');
    $this->get(route('fitness.body-progress', ['action' => 'log']))->assertOk()->assertDontSeeHtml('wire:init="newMeasurement"');
    $this->get(route('fitness.goals', ['action' => 'create']))->assertOk()->assertDontSeeHtml('wire:init="newGoal"');
    $this->get(route('fitness.phases', ['action' => 'start']))->assertOk()->assertDontSeeHtml('wire:init="newPhase"');
});

test('a hidden child removes its summaries queries and shortcuts from both overviews while preserving direct access', function (string $key, string $selector, string $route, string $table, string $text, ?string $shortcut) {
    $owner = User::factory()->onboarded()->create();
    FitnessProfile::factory()->for($owner)->create(['height_cm' => '174']);
    FitnessPhase::factory()->for($owner)->create(['title' => 'Private phase title']);
    $goal = Goal::factory()->for($owner)->create(['kind' => 'body_weight', 'title' => 'Private goal title']);
    FitnessGoalTarget::factory()->for($goal)->create();
    BodyMeasurement::factory()->for($owner)->create(['weight_kg' => '74.88']);
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, $key, false);
    $link = 'href="'.route($route).'"';

    DB::flushQueryLog();
    DB::enableQueryLog();
    foreach (['dashboard', 'fitness.index'] as $overview) {
        $response = $this->actingAs($owner)->get(route($overview))->assertOk()
            ->assertDontSeeText($text)->assertDontSeeHtml([$link, 'data-fitness-module="'.$selector.'"']);
        if ($shortcut !== null) {
            $response->assertDontSee(route($route, ['action' => $shortcut]));
        }
        if ($key === FeatureRegistry::BODY_PROGRESS) {
            $response->assertSeeText('Private goal title')->assertDontSeeHtml('data-goal-progress')
                ->assertDontSeeText('Current target')->assertDontSee(route('fitness.body-progress.analytics'));
        }
    }
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($queries->contains(fn (string $sql): bool => str_contains($sql, $table)))->toBeFalse();
    if ($key === FeatureRegistry::BODY_PROGRESS) {
        expect($queries->contains(fn (string $sql): bool => str_contains($sql, 'fitness_goal_targets')))->toBeFalse();
    }

    $this->get(route($route))->assertOk();
    if ($shortcut !== null) {
        $this->get(route($route, ['action' => $shortcut]))->assertOk()->assertDontSeeHtml('wire:init=');
    }
    $registry->setVisibility($owner, $key, true);
    $this->get(route('dashboard'))->assertSeeHtml('data-fitness-module="'.$selector.'"');
    $this->get(route('fitness.index'))->assertSeeText($text);
})->with([
    'profile' => [FeatureRegistry::FITNESS_PROFILE, 'profile', 'fitness.profile', 'fitness_profiles', 'You have saved fitness details.', null],
    'goals' => [FeatureRegistry::FITNESS_GOALS, 'goals', 'fitness.goals', 'goals', 'Private goal title', 'create'],
    'phases' => [FeatureRegistry::FITNESS_PHASES, 'phases', 'fitness.phases', 'fitness_phases', 'Private phase title', 'start'],
    'body progress' => [FeatureRegistry::BODY_PROGRESS, 'body-progress', 'fitness.body-progress', 'body_measurements', '74.88 kg', 'log'],
]);

test('hiding the domain removes the fitness section and all hidden children show module management', function () {
    $owner = User::factory()->onboarded()->create();
    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, false);

    $this->actingAs($owner)->get(route('dashboard'))->assertOk()
        ->assertDontSeeHtml('id="dashboard-fitness-heading"')->assertSeeText('No life domains are visible');
    $this->get(route('fitness.index'))->assertOk()->assertSeeText('No fitness modules are visible')->assertDontSeeHtml('data-fitness-module=');
    $this->get(route('fitness.body-progress.analytics'))->assertOk();

    $registry->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, true);
    foreach ([FeatureRegistry::FITNESS_PROFILE, FeatureRegistry::FITNESS_GOALS, FeatureRegistry::FITNESS_PHASES, FeatureRegistry::BODY_PROGRESS, FeatureRegistry::EXERCISE_LIBRARY, FeatureRegistry::WORKOUT_PROGRAMS, FeatureRegistry::WORKOUTS, FeatureRegistry::FOOD_LIBRARY] as $key) {
        $registry->setVisibility($owner, $key, false);
    }
    foreach (['dashboard', 'fitness.index'] as $overview) {
        $this->get(route($overview))->assertOk()
            ->assertSeeText('No fitness modules are visible')->assertSee(route('modules.edit'))
            ->assertDontSeeHtml('data-fitness-module=');
    }
});

test('fitness summaries stay owner scoped and render the Khmer interface', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create(['locale' => 'km']);
    FitnessProfile::factory()->for($other)->create(['height_cm' => '178']);
    FitnessPhase::factory()->for($other)->create(['title' => 'Another account phase']);
    Goal::factory()->for($other)->create(['title' => 'Another account goal']);
    BodyMeasurement::factory()->for($other)->create(['weight_kg' => '82.34', 'notes' => 'Another account note']);
    foreach (['dashboard', 'fitness.index'] as $overview) {
        $this->actingAs($owner)->get(route($overview))->assertOk()
            ->assertSeeHtml('<html lang="km"')->assertSeeText(['សុខភាព និងកាយសម្បទា', 'មិនទាន់មានរង្វាស់', 'ប្រវត្តិរង្វាស់'])
            ->assertDontSeeText(['Another account phase', 'Another account goal', 'Another account note', '82.34']);
    }
});

test('overview shortcuts retain authenticated onboarding and email verification requirements', function () {
    $link = route('fitness.body-progress', ['action' => 'log']);
    $this->get($link)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($link)->assertRedirect(route('onboarding.index'));
    $user = User::factory()->onboarded()->unverified()->create();

    app()->detectEnvironment(fn (): string => 'production');
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get($link)->assertRedirect(route('verification.notice'));

    app()->detectEnvironment(fn (): string => 'local');
    $this->get(route('dashboard'))->assertOk()->assertSee($link);
    $this->get($link)->assertOk()->assertSeeHtml('wire:init="newMeasurement"');
    expect($user->refresh()->email_verified_at)->toBeNull();
});
