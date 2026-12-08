<?php

use App\Actions\ExportAccountData;
use App\Models\AdminAuditLog;
use App\Models\AdminPermission;
use App\Models\BodyMeasurement;
use App\Models\Exercise;
use App\Models\FitnessGoalTarget;
use App\Models\FitnessPhase;
use App\Models\FitnessProfile;
use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\Goal;
use App\Models\JournalEntry;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Models\UserPreference;
use App\Models\UserProfile;
use App\Models\WorkoutProgram;
use App\Models\WorkoutProgramDay;
use App\Models\WorkoutProgramExercise;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use App\Support\AccountAuthentication;
use App\Support\AdminCapability;
use App\Support\FoodNutritionCalculator;
use App\Support\NutritionTargetEstimator;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

function exportConfirmation(): array
{
    return ['auth.password_confirmed_at' => now()->timestamp];
}

test('account data is private and requires real verification in testing and local development', function () {
    $guestRoutes = ['get' => 'account-data.edit', 'post' => 'account-data.export'];
    foreach ($guestRoutes as $method => $route) {
        $this->{$method}(route($route))->assertRedirect(route('login'));
    }

    $unverified = User::factory()->unverified()->create();
    foreach (['testing', 'local'] as $environment) {
        app()->instance('env', $environment);
        foreach ($guestRoutes as $method => $route) {
            $this->actingAs($unverified)->withSession([...exportConfirmation(), '_token' => 'synthetic-verification-test'])
                ->withHeader('X-CSRF-TOKEN', 'synthetic-verification-test')
                ->{$method}(route($route))->assertRedirect(route('verification.notice'));
        }
    }
    app()->instance('env', 'testing');
});

test('suspension and an invalidated account session block downloads', function () {
    $suspended = User::factory()->create(['suspended_at' => now()]);
    $this->actingAs($suspended)->withSession(exportConfirmation())->post(route('account-data.export'))
        ->assertRedirect(route('account.suspended'));

    $owner = User::factory()->create(['auth_version' => 9]);
    $this->actingAs($owner)->withSession([
        ...exportConfirmation(), Auth::guard('web')->getName() => $owner->id, AccountAuthentication::SESSION_VERSION => 8,
    ])->post(route('account-data.export'))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('confirmation returns to the settings page and the download requires a new explicit POST', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp - (int) config('auth.password_timeout') - 1])
        ->post(route('account-data.export'), ['user_id' => 999])->assertRedirect(route('account-data.edit'));
    $this->get(route('account-data.edit'))->assertRedirect(route('password.confirm'))
        ->assertSessionHas('url.intended', route('account-data.edit'));
    $this->post(route('password.confirm'), ['password' => 'password'])->assertRedirect(route('account-data.edit'));
    $this->get(route('account-data.edit'))->assertOk()->assertSee('Download my data')
        ->assertSee(route('account-data.export'))->assertHeaderMissing('Content-Disposition');
    $this->post(route('account-data.export'))->assertDownload();
});

test('the native POST is protected against missing and incorrect CSRF submissions', function () {
    $middleware = new class($this->app, app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    };
    $this->app->instance(PreventRequestForgery::class, $middleware);
    $this->actingAs(User::factory()->create())->withSession([...exportConfirmation(), '_token' => 'synthetic-session-token']);

    $this->post(route('account-data.export'))->assertStatus(419);
    $this->post(route('account-data.export'), ['_token' => 'incorrect'])->assertStatus(419);
    $this->post(route('account-data.export'), ['_token' => 'synthetic-session-token'])->assertDownload();
});

test('expensive exports are throttled per account and a preparation lock rejects an overlapping request', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->withSession(exportConfirmation());
    $key = 'account-data-export:'.$owner->id;
    $lock = Cache::lock($key, 300);
    expect($lock->get())->toBeTrue();

    try {
        $this->post(route('account-data.export'))->assertRedirect(route('account-data.edit'))
            ->assertSessionHasErrors(['export' => 'An export is already being prepared. Try again shortly.']);
    } finally {
        $lock->release();
    }

    $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $this->post(route('account-data.export'))->assertRedirect(route('account-data.edit'))->assertHeader('Retry-After')
        ->assertSessionHasErrors('export');
    $this->actingAs(User::factory()->create())->post(route('account-data.export'))->assertDownload();
});

test('empty and not yet onboarded accounts receive structured private JSON with no selection parameters', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(2, 30));
    $owner = User::factory()->create(['name' => 'Account owner only', 'created_at' => '2026-11-28 00:30:10']);
    $other = User::factory()->create(['name' => 'Foreign administrator target']);
    AdminPermission::factory()->for($owner)->create(['capability' => AdminCapability::ManageUsers->value]);
    $signal = str_repeat('A', 24);
    $response = $this->actingAs($owner)->withSession(exportConfirmation())
        ->post(route('account-data.export').'?user_id='.$other->id, [
            'account_id' => $other->id, 'email' => $other->email, 'download_signal' => $signal,
        ])->assertDownload('isl-myself-export-2026-12-07.json')
        ->assertHeader('Content-Type', 'application/json')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertCookie('account_export_'.$signal);
    $bytes = $response->streamedContent();
    $json = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    $response->assertHeader('Content-Length', (string) strlen($bytes));
    expect($response->headers->getCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
        ->and($json['schema_version'])->toBe(1)
        ->and($json['application'])->toBe('isl-myself')
        ->and($json['account_id'])->toBe($owner->id)
        ->and($json['generated_at'])->toBe('2026-12-07T19:30:00Z')
        ->and($json['included_sections'])->toBe(array_keys($json['sections']))
        ->and($json['sections']['platform']['account']['created_at'])->toBe('2026-11-27T17:30:10Z')
        ->and($json['sections']['platform']['account']['onboarding_completed_at'])->toBeNull()
        ->and($json['sections']['platform']['personal_profile'])->toBeNull()
        ->and($json['sections']['platform']['fitness_profile'])->toBeNull()
        ->and($json['sections']['platform']['preferences'])->toBeNull()
        ->and($json['sections']['platform']['admin_capabilities'])->toBe(['manage_users'])
        ->and($json['sections']['platform']['feature_preferences'])->toBe([])
        ->and($bytes)->not->toContain($other->email, $other->name);
    foreach (array_diff_key($json['sections'], ['platform' => true]) as $section) {
        foreach ($section as $records) {
            expect($records)->toBe([]);
        }
    }
});

test('the export covers every owned category, archives, historical snapshots and only referenced shared definitions', function () {
    $owner = User::factory()->onboarded()->withTwoFactor()->create(['locale' => 'km']);
    $other = User::factory()->onboarded()->create();
    $platform = [
        'personal_profile' => UserProfile::factory()->for($owner)->create(['date_of_birth' => '2001-03-18', 'bio' => 'Personal fixture']),
        'fitness_profile' => FitnessProfile::factory()->for($owner)->create(['height_cm' => '170.02']),
        'preferences' => UserPreference::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles', 'measurement_system' => 'imperial']),
    ];
    $feature = $owner->featurePreferences()->create(['feature_key' => 'health_fitness', 'is_enabled' => false]);
    AdminPermission::factory()->for($owner)->create(['capability' => AdminCapability::ManageSharedCatalogs->value]);
    AdminPermission::factory()->for($owner)->create(['capability' => 'legacy-private-capability']);
    AdminAuditLog::factory()->create(['actor_user_id' => $owner->id, 'metadata' => ['private' => 'audit-only-marker']]);
    DB::table('password_reset_tokens')->insert(['email' => $owner->email, 'token' => 'reset-secret-marker']);
    DB::table('passkeys')->insert([
        'user_id' => $owner->id, 'name' => 'private-passkey-name',
        'credential_id' => 'passkey-secret-marker', 'credential' => '{"id":"passkey-secret-marker"}',
    ]);

    $goals = collect(['active', 'paused', 'completed', 'archived'])->map(fn (string $status) => Goal::factory()->for($owner)
        ->create(['status' => $status, 'kind' => 'body_weight', 'start_date' => '2026-11-15', 'archived_at' => $status === 'archived' ? now() : null]));
    $target = FitnessGoalTarget::factory()->for($goals->first())->create(['target_value' => '62.05', 'created_at' => '2026-11-16 02:00:00']);
    $targetTwo = FitnessGoalTarget::factory()->for($goals->first())->create(['target_value' => '63.00']);
    $phase = FitnessPhase::factory()->for($owner)->ended('2026-12-02')->create(['start_date' => '2026-11-10']);
    DB::table('fitness_phase_goal')->insert(['fitness_phase_id' => $phase->id, 'goal_id' => $goals->last()->id]);
    $measurement = BodyMeasurement::factory()->for($owner)->create(['measurement_date' => '2026-12-01', 'weight_kg' => '61.20', 'waist_cm' => null]);
    $foreignGoal = Goal::factory()->for($other)->create(['title' => 'foreign-goal-marker']);
    FitnessGoalTarget::factory()->for($foreignGoal)->create();

    $exercise = Exercise::factory()->for($owner)->create(['archived_at' => now(), 'instructions' => 'Home instructions']);
    $exercise->syncMuscles(['chest' => 'primary', 'triceps' => 'secondary']);
    $sharedExercise = Exercise::factory()->shared()->create(['name' => 'Current shared press', 'name_km' => 'លំហាត់បច្ចុប្បន្ន']);
    Exercise::factory()->shared()->create(['name' => 'unreferenced-shared-exercise']);
    Exercise::factory()->for($other)->create(['name' => 'foreign-exercise-marker']);
    $program = WorkoutProgram::factory()->for($owner)->archived()->create();
    $day = WorkoutProgramDay::factory()->for($program)->create(['position' => 2]);
    $prescription = WorkoutProgramExercise::factory()->for($day)->for($sharedExercise)->create(['position' => 3, 'planned_load_kg' => '44.05']);
    $session = WorkoutSession::factory()->for($owner)->completed()->create([
        'workout_program_id' => $program->id, 'workout_program_day_id' => $day->id, 'program_name' => 'Recorded program',
        'workout_date' => '2026-11-18', 'timezone' => 'America/Los_Angeles', 'started_at' => '2026-11-18 01:01:00',
    ]);
    $active = WorkoutSession::factory()->for($owner)->create();
    $cancelled = WorkoutSession::factory()->for($owner)->create(['status' => 'cancelled', 'cancelled_at' => now()]);
    $loggedExercise = WorkoutSessionExercise::factory()->for($session)->for($sharedExercise)->create([
        'workout_program_exercise_id' => $prescription->id, 'exercise_name' => 'Recorded old press', 'exercise_name_km' => 'លំហាត់ចាស់',
        'planned_load_kg' => '44.05', 'prescription_notes' => 'Original cues',
    ]);
    $set = WorkoutSet::factory()->for($loggedExercise)->completed()->create(['load_kg' => '44.10', 'notes' => 'Workout note']);

    $personalFood = Food::factory()->for($owner)->create([
        'archived_at' => now(), 'protein_g' => '0', 'fat_g' => null, 'calories_kcal' => '123.456',
        'source_snapshot' => ['type' => 'label', 'reference' => 'Original personal label',
            'nutrition' => ['reference_amount' => '100.000', 'reference_unit' => 'g', 'calories_kcal' => '100.000', 'api_key' => 'source-secret-marker']],
    ]);
    $sharedFood = Food::factory()->shared()->create(['name' => 'Current shared food', 'image_path' => 'foods/private-path-marker.png']);
    Food::factory()->shared()->create(['name' => 'unreferenced-shared-food']);
    Food::factory()->for($other)->create(['name' => 'foreign-food-marker']);
    $personalServing = FoodServing::factory()->for($sharedFood)->for($owner)->create(['archived_at' => now(), 'measure_amount' => '71.003', 'measure_unit' => 'ml']);
    $sharedServing = FoodServing::factory()->for($sharedFood)->create();
    FoodServing::factory()->for($sharedFood)->create(['name' => 'unreferenced-shared-serving']);
    $foodSnapshot = FoodNutritionCalculator::foodSnapshot($sharedFood);
    $foodSnapshot['name'] = 'Historical food';
    $foodSnapshot['name_km'] = 'អាហារក្នុងប្រវត្តិ';
    $foodSnapshot['nutrients']['protein_g'] = '0.000';
    $foodSnapshot['nutrients']['fat_g'] = null;
    $foodSnapshot['source']['hash'] = 'historical-secret-marker';

    $servingSnapshot = FoodNutritionCalculator::servingSnapshot($sharedServing);
    $servingSnapshot['name'] = 'Historical serving';
    $diary = FoodDiaryEntry::factory()->for($owner)->for($sharedFood)->create([
        'food_serving_id' => $sharedServing->id, 'food_snapshot' => $foodSnapshot, 'serving_snapshot' => $servingSnapshot,
        'diary_date' => '2026-12-01', 'quantity' => '1.021', 'quantity_unit' => 'portion',
        'equivalent_amount' => '16.223451', 'calories_kcal' => '107.234', 'protein_g' => '0.000', 'fat_g' => null,
    ]);
    $estimate = app(NutritionTargetEstimator::class)->estimate([
        'age' => 28, 'height_cm' => '170.00', 'weight_kg' => '74.00', 'coefficient' => 'male', 'activity_level' => 'moderately_active',
    ], 'maintenance');
    expect($estimate)->not->toBeNull();
    $savedEstimate = NutritionTarget::factory()->for($owner)->create([
        ...$estimate['outputs'], 'source_type' => 'estimated',
        'estimation_snapshot' => [...$estimate, 'inputs' => [...$estimate['inputs'], 'token' => 'estimate-secret-marker']],
    ]);
    $stop = NutritionTarget::factory()->for($owner)->create(['calories_kcal' => null, 'notes' => 'Stopped tracking']);

    $journalText = "  កំណត់ហេតុ ❤️\n\nKeep this tab\tand spaces.  \n";
    $entry = JournalEntry::factory()->for($owner)->create(['journal_date' => '2026-12-01', 'content' => $journalText]);
    JournalEntry::factory()->for($other)->create(['content' => 'foreign-journal-marker']);

    $bytes = $this->actingAs($owner)->withSession(exportConfirmation())->post(route('account-data.export'))
        ->assertDownload()->streamedContent();
    $json = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
    $sections = $json['sections'];

    foreach ($platform as $key => $model) {
        expect($sections['platform'][$key]['id'])->toBe($model->id);
    }
    expect($sections['platform']['personal_profile']['date_of_birth'])->toBe('2001-03-18')
        ->and($sections['platform']['fitness_profile']['height_cm'])->toBe('170.02')
        ->and($sections['platform']['feature_preferences'])->toHaveCount(1)
        ->and($sections['platform']['feature_preferences'][0]['id'])->toBe($feature->id)
        ->and($sections['platform']['feature_preferences'][0]['is_enabled'])->toBeFalse()
        ->and($sections['platform']['admin_capabilities'])->toBe(['manage_shared_catalogs'])
        ->and($json['conventions']['account_timezone'])->toBe('America/Los_Angeles')
        ->and($json['conventions']['account_measurement_system'])->toBe('imperial');

    $body = $sections['goals_and_body_progress'];
    expect(array_column($body['goals'], 'id'))->toBe($goals->pluck('id')->all())
        ->and(array_column($body['goals'], 'status'))->toBe(['active', 'paused', 'completed', 'archived'])
        ->and(array_column($body['target_revisions'], 'id'))->toBe([$target->id, $targetTwo->id])
        ->and($body['target_revisions'][0]['target_value'])->toBe('62.05')
        ->and($body['target_revisions'][0]['created_at'])->toBe('2026-11-15T19:00:00Z')
        ->and(array_column($body['phases'], 'id'))->toBe([$phase->id])
        ->and($body['phase_goals'])->toBe([['fitness_phase_id' => $phase->id, 'goal_id' => $goals->last()->id, 'unavailable_references' => []]])
        ->and($body['measurements'][0]['weight_kg'])->toBe('61.20')
        ->and($body['measurements'][0]['waist_cm'])->toBeNull()
        ->and(array_column($body['measurements'], 'id'))->toBe([$measurement->id]);

    $workouts = $sections['workouts'];
    expect(array_column($workouts['exercises'], 'id'))->toBe([$exercise->id])
        ->and(array_column($workouts['exercise_muscles'], 'role', 'muscle_key'))->toEqual(['chest' => 'primary', 'triceps' => 'secondary'])
        ->and(array_column($workouts['programs'], 'id'))->toBe([$program->id])
        ->and(array_column($workouts['program_days'], 'id'))->toBe([$day->id])
        ->and($workouts['program_days'][0]['position'])->toBe(2)
        ->and(array_column($workouts['program_exercises'], 'id'))->toBe([$prescription->id])
        ->and($workouts['program_exercises'][0]['planned_load_kg'])->toBe('44.05')
        ->and(array_column($workouts['sessions'], 'id'))->toBe([$session->id, $active->id, $cancelled->id])
        ->and(array_column($workouts['sessions'], 'status'))->toBe(['completed', 'active', 'cancelled'])
        ->and($workouts['sessions'][0]['workout_date'])->toBe('2026-11-18')
        ->and($workouts['sessions'][0]['started_at'])->toBe('2026-11-17T18:01:00Z')
        ->and(array_column($workouts['session_exercises'], 'id'))->toBe([$loggedExercise->id])
        ->and($workouts['session_exercises'][0]['exercise_name_km'])->toBe('លំហាត់ចាស់')
        ->and($workouts['session_exercises'][0]['exercise_name'])->toBe('Recorded old press')
        ->and(array_column($workouts['sets'], 'id'))->toBe([$set->id])
        ->and($workouts['sets'][0]['load_kg'])->toBe('44.10');
    $nutrition = $sections['nutrition'];
    expect(array_column($nutrition['foods'], 'id'))->toBe([$personalFood->id])
        ->and($nutrition['foods'][0]['calories_kcal'])->toBe('123.456')
        ->and($nutrition['foods'][0]['source_snapshot']['reference'])->toBe('Original personal label')
        ->and(array_column($nutrition['servings'], 'id'))->toBe([$personalServing->id])
        ->and($nutrition['servings'][0]['food_id'])->toBe($sharedFood->id)
        ->and($nutrition['servings'][0]['measure_amount'])->toBe('71.003')
        ->and(array_column($nutrition['diary_entries'], 'id'))->toBe([$diary->id])
        ->and($nutrition['diary_entries'][0]['equivalent_amount'])->toBe('16.223451')
        ->and($nutrition['diary_entries'][0]['calories_kcal'])->toBe('107.234')
        ->and($nutrition['diary_entries'][0]['protein_g'])->toBe('0.000')
        ->and($nutrition['diary_entries'][0]['fat_g'])->toBeNull()
        ->and($nutrition['diary_entries'][0]['food_snapshot']['name'])->toBe('Historical food')
        ->and($nutrition['diary_entries'][0]['serving_snapshot']['name'])->toBe('Historical serving')
        ->and(array_column($nutrition['target_revisions'], 'id'))->toBe([$savedEstimate->id, $stop->id])
        ->and($nutrition['target_revisions'][0]['estimation_snapshot'])->toBe($estimate)
        ->and($nutrition['target_revisions'][1]['estimation_snapshot'])->toBeNull()
        ->and($nutrition['target_revisions'][1]['calories_kcal'])->toBeNull();

    $references = $sections['current_shared_references'];
    expect(array_column($references['exercises'], 'id'))->toBe([$sharedExercise->id])
        ->and($references['exercises'][0]['name'])->toBe('Current shared press')
        ->and(array_column($references['foods'], 'id'))->toBe([$sharedFood->id])
        ->and($references['foods'][0]['name'])->toBe('Current shared food')
        ->and(array_column($references['servings'], 'id'))->toBe([$sharedServing->id])
        ->and(array_column($sections['journal']['entries'], 'id'))->toBe([$entry->id])
        ->and($sections['journal']['entries'][0]['journal_date'])->toBe('2026-12-01')
        ->and($sections['journal']['entries'][0]['content'])->toBe($journalText)
        ->and($bytes)->not->toContain(
            'foreign-', 'unreferenced-shared-', 'secret-marker', 'audit-only-marker', 'private-path-marker',
            'private-passkey-name', 'legacy-private-capability', '"password"', '"remember_token"',
            '"auth_version"', '"creation_token"', '"two_factor_secret"', '"two_factor_recovery_codes"',
            '"credential"', '"revision"', '"image_path"', '"demonstration_file"',
        );
});

test('foreign references and associated copied metadata are redacted while deleted historical sources remain', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $foreignFood = Food::factory()->for($other)->create(['name' => 'PRIVATE FOOD COPY']);
    $foreignServing = FoodServing::factory()->for($foreignFood)->for($other)->create(['name' => 'PRIVATE SERVING COPY']);
    $linked = FoodDiaryEntry::factory()->for($owner)->for($foreignFood)->create([
        'food_serving_id' => $foreignServing->id, 'serving_snapshot' => FoodNutritionCalculator::servingSnapshot($foreignServing),
    ]);
    $deleted = Food::factory()->for($owner)->create(['name' => 'Allowed historical snapshot']);
    $unlinked = FoodDiaryEntry::factory()->for($owner)->for($deleted)->create();
    $deleted->delete();
    $sharedFood = Food::factory()->shared()->create();
    $mismatched = FoodDiaryEntry::factory()->for($owner)->for($sharedFood)->create(['food_snapshot' => FoodNutritionCalculator::foodSnapshot($foreignFood)]);
    $privateParentServing = FoodServing::factory()->for($foreignFood)->for($owner)->create();

    $foreignExercise = Exercise::factory()->for($other)->create(['name' => 'PRIVATE EXERCISE COPY']);
    $foreignProgram = WorkoutProgram::factory()->for($other)->create(['name' => 'PRIVATE PROGRAM COPY']);
    $foreignDay = WorkoutProgramDay::factory()->for($foreignProgram)->create(['name' => 'PRIVATE DAY COPY']);
    $foreignPrescription = WorkoutProgramExercise::factory()->for($foreignDay)->for($foreignExercise)->create();
    $session = WorkoutSession::factory()->for($owner)->create([
        'workout_program_id' => $foreignProgram->id, 'workout_program_day_id' => $foreignDay->id,
        'name' => $foreignDay->name, 'day_name' => $foreignDay->name, 'program_name' => $foreignProgram->name,
    ]);
    WorkoutSessionExercise::factory()->for($session)->for($foreignExercise)->create([
        'workout_program_exercise_id' => $foreignPrescription->id,
        'exercise_name' => 'PRIVATE EXERCISE COPY', 'prescription_notes' => 'PRIVATE PRESCRIPTION COPY',
    ]);
    $phase = FitnessPhase::factory()->for($owner)->create();
    $goal = Goal::factory()->for($other)->create();
    DB::table('fitness_phase_goal')->insert(['fitness_phase_id' => $phase->id, 'goal_id' => $goal->id]);

    $bytes = $this->actingAs($owner)->withSession(exportConfirmation())->post(route('account-data.export'))->assertDownload()->streamedContent();
    $sections = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR)['sections'];
    $diary = array_column($sections['nutrition']['diary_entries'], null, 'id');
    expect($bytes)->not->toContain('PRIVATE FOOD', 'PRIVATE SERVING', 'PRIVATE EXERCISE', 'PRIVATE PROGRAM', 'PRIVATE DAY', 'PRIVATE PRESCRIPTION');
    expect($diary[$linked->id]['food_id'])->toBeNull()
        ->and($diary[$linked->id]['food_serving_id'])->toBeNull()
        ->and($diary[$linked->id]['food_snapshot'])->toBeNull()
        ->and($diary[$linked->id]['serving_snapshot'])->toBeNull()
        ->and($diary[$linked->id]['unavailable_references'])->toContain('food_id', 'food_serving_id')
        ->and($diary[$unlinked->id]['food_id'])->toBeNull()
        ->and($diary[$unlinked->id]['food_snapshot']['name'])->toBe('Allowed historical snapshot')
        ->and($diary[$unlinked->id]['unavailable_references'])->toBe([])
        ->and($diary[$mismatched->id]['food_id'])->toBe($sharedFood->id)
        ->and($diary[$mismatched->id]['food_snapshot'])->toBeNull()
        ->and($diary[$mismatched->id]['unavailable_references'])->toBe(['food_snapshot.id'])
        ->and($sections['nutrition']['servings'][0]['id'])->toBe($privateParentServing->id)
        ->and($sections['nutrition']['servings'][0]['food_id'])->toBeNull()
        ->and($sections['workouts']['sessions'][0]['unavailable_references'])->toBe(['workout_program_id', 'workout_program_day_id'])
        ->and($sections['workouts']['session_exercises'][0]['unavailable_references'])->toBe(['exercise_id', 'workout_program_exercise_id'])
        ->and($sections['goals_and_body_progress']['phase_goals'][0]['goal_id'])->toBeNull()
        ->and($sections['current_shared_references']['exercises'])->toBe([])
        ->and($sections['current_shared_references']['servings'])->toBe([]);
});

test('the temporary file is removed when the attachment finishes streaming', function () {
    $owner = User::factory()->create();
    $temporary = null;
    $this->mock(ExportAccountData::class, function ($mock) use (&$temporary): void {
        $mock->shouldReceive('write')->once()->andReturnUsing(function (int $id, $stream, CarbonInterface $at) use (&$temporary): void {
            $temporary = stream_get_meta_data($stream)['uri'];
            (new ExportAccountData)->write($id, $stream, $at);
        });
    });

    $response = $this->actingAs($owner)->withSession(exportConfirmation())->post(route('account-data.export'))->assertDownload();
    expect(is_file($temporary))->toBeTrue();
    $response->streamedContent();
    clearstatcache();
    expect(is_file($temporary))->toBeFalse();
});

test('generation failures discard incomplete output and report a generic error without record contents', function () {
    $owner = User::factory()->create();
    $temporary = null;
    Log::spy();
    $this->mock(ExportAccountData::class, function ($mock) use (&$temporary): void {
        $mock->shouldReceive('write')->once()->andReturnUsing(function (int $id, $stream) use (&$temporary): never {
            $temporary = stream_get_meta_data($stream)['uri'];
            fwrite($stream, 'Private fixture record');
            throw new RuntimeException('Private fixture record');
        });
    });

    $this->actingAs($owner)->withSession(exportConfirmation())->post(route('account-data.export'))
        ->assertRedirect(route('account-data.edit'))->assertHeaderMissing('Content-Disposition')
        ->assertSessionHasErrors(['export' => 'Your export could not be prepared. Please try again.']);
    clearstatcache();
    expect(is_file($temporary))->toBeFalse();
    Log::shouldHaveReceived('warning')->once()->with('Account data export preparation failed.');
});

test('an account suspended during preparation cannot receive the finished file', function () {
    $owner = User::factory()->create();
    $this->mock(ExportAccountData::class, function ($mock) use ($owner): void {
        $mock->shouldReceive('write')->once()->andReturnUsing(function (int $id, $stream, CarbonInterface $at) use ($owner): void {
            (new ExportAccountData)->write($id, $stream, $at);
            User::query()->whereKey($owner->id)->update(['suspended_at' => now(), 'auth_version' => 5]);
        });
    });
    $this->actingAs($owner)->withSession(exportConfirmation())->post(route('account-data.export'))
        ->assertRedirect(route('account.suspended'))->assertHeaderMissing('Content-Disposition');
    $this->assertGuest();
});

test('large exports write bounded batches to a temporary stream without retaining a full document', function () {
    $owner = User::factory()->create();
    $content = str_repeat('Synthetic journal entry. ', 400);
    foreach (range(0, 7) as $batch) {
        $rows = [];
        foreach (range(0, 199) as $offset) {
            $rows[] = [
                'user_id' => $owner->id,
                'journal_date' => now()->subDays($batch * 200 + $offset)->toDateString(),
                'content' => $content,
            ];
        }
        DB::table('journal_entries')->insert($rows);
    }
    unset($rows);

    $stream = tmpfile();
    try {
        memory_reset_peak_usage();
        $baseline = memory_get_usage();
        app(ExportAccountData::class)->write($owner->id, $stream, now());
        $used = memory_get_peak_usage() - $baseline;
        expect(ftell($stream))->toBeGreaterThan(15 * 1024 * 1024)
            ->and($used)->toBeLessThan(10 * 1024 * 1024);
        rewind($stream);
        $json = json_decode(stream_get_contents($stream), true, flags: JSON_THROW_ON_ERROR);
        expect($json['sections']['journal']['entries'])->toHaveCount(1600);
    } finally {
        fclose($stream);
    }
});
