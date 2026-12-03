<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @phpstan-import-type Configuration from ExerciseProgression
 *
 * @phpstan-type Filters array{search: string, equipment: string, exercise: string, configuration: string}
 */
final class ExercisePersonalRecords
{
    public const FILTERS = ['search' => '', 'equipment' => '', 'exercise' => '', 'configuration' => ''];

    private const EARLIEST_ACHIEVEMENT = 'DATE(workout_sessions.workout_date) ASC, workout_sessions.completed_at ASC, workout_sessions.id ASC, '
        .'COALESCE(actuals.completed_at, workout_sessions.completed_at) ASC, entries.id ASC, actuals.id ASC';

    /**
     * @param  Filters  $filters
     * @param  Configuration|null  $configuration
     * @return LengthAwarePaginator<int, WorkoutSet>
     */
    public static function overview(User $owner, array $filters, ?array $configuration): LengthAwarePaginator
    {
        $names = app()->isLocale('km')
            ? "CASE WHEN catalog.user_id IS NULL THEN COALESCE(NULLIF(catalog.name_km, ''), catalog.name) ELSE catalog.name END"
            : 'catalog.name';
        $dateOrder = self::EARLIEST_ACHIEVEMENT;
        $records = self::candidates($owner, $filters, $configuration)->select([
            'actuals.id as set_id', 'catalog.id as exercise_id', 'entries.equipment_type', 'entries.tracking_mode', 'entries.load_convention',
        ])->selectRaw("$names AS sort_name")->selectRaw("
            ROW_NUMBER() OVER (
                PARTITION BY entries.exercise_id, entries.equipment_type, entries.tracking_mode, entries.load_convention
                ORDER BY CASE
                    WHEN entries.tracking_mode = 'duration' THEN actuals.duration_seconds
                    WHEN entries.tracking_mode = 'reps' THEN actuals.reps
                    WHEN entries.load_convention = 'assisted_weight' THEN -actuals.load_kg
                    ELSE actuals.load_kg
                END DESC, $dateOrder
            ) AS record_rank
        ");

        return self::withSource($records)->where('winner.record_rank', 1)
            ->orderBy('winner.sort_name')->orderBy('winner.exercise_id')->orderBy('winner.equipment_type')
            ->orderBy('winner.tracking_mode')->orderBy('winner.load_convention')->orderBy('winner.set_id')
            ->paginate(15);
    }

    /**
     * @param  Filters  $filters
     * @param  Configuration  $configuration
     */
    public static function exactLoad(User $owner, array $filters, array $configuration, string $load): ?WorkoutSet
    {
        if ($filters['exercise'] === '' || $configuration['tracking_mode'] !== 'weight_reps') {
            return null;
        }

        $record = self::candidates($owner, $filters, $configuration)
            ->where('actuals.load_kg', $load)
            ->select('actuals.id as set_id')
            ->orderByDesc('actuals.reps')->orderByRaw(self::EARLIEST_ACHIEVEMENT)->limit(1);

        return self::withSource($record)->first();
    }

    /**
     * @param  Filters  $filters
     * @param  Configuration|null  $configuration
     * @return Builder<WorkoutSession>
     */
    private static function candidates(User $owner, array $filters, ?array $configuration): Builder
    {
        $catalog = Exercise::query()->referenceableBy($owner)->select('id', 'user_id', 'name', 'name_km');
        $query = ExerciseProgression::workingSets($owner)->joinSub($catalog, 'catalog', 'catalog.id', '=', 'entries.exercise_id')
            ->whereIn('entries.equipment_type', array_keys(ExerciseClassification::EQUIPMENT))
            ->where(fn (Builder $valid) => $valid
                ->where(fn (Builder $weighted) => $weighted->where('entries.tracking_mode', 'weight_reps')
                    ->whereIn('entries.load_convention', ExerciseClassification::allowedLoads('weight_reps'))
                    ->whereBetween('actuals.load_kg', WorkoutPrescription::LOAD_BOUNDS)
                    ->whereBetween('actuals.reps', [1, WorkoutSetValues::MAX_REPS]))
                ->orWhere(fn (Builder $reps) => $reps->where('entries.tracking_mode', 'reps')
                    ->where(fn (Builder $load) => $load->whereNull('entries.load_convention')->orWhere('entries.load_convention', 'bodyweight'))
                    ->whereBetween('actuals.reps', [1, WorkoutSetValues::MAX_REPS]))
                ->orWhere(fn (Builder $timed) => $timed->where('entries.tracking_mode', 'duration')
                    ->whereNull('entries.load_convention')
                    ->whereBetween('actuals.duration_seconds', [1, WorkoutSetValues::MAX_DURATION_SECONDS])));

        if ($filters['search'] !== '') {
            $pattern = WorkoutHistory::searchPattern($filters['search']);
            $query->where(fn (Builder $names) => $names->whereRaw("catalog.name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("catalog.name_km LIKE ? ESCAPE '!'", [$pattern]));
        }
        if ($filters['equipment'] !== '') {
            $query->where('entries.equipment_type', $filters['equipment']);
        }
        if ($filters['exercise'] !== '') {
            $query->where('entries.exercise_id', $filters['exercise']);
        }
        if ($configuration !== null) {
            ExerciseProgression::applyConfiguration($query, $configuration, 'entries.');
        }

        return $query;
    }

    /**
     * @param  Builder<WorkoutSession>  $winners
     * @return Builder<WorkoutSet>
     */
    private static function withSource(Builder $winners): Builder
    {
        return WorkoutSet::query()->joinSub($winners, 'winner', 'winner.set_id', '=', 'workout_sets.id')
            ->select('workout_sets.id', 'workout_sets.workout_session_exercise_id', 'workout_sets.position',
                'workout_sets.load_kg', 'workout_sets.reps', 'workout_sets.duration_seconds')
            ->with([
                'workoutSessionExercise:id,workout_session_id,exercise_id,exercise_name,exercise_name_km,equipment_type,tracking_mode,load_convention',
                'workoutSessionExercise.exercise:id,user_id,name,name_km',
                'workoutSessionExercise.workoutSession:id,name,workout_date',
            ]);
    }
}
