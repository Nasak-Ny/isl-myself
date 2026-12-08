<?php

namespace Tests;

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
use App\Support\FoodNutritionCalculator;
use App\Support\NutritionTargetEstimator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

final class AccountDeletionFixture
{
    public static function populate(User $owner, Exercise $sharedExercise, Food $sharedFood, FoodServing $sharedServing): array
    {
        $profile = UserProfile::factory()->for($owner)->create();
        $fitness = FitnessProfile::factory()->for($owner)->create();
        $preferences = UserPreference::factory()->for($owner)->create();
        $feature = $owner->featurePreferences()->create(['feature_key' => 'health_fitness', 'is_enabled' => false]);
        $passkey = DB::table('passkeys')->insertGetId([
            'user_id' => $owner->id, 'name' => 'Synthetic passkey',
            'credential_id' => 'fixture-key-'.$owner->id, 'credential' => '{"id":"synthetic-deletion-fixture"}',
        ]);
        $sessionIds = ['test-deletion-'.$owner->id.'-a', 'test-deletion-'.$owner->id.'-b'];
        foreach ($sessionIds as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        }
        Password::broker()->createToken($owner);

        $goal = Goal::factory()->for($owner)->create(['status' => 'archived', 'archived_at' => now(), 'kind' => 'body_weight']);
        $target = FitnessGoalTarget::factory()->for($goal)->create();
        $phase = FitnessPhase::factory()->for($owner)->ended('2026-12-01')->create(['start_date' => '2026-11-01']);
        DB::table('fitness_phase_goal')->insert(['fitness_phase_id' => $phase->id, 'goal_id' => $goal->id]);
        $measurement = BodyMeasurement::factory()->for($owner)->create();

        $exercise = Exercise::factory()->for($owner)->create(['archived_at' => now()]);
        $exercise->syncMuscles(['chest' => 'primary', 'triceps' => 'secondary']);
        $program = WorkoutProgram::factory()->for($owner)->archived()->create();
        $day = WorkoutProgramDay::factory()->for($program)->create();
        $prescription = WorkoutProgramExercise::factory()->for($day)->for($sharedExercise)->create();
        $completed = WorkoutSession::factory()->for($owner)->completed()->create(['workout_program_id' => $program->id, 'workout_program_day_id' => $day->id]);
        $active = WorkoutSession::factory()->for($owner)->create();
        $cancelled = WorkoutSession::factory()->for($owner)->create(['status' => 'cancelled', 'cancelled_at' => now()]);
        $snapshot = WorkoutSessionExercise::factory()->for($completed)->for($exercise)->create(['workout_program_exercise_id' => $prescription->id]);
        $set = WorkoutSet::factory()->for($snapshot)->completed()->create();

        $food = Food::factory()->for($owner)->create(['archived_at' => now()]);
        $personalServing = FoodServing::factory()->for($food)->for($owner)->create();
        $attachedServing = FoodServing::factory()->for($sharedFood)->for($owner)->create(['archived_at' => now()]);
        $diary = FoodDiaryEntry::factory()->for($owner)->for($sharedFood)->create([
            'food_serving_id' => $sharedServing->id,
            'serving_snapshot' => FoodNutritionCalculator::servingSnapshot($sharedServing),
        ]);
        $estimate = app(NutritionTargetEstimator::class)->estimate([
            'age' => 28, 'height_cm' => '170.00', 'weight_kg' => '74.00', 'coefficient' => 'male', 'activity_level' => 'moderately_active',
        ], 'maintenance');
        $revision = NutritionTarget::factory()->for($owner)->create(['source_type' => 'estimated', 'estimation_snapshot' => $estimate]);
        $stop = NutritionTarget::factory()->for($owner)->create(['calories_kcal' => null]);
        $journal = JournalEntry::factory()->for($owner)->create(['content' => "  កំណត់ហេតុ\nSynthetic entry\n"]);

        return [
            'users' => [$owner->id],
            'user_profiles' => [$profile->id],
            'fitness_profiles' => [$fitness->id],
            'user_preferences' => [$preferences->id],
            'user_feature_preferences' => [$feature->id],
            'passkeys' => [$passkey],
            'sessions' => $sessionIds,
            'goals' => [$goal->id],
            'fitness_goal_targets' => [$target->id],
            'fitness_phases' => [$phase->id],
            'body_measurements' => [$measurement->id],
            'exercises' => [$exercise->id],
            'exercise_muscles' => $exercise->muscles()->pluck('id')->all(),
            'workout_programs' => [$program->id],
            'workout_program_days' => [$day->id],
            'workout_program_exercises' => [$prescription->id],
            'workout_sessions' => [$completed->id, $active->id, $cancelled->id],
            'workout_session_exercises' => [$snapshot->id],
            'workout_sets' => [$set->id],
            'foods' => [$food->id],
            'food_servings' => [$personalServing->id, $attachedServing->id],
            'food_diary_entries' => [$diary->id],
            'nutrition_targets' => [$revision->id, $stop->id],
            'journal_entries' => [$journal->id],
        ];
    }
}
