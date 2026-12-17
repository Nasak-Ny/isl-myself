<?php

namespace App\Actions;

use App\Support\AccountExportSchema;
use App\Support\AdminCapability;
use Carbon\CarbonInterface;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SensitiveParameter;

class ExportAccountData
{
    private const PAGE_SIZE = 200;

    private const COLLECTIONS = [
        'platform' => ['feature_preferences' => 'user_feature_preferences'],
        'goals_and_body_progress' => [
            'goals' => 'goals', 'target_revisions' => 'fitness_goal_targets', 'phases' => 'fitness_phases',
            'phase_goals' => 'fitness_phase_goal', 'measurements' => 'body_measurements',
            'schedule_windows' => 'goal_schedule_windows', 'period_completions' => 'goal_period_completions',
            'progress_photos' => 'progress_photos',
        ],
        'workouts' => [
            'exercises' => 'exercises', 'exercise_muscles' => 'exercise_muscles', 'programs' => 'workout_programs',
            'program_days' => 'workout_program_days', 'program_exercises' => 'workout_program_exercises',
            'sessions' => 'workout_sessions', 'session_exercises' => 'workout_session_exercises', 'sets' => 'workout_sets',
            'cardio_activities' => 'cardio_activities',
        ],
        'nutrition' => [
            'foods' => 'foods', 'servings' => 'food_servings', 'diary_entries' => 'food_diary_entries', 'target_revisions' => 'nutrition_targets',
            'meal_templates' => 'meal_templates', 'meal_template_items' => 'meal_template_items',
            'recipes' => 'recipes', 'recipe_ingredients' => 'recipe_ingredients',
        ],
        'journal' => ['entries' => 'journal_entries'],
        'recovery' => ['entries' => 'recovery_entries'],
        'habits' => ['habits' => 'habits', 'schedule_windows' => 'habit_schedule_windows', 'completions' => 'habit_completions'],
        'supplements' => ['supplements' => 'supplements', 'schedule_windows' => 'supplement_schedule_windows', 'intakes' => 'supplement_intakes'],
        'current_shared_references' => [
            'exercises' => 'shared_exercises', 'foods' => 'shared_foods', 'servings' => 'shared_food_servings',
        ],
    ];

    private const PARENTS = [
        'fitness_goal_targets' => ['goal_id', 'goals'],
        'goal_schedule_windows' => ['goal_id', 'goals'],
        'goal_period_completions' => ['goal_id', 'goals'],
        'fitness_phase_goal' => ['fitness_phase_id', 'fitness_phases'],
        'exercise_muscles' => ['exercise_id', 'exercises'],
        'workout_program_days' => ['workout_program_id', 'workout_programs'],
        'workout_program_exercises' => ['workout_program_day_id', 'workout_program_days'],
        'workout_session_exercises' => ['workout_session_id', 'workout_sessions'],
        'workout_sets' => ['workout_session_exercise_id', 'workout_session_exercises'],
        'meal_template_items' => ['meal_template_id', 'meal_templates'],
        'recipe_ingredients' => ['recipe_id', 'recipes'],
        'habit_schedule_windows' => ['habit_id', 'habits'],
        'habit_completions' => ['habit_id', 'habits'],
        'supplement_schedule_windows' => ['supplement_id', 'supplements'],
        'supplement_intakes' => ['supplement_id', 'supplements'],
    ];

    private const REFERENCES = [
        'fitness_phase_goal' => ['goal_id' => 'goals'],
        'workout_program_exercises' => ['exercise_id' => 'exercises'],
        'workout_sessions' => ['workout_program_id' => 'workout_programs', 'workout_program_day_id' => 'workout_program_days'],
        'workout_session_exercises' => ['exercise_id' => 'exercises', 'workout_program_exercise_id' => 'workout_program_exercises'],
        'food_servings' => ['food_id' => 'foods'],
        'food_diary_entries' => ['food_id' => 'foods', 'food_serving_id' => 'food_servings', 'recipe_id' => 'recipes'],
        'meal_template_items' => ['food_id' => 'foods', 'food_serving_id' => 'food_servings'],
        'recipe_ingredients' => ['food_id' => 'foods', 'food_serving_id' => 'food_servings'],
        'supplement_intakes' => ['schedule_window_id' => 'supplement_schedule_windows'],
    ];

    private const COPIED_FIELDS = [
        'workout_sessions' => [
            'workout_program_id' => ['program_name'],
            'workout_program_day_id' => ['day_name', 'name'],
        ],
        'workout_session_exercises' => [
            'exercise_id' => ['exercise_name', 'exercise_name_km'],
            'workout_program_exercise_id' => [
                'prescription_notes', 'planned_sets', 'planned_reps_min', 'planned_reps_max',
                'planned_duration_seconds', 'planned_load_kg', 'rest_seconds',
            ],
        ],
        'food_diary_entries' => ['food_id' => ['food_snapshot'], 'food_serving_id' => ['serving_snapshot'], 'recipe_id' => ['recipe_snapshot']],
        'meal_template_items' => ['food_id' => ['food_snapshot', 'serving_snapshot'], 'food_serving_id' => ['serving_snapshot']],
        'recipe_ingredients' => ['food_id' => ['food_snapshot', 'serving_snapshot'], 'food_serving_id' => ['serving_snapshot']],
    ];

    private const FOOD_SNAPSHOT_REFERENCES = ['food_snapshot' => 'foods', 'serving_snapshot' => 'food_servings'];

    private const FOOD_SNAPSHOT_COLLECTIONS = ['food_diary_entries', 'meal_template_items', 'recipe_ingredients'];

    /** @param resource $stream */
    public function write(int $ownerId, $stream, CarbonInterface $generatedAt): void
    {
        $db = DB::connection();
        if (in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            if ($db->transactionLevel() !== 0) {
                throw new RuntimeException('The export requires a dedicated read transaction.');
            }

            $db->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
        } elseif ($db->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The current database driver has no configured export snapshot strategy.');
        }

        $db->transaction(function () use ($db, $ownerId, $stream, $generatedAt): void {
            $account = $db->table('users')->where('id', $ownerId)->first(AccountExportSchema::columns('users'));
            if ($account === null) {
                throw new RuntimeException('The export account is unavailable.');
            }

            $profile = $this->singleton($db, $ownerId, 'user_profiles');
            $fitnessProfile = $this->singleton($db, $ownerId, 'fitness_profiles');
            $preferences = $this->singleton($db, $ownerId, 'user_preferences');
            $capabilities = $db->table('admin_permissions')->where('user_id', $ownerId)
                ->whereIn('capability', array_column(AdminCapability::cases(), 'value'))
                ->orderBy('capability')->pluck('capability')
                ->filter(fn (string $value): bool => AdminCapability::tryFrom($value) !== null)->values()->all();

            $metadata = [
                'schema_version' => 1,
                'application' => 'isl-myself',
                'generated_at' => $generatedAt->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
                'account_id' => $ownerId,
                'conventions' => [
                    'instant_timezone' => 'UTC',
                    'application_timezone' => config()->string('app.timezone'),
                    'account_timezone' => $preferences['timezone'] ?? null,
                    'account_measurement_system' => $preferences['measurement_system'] ?? null,
                    'civil_dates' => 'YYYY-MM-DD',
                    'fixed_precision_values' => 'decimal strings',
                    'canonical_units' => [
                        'weight_and_load' => 'kg', 'body_dimensions' => 'cm', 'nutrients_and_mass' => 'g',
                        'volume' => 'ml', 'energy' => 'kcal', 'duration' => 'seconds', 'body_fat' => 'percent',
                        'cardio_distance' => 'metres',
                    ],
                ],
                'included_sections' => array_keys(self::COLLECTIONS),
            ];

            $this->writeBytes($stream, substr($this->encode($metadata), 0, -1).',"sections":{');
            foreach (self::COLLECTIONS as $section => $collections) {
                $this->writeBytes($stream, ($section === 'platform' ? '' : ',').$this->encode($section).':{');
                $separate = false;
                if ($section === 'platform') {
                    $platform = [
                        'account' => AccountExportSchema::record('users', (array) $account),
                        'personal_profile' => $profile,
                        'fitness_profile' => $fitnessProfile,
                        'preferences' => $preferences,
                        'admin_capabilities' => $capabilities,
                    ];
                    $this->writeBytes($stream, substr($this->encode($platform), 1, -1));
                    $separate = true;
                }

                foreach ($collections as $key => $dataset) {
                    $this->writeBytes($stream, ($separate ? ',' : '').$this->encode($key).':[');
                    $this->writeRecords($db, $ownerId, $dataset, $stream);
                    $this->writeBytes($stream, ']');
                    $separate = true;
                }
                $this->writeBytes($stream, '}');
            }
            $this->writeBytes($stream, "}}\n");
        });
    }

    /** @return array<string, mixed>|null */
    private function singleton(Connection $db, int $ownerId, string $table): ?array
    {
        $row = $this->owned($db, $ownerId, $table)->first(AccountExportSchema::columns($table));

        return $row === null ? null : AccountExportSchema::record($table, (array) $row);
    }

    /** @param resource $stream */
    private function writeRecords(Connection $db, int $ownerId, string $dataset, $stream): void
    {
        $query = match ($dataset) {
            'shared_exercises' => $db->table('exercises')->whereNull('user_id')
                ->where(fn (Builder $refs) => $refs
                    ->whereIn('id', $this->owned($db, $ownerId, 'workout_program_exercises')->select('exercise_id'))
                    ->orWhereIn('id', $this->owned($db, $ownerId, 'workout_session_exercises')->select('exercise_id'))),
            'shared_foods' => $db->table('foods')->whereNull('user_id')
                ->where(fn (Builder $refs) => $refs
                    ->whereIn('id', $this->owned($db, $ownerId, 'food_diary_entries')->select('food_id'))
                    ->orWhereIn('id', $this->owned($db, $ownerId, 'meal_template_items')->select('food_id'))
                    ->orWhereIn('id', $this->owned($db, $ownerId, 'recipe_ingredients')->select('food_id'))
                    ->orWhereIn('id', $this->owned($db, $ownerId, 'food_servings')->select('food_id'))
                    ->orWhereIn('id', $this->sharedServings($db, $ownerId)->select('food_id'))),
            'shared_food_servings' => $this->sharedServings($db, $ownerId),
            default => $this->owned($db, $ownerId, $dataset),
        };
        $query->select(AccountExportSchema::columns($dataset));
        foreach (self::REFERENCES[$dataset] ?? [] as $foreignKey => $related) {
            $query->addSelect(['allowed_'.$foreignKey => $this->readableReference($db, $ownerId, $related)
                ->select('id')->whereColumn('id', $dataset.'.'.$foreignKey)]);
        }
        if (in_array($dataset, self::FOOD_SNAPSHOT_COLLECTIONS, true)) {
            foreach (self::FOOD_SNAPSHOT_REFERENCES as $field => $related) {
                $allowed = $this->readableReference($db, $ownerId, $related)->select('id');
                $query->addSelect(['blocked_'.$field => $db->table($related)->select('id')
                    ->whereColumn('id', $dataset.'.'.$field.'->id')->whereNotIn('id', $allowed)]);
            }
        }

        $rows = $dataset === 'fitness_phase_goal'
            ? $query->orderBy('fitness_phase_id')->orderBy('goal_id')->lazy(self::PAGE_SIZE)
            : $query->lazyById(self::PAGE_SIZE);
        $separate = false;
        foreach ($rows as $row) {
            $this->writeBytes($stream, ($separate ? ',' : '').$this->encode($this->redactedRecord($dataset, (array) $row)));
            $separate = true;
        }
    }

    private function owned(Connection $db, int $ownerId, string $table): Builder
    {
        $query = $db->table($table);
        if (isset(self::PARENTS[$table])) {
            [$foreignKey, $parent] = self::PARENTS[$table];

            return $query->whereIn($foreignKey, $this->owned($db, $ownerId, $parent)->select('id'));
        }

        return $query->where('user_id', $ownerId);
    }

    private function readableReference(Connection $db, int $ownerId, string $table): Builder
    {
        if (in_array($table, ['exercises', 'foods'], true)) {
            return $db->table($table)->where(fn (Builder $query) => $query->whereNull('user_id')->orWhere('user_id', $ownerId));
        }
        if ($table === 'food_servings') {
            return $db->table('food_servings')->where(fn (Builder $query) => $query
                ->where(fn (Builder $personal) => $personal->where('user_id', $ownerId)
                    ->whereIn('food_id', $this->readableReference($db, $ownerId, 'foods')->select('id')))
                ->orWhere(fn (Builder $shared) => $shared->whereNull('user_id')
                    ->whereIn('food_id', $db->table('foods')->whereNull('user_id')->select('id'))));
        }

        return $this->owned($db, $ownerId, $table);
    }

    private function sharedServings(Connection $db, int $ownerId): Builder
    {
        return $db->table('food_servings')->whereNull('user_id')
            ->whereIn('food_id', $db->table('foods')->whereNull('user_id')->select('id'))
            ->where(fn (Builder $references) => $references
                ->whereIn('id', $this->owned($db, $ownerId, 'food_diary_entries')->select('food_serving_id'))
                ->orWhereIn('id', $this->owned($db, $ownerId, 'meal_template_items')->select('food_serving_id'))
                ->orWhereIn('id', $this->owned($db, $ownerId, 'recipe_ingredients')->select('food_serving_id')));
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @return array<string, mixed>
     */
    private function redactedRecord(string $dataset, #[SensitiveParameter] array $row): array
    {
        $unavailable = [];
        foreach (self::REFERENCES[$dataset] ?? [] as $foreignKey => $related) {
            if ($row[$foreignKey] === null || $row['allowed_'.$foreignKey] !== null) {
                continue;
            }
            $row[$foreignKey] = null;
            $unavailable[] = $foreignKey;
            foreach (self::COPIED_FIELDS[$dataset][$foreignKey] ?? [] as $copiedField) {
                $row[$copiedField] = null;
            }
        }
        if (in_array($dataset, self::FOOD_SNAPSHOT_COLLECTIONS, true)) {
            foreach (self::FOOD_SNAPSHOT_REFERENCES as $field => $related) {
                if ($row['blocked_'.$field] !== null) {
                    $row[$field] = null;
                    $unavailable[] = $field.'.id';
                }
            }
            if (in_array($dataset, ['meal_template_items', 'recipe_ingredients'], true) && $row['food_snapshot'] === null) {
                $row['serving_snapshot'] = null;
            }
        }

        $record = AccountExportSchema::record($dataset, $row);
        if (isset(self::REFERENCES[$dataset])) {
            $record['unavailable_references'] = $unavailable;
        }

        return $record;
    }

    private function encode(#[SensitiveParameter] mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param resource $stream */
    private function writeBytes($stream, #[SensitiveParameter] string $bytes): void
    {
        if (@fwrite($stream, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The export could not be prepared.');
        }
    }
}
