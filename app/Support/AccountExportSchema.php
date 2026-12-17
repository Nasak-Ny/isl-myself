<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use RuntimeException;
use SensitiveParameter;

final class AccountExportSchema
{
    private const TIMESTAMPS = ['created_at' => 'instant', 'updated_at' => 'instant'];

    private const NUTRIENTS = ['calories_kcal' => 3, 'protein_g' => 3, 'carbohydrates_g' => 3, 'fat_g' => 3];

    private const BASIS = ['reference_amount' => 3, 'reference_unit' => 'text', 'reference_label' => 'text'];

    private const FOOD_SOURCE = [
        'type' => 'text', 'reference' => 'text',
        'nutrition' => [...self::BASIS, ...self::NUTRIENTS],
    ];

    private const FOOD_SNAPSHOT = [
        'id' => 'id', 'name' => 'text', 'name_km' => 'text', 'brand' => 'text', 'category' => 'text',
        'reference_basis' => self::BASIS, 'nutrients' => self::NUTRIENTS,
        'source' => ['type' => 'text', 'reference' => 'text', 'is_estimated' => 'bool'],
        'original_source' => self::FOOD_SOURCE,
    ];

    private const SERVING_QUANTITIES = [
        'equivalent_amount' => 3, 'measure_amount' => 3, 'measure_unit' => 'text', 'is_estimated' => 'bool',
    ];

    private const SERVING_SNAPSHOT = [
        'id' => 'id', 'name' => 'text', 'name_km' => 'text', ...self::SERVING_QUANTITIES,
        'source_reference' => 'text', 'reference_basis' => self::BASIS,
    ];

    private const RECIPE_SNAPSHOT = [
        'name' => 'text', 'serving_yield' => 3, 'is_yield_estimated' => 'bool',
        'ingredients' => ['*' => [
            'name' => 'text', 'name_km' => 'text', 'quantity' => 3, 'quantity_unit' => 'text',
            'basis' => self::BASIS, 'nutrients' => self::NUTRIENTS, 'is_estimated' => 'bool',
            'serving' => ['name' => 'text', 'name_km' => 'text', 'equivalent_amount' => 3, 'measure_amount' => 3, 'measure_unit' => 'text'],
        ]],
    ];

    private const ESTIMATE = [
        'calculator_version' => 'id', 'safety_policy_version' => 'id', 'equation' => 'text',
        'inputs' => ['age' => 'id', 'height_cm' => 'text', 'weight_kg' => 'text', 'coefficient' => 'text', 'activity_level' => 'text'],
        'activity_multiplier' => 'text', 'objective' => 'text', 'ree_kcal' => 'text', 'tdee_kcal' => 'text',
        'maintenance_kcal' => 'text', 'requested_adjustment_kcal' => 'text', 'applied_adjustment_kcal' => 'text',
        'initial_protein_per_kg' => 'text', 'initial_protein_g' => 'text', 'protein_adjusted' => 'bool',
        'fat_energy_percent' => 'text',
        'outputs' => ['calories_kcal' => 'text', 'protein_g' => 'text', 'carbohydrates_g' => 'text', 'fat_g' => 'text'],
        'rounding' => [
            'maintenance' => 'text', 'adjustment' => 'text', 'macronutrients' => 'text', 'energy_tolerance_kcal' => 'text',
        ],
    ];

    private const RECORDING = ['tracking_mode' => 'text', 'load_convention' => 'text', 'equipment_type' => 'text'];

    private const PRESCRIPTION = [
        ...self::RECORDING, 'planned_sets' => 'id', 'planned_reps_min' => 'id', 'planned_reps_max' => 'id',
        'planned_duration_seconds' => 'id', 'planned_load_kg' => 2, 'rest_seconds' => 'id',
    ];

    private const EXERCISE_REFERENCE = [
        'id' => 'id', 'name' => 'text', 'name_km' => 'text', ...self::RECORDING, 'archived_at' => 'instant',
    ];

    private const FOOD_REFERENCE = [
        'id' => 'id', 'name' => 'text', 'name_km' => 'text', 'brand' => 'text', 'category' => 'text',
        ...self::BASIS, 'archived_at' => 'instant',
    ];

    private const SERVING_REFERENCE = [
        'id' => 'id', 'food_id' => 'id', 'name' => 'text', 'name_km' => 'text',
        ...self::BASIS, ...self::SERVING_QUANTITIES, 'archived_at' => 'instant',
    ];

    private const FIELDS = [
        'users' => [
            'id' => 'id', 'name' => 'text', 'email' => 'text', 'locale' => 'text', 'email_verified_at' => 'instant',
            'onboarding_step' => 'id', 'onboarding_completed_at' => 'instant',
            'eligibility_acknowledged_at' => 'instant', 'eligibility_policy_version' => 'text', ...self::TIMESTAMPS,
        ],
        'user_profiles' => [
            'id' => 'id', 'display_name' => 'text', 'date_of_birth' => 'date', 'gender' => 'text', 'bio' => 'text',
            ...self::TIMESTAMPS,
        ],
        'fitness_profiles' => [
            'id' => 'id', 'height_cm' => 2, 'training_experience' => 'text',
            'activity_level' => 'text', 'training_environment' => 'text', ...self::TIMESTAMPS,
        ],
        'user_preferences' => [
            'id' => 'id', 'timezone' => 'text', 'measurement_system' => 'text', 'time_format' => 'text', ...self::TIMESTAMPS,
        ],
        'user_feature_preferences' => ['id' => 'id', 'feature_key' => 'text', 'is_enabled' => 'bool', ...self::TIMESTAMPS],
        'goals' => [
            'id' => 'id', 'domain_key' => 'text', 'kind' => 'text', 'title' => 'text', 'notes' => 'text', 'status' => 'text',
            'start_date' => 'date', 'target_date' => 'date', 'completed_at' => 'instant', 'archived_at' => 'instant',
            'recurrence_timezone' => 'text', ...self::TIMESTAMPS,
        ],
        'fitness_goal_targets' => [
            'id' => 'id', 'goal_id' => 'id', 'comparison' => 'text', 'target_value' => 2, 'target_upper_value' => 2,
            'effective_from' => 'date', 'created_at' => 'instant',
        ],
        'goal_schedule_windows' => [
            'id' => 'id', 'goal_id' => 'id', 'frequency' => 'text', 'paused' => 'bool', 'starts_at' => 'instant', 'ends_at' => 'instant',
        ],
        'goal_period_completions' => [
            'id' => 'id', 'goal_id' => 'id', 'period_start' => 'date', 'period_end' => 'date', 'completed_at' => 'instant',
        ],
        'fitness_phases' => [
            'id' => 'id', 'type' => 'text', 'title' => 'text', 'notes' => 'text', 'start_date' => 'date', 'end_date' => 'date',
            'ended_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'fitness_phase_goal' => ['fitness_phase_id' => 'id', 'goal_id' => 'id'],
        'body_measurements' => [
            'id' => 'id', 'measurement_date' => 'date', 'weight_kg' => 2, 'waist_cm' => 2, 'body_fat_percentage' => 2,
            'neck_cm' => 2, 'chest_cm' => 2, 'hip_cm' => 2, 'left_upper_arm_cm' => 2, 'right_upper_arm_cm' => 2,
            'left_thigh_cm' => 2, 'right_thigh_cm' => 2, 'left_calf_cm' => 2, 'right_calf_cm' => 2,
            'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'progress_photos' => [
            'id' => 'id', 'photo_date' => 'date', 'angle' => 'text', 'notes' => 'text',
            'image_width' => 'id', 'image_height' => 'id', 'image_bytes' => 'id',
            'thumbnail_width' => 'id', 'thumbnail_height' => 'id', 'thumbnail_bytes' => 'id',
            ...self::TIMESTAMPS,
        ],
        'exercises' => [
            ...self::EXERCISE_REFERENCE, 'instructions' => 'text', 'instructions_km' => 'text',
            'common_mistakes' => 'text', 'common_mistakes_km' => 'text', ...self::TIMESTAMPS,
        ],
        'exercise_muscles' => ['id' => 'id', 'exercise_id' => 'id', 'muscle_key' => 'text', 'role' => 'text'],
        'workout_programs' => ['id' => 'id', 'name' => 'text', 'description' => 'text', 'archived_at' => 'instant', ...self::TIMESTAMPS],
        'workout_program_days' => [
            'id' => 'id', 'workout_program_id' => 'id', 'name' => 'text', 'weekday' => 'id',
            'position' => 'id', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'workout_program_exercises' => [
            'id' => 'id', 'workout_program_day_id' => 'id', 'exercise_id' => 'id', 'position' => 'id',
            ...self::PRESCRIPTION, 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'workout_sessions' => [
            'id' => 'id', 'workout_program_id' => 'id', 'workout_program_day_id' => 'id', 'program_name' => 'text',
            'day_name' => 'text', 'name' => 'text', 'workout_date' => 'date', 'timezone' => 'text', 'status' => 'text',
            'started_at' => 'instant', 'completed_at' => 'instant', 'cancelled_at' => 'instant',
            'rest_ends_at' => 'instant', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'workout_session_exercises' => [
            'id' => 'id', 'workout_session_id' => 'id', 'exercise_id' => 'id', 'workout_program_exercise_id' => 'id',
            'exercise_name' => 'text', 'exercise_name_km' => 'text', 'position' => 'id', ...self::PRESCRIPTION,
            'prescription_notes' => 'text', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'workout_sets' => [
            'id' => 'id', 'workout_session_exercise_id' => 'id', 'position' => 'id', 'set_type' => 'text', 'status' => 'text',
            'load_kg' => 2, 'reps' => 'id', 'duration_seconds' => 'id', 'completed_at' => 'instant', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'cardio_activities' => [
            'id' => 'id', 'activity_type' => 'text', 'activity_date' => 'date', 'duration_seconds' => 'id',
            'distance_metres' => 'id', 'activity_count' => 'id', 'intensity' => 'id', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'foods' => [
            ...self::FOOD_REFERENCE, 'description' => 'text', ...self::NUTRIENTS, 'source_type' => 'text',
            'source_reference' => 'text', 'source_snapshot' => self::FOOD_SOURCE, 'is_estimated' => 'bool', ...self::TIMESTAMPS,
        ],
        'food_servings' => [...self::SERVING_REFERENCE, 'source_reference' => 'text', ...self::TIMESTAMPS],
        'food_diary_entries' => [
            'id' => 'id', 'food_id' => 'id', 'food_serving_id' => 'id', 'diary_date' => 'date', 'meal_type' => 'text',
            'entry_type' => 'text', 'recipe_id' => 'id', 'recipe_snapshot' => self::RECIPE_SNAPSHOT,
            'incomplete_nutrients' => ['calories_kcal' => 'bool', 'protein_g' => 'bool', 'carbohydrates_g' => 'bool', 'fat_g' => 'bool'],
            'food_snapshot' => self::FOOD_SNAPSHOT, 'serving_snapshot' => self::SERVING_SNAPSHOT,
            'quantity' => 3, 'quantity_unit' => 'text', 'equivalent_amount' => 6, ...self::NUTRIENTS,
            'is_estimated' => 'bool', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'meal_templates' => [
            'id' => 'id', 'name' => 'text', 'archived_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'meal_template_items' => [
            'id' => 'id', 'meal_template_id' => 'id', 'position' => 'id', 'food_id' => 'id', 'food_serving_id' => 'id',
            'food_snapshot' => self::FOOD_SNAPSHOT, 'serving_snapshot' => self::SERVING_SNAPSHOT,
            'quantity' => 3, 'quantity_unit' => 'text', 'equivalent_amount' => 6, ...self::NUTRIENTS,
            'is_estimated' => 'bool', ...self::TIMESTAMPS,
        ],
        'recipes' => [
            'id' => 'id', 'name' => 'text', 'serving_yield' => 3, 'is_yield_estimated' => 'bool',
            'archived_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'recipe_ingredients' => [
            'id' => 'id', 'recipe_id' => 'id', 'position' => 'id', 'food_id' => 'id', 'food_serving_id' => 'id',
            'food_snapshot' => self::FOOD_SNAPSHOT, 'serving_snapshot' => self::SERVING_SNAPSHOT,
            'quantity' => 3, 'quantity_unit' => 'text', 'equivalent_amount' => 6, ...self::NUTRIENTS,
            'is_estimated' => 'bool', ...self::TIMESTAMPS,
        ],
        'nutrition_targets' => [
            'id' => 'id', 'effective_from' => 'date', ...self::NUTRIENTS, 'notes' => 'text',
            'source_type' => 'text', 'estimation_snapshot' => self::ESTIMATE, 'created_at' => 'instant',
        ],
        'journal_entries' => ['id' => 'id', 'journal_date' => 'date', 'content' => 'text', ...self::TIMESTAMPS],
        'recovery_entries' => [
            'id' => 'id', 'recovery_date' => 'date', 'sleep_duration_seconds' => 'id',
            'sleep_quality' => 'id', 'energy' => 'id', 'muscle_soreness' => 'id', 'notes' => 'text', ...self::TIMESTAMPS,
        ],
        'habits' => [
            'id' => 'id', 'name' => 'text', 'description' => 'text', 'category' => 'text', 'timezone' => 'text',
            'status' => 'text', 'archived_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'habit_schedule_windows' => [
            'id' => 'id', 'habit_id' => 'id', 'mode' => 'text', 'weekdays' => 'integer_list',
            'weekly_target' => 'id', 'paused' => 'bool', 'starts_at' => 'instant', 'ends_at' => 'instant',
        ],
        'habit_completions' => [
            'id' => 'id', 'habit_id' => 'id', 'local_date' => 'date', 'completed_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'supplements' => [
            'id' => 'id', 'name' => 'text', 'default_amount' => 3, 'unit' => 'text', 'timezone' => 'text',
            'schedule_paused' => 'bool', 'schedule_status_on' => 'date', 'archived_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'supplement_schedule_windows' => [
            'id' => 'id', 'supplement_id' => 'id', 'slot_key' => 'text', 'label' => 'text', 'weekdays' => 'integer_list',
            'supplement_name' => 'text', 'amount' => 3, 'unit' => 'text', 'paused' => 'bool', 'starts_on' => 'date', 'ends_on' => 'date',
        ],
        'supplement_intakes' => [
            'id' => 'id', 'supplement_id' => 'id', 'schedule_window_id' => 'id', 'slot_key' => 'text', 'local_date' => 'date',
            'supplement_name' => 'text', 'amount' => 3, 'unit' => 'text', 'recorded_at' => 'instant', ...self::TIMESTAMPS,
        ],
        'shared_exercises' => [...self::EXERCISE_REFERENCE, 'catalog_key' => 'text'],
        'shared_foods' => [...self::FOOD_REFERENCE, 'catalog_key' => 'text'],
        'shared_food_servings' => [...self::SERVING_REFERENCE, 'catalog_key' => 'text'],
    ];

    /** @return list<string> */
    public static function columns(string $dataset): array
    {
        return array_keys(self::FIELDS[$dataset]);
    }

    /**
     * @param  array<array-key, mixed>  $record
     * @return array<string, mixed>
     */
    public static function record(string $dataset, #[SensitiveParameter] array $record): array
    {
        return self::fields($record, self::FIELDS[$dataset]);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function fields(#[SensitiveParameter] array $values, array $fields): array
    {
        $output = [];
        foreach ($fields as $field => $format) {
            $value = $values[$field] ?? null;
            if ($value === null) {
                $output[$field] = null;

                continue;
            }
            if (is_array($format)) {
                $nested = is_string($value) ? json_decode($value, true, flags: JSON_THROW_ON_ERROR) : $value;
                if (! is_array($nested)) {
                    throw new RuntimeException('An export record has an invalid snapshot.');
                }
                $output[$field] = isset($format['*'])
                    ? array_map(static fn (array $item): array => self::fields($item, $format['*']), $nested)
                    : self::fields($nested, $format);

                continue;
            }
            if (! is_scalar($value)) {
                throw new RuntimeException('An export record has an invalid field.');
            }
            if (is_int($format)) {
                $decimal = BigDecimal::of((string) $value);
                $output[$field] = (string) $decimal->toScale(max($decimal->getScale(), $format));

                continue;
            }

            $output[$field] = match ($format) {
                'id' => (int) $value,
                'integer_list' => self::integerList((string) $value),
                'bool' => (bool) $value,
                'date' => substr((string) $value, 0, 10),
                'instant' => CarbonImmutable::parse((string) $value, config()->string('app.timezone'))->utc()->format('Y-m-d\TH:i:s\Z'),
                'text' => (string) $value,
                default => throw new RuntimeException('An export field has an unsupported representation.'),
            };
        }

        return $output;
    }

    /** @return list<int> */
    private static function integerList(string $value): array
    {
        $decoded = json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! array_is_list($decoded) || array_filter($decoded, is_int(...)) !== $decoded) {
            throw new RuntimeException('An export record has an invalid integer list.');
        }

        return $decoded;
    }
}
