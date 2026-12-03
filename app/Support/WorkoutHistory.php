<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class WorkoutHistory
{
    public const DATES = ['from' => '', 'to' => ''];

    public const FILTERS = ['search' => '', ...self::DATES, 'status' => 'completed', 'program' => '', 'exercise' => ''];

    public const OPTION_LIMIT = 20;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, list<string>>
     */
    public static function dateRules(array $input): array
    {
        return [
            'filterInput.from' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'filterInput.to' => ['bail', 'nullable', 'date_format:Y-m-d', ...(filled($input['from'] ?? null) ? ['after_or_equal:filterInput.from'] : [])],
        ];
    }

    /** @return array<string, string> */
    public static function dateAttributes(): array
    {
        return ['filterInput.from' => __('Start date'), 'filterInput.to' => __('End date')];
    }

    /** @return Builder<WorkoutSession> */
    public static function past(User $owner): Builder
    {
        return WorkoutSession::query()->where('user_id', $owner->id)->whereIn('status', ['completed', 'cancelled']);
    }

    public static function searchPattern(string $name): string
    {
        return '%'.strtr($name, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, WorkoutSession>
     */
    public static function workouts(User $owner, array $filters): LengthAwarePaginator
    {
        $query = self::past($owner);
        self::applyDates($query, $filters);

        if ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }
        if ($filters['search'] !== '') {
            $pattern = self::searchPattern($filters['search']);
            $query->where(fn (Builder $names) => $names
                ->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("program_name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("day_name LIKE ? ESCAPE '!'", [$pattern]));
        }
        match ($filters['program']) {
            '' => null,
            'ad_hoc' => $query->whereNull('workout_program_id')->whereNull('program_name')->whereNull('day_name'),
            'deleted' => $query->whereNull('workout_program_id')
                ->where(fn (Builder $snapshot) => $snapshot->whereNotNull('program_name')->orWhereNotNull('day_name')),
            default => $query->where('workout_program_id', $filters['program']),
        };
        if ($filters['exercise'] !== '') {
            $query->whereHas('exercises', fn (Builder $entries) => $entries->where('exercise_id', $filters['exercise']));
        }

        return $query->withCount([
            'sets as completed_sets_count' => fn (Builder $sets) => $sets->where('status', 'completed'),
            'exercises as completed_exercises_count' => fn (Builder $exercises) => $exercises
                ->whereHas('sets', fn (Builder $sets) => $sets->where('status', 'completed')),
        ])->orderByDesc('workout_date')->orderByRaw('COALESCE(completed_at, cancelled_at) DESC')->orderByDesc('id')->paginate(15);
    }

    /**
     * @param  array<string, string>  $filters
     * @return LengthAwarePaginator<int, WorkoutSessionExercise>
     */
    public static function performances(User $owner, Exercise $exercise, array $filters): LengthAwarePaginator
    {
        $query = WorkoutSessionExercise::query()->select('workout_session_exercises.*')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'workout_session_exercises.workout_session_id')
            ->where('workout_sessions.user_id', $owner->id)->where('workout_sessions.status', 'completed')
            ->where('exercise_id', $exercise->id)
            ->whereHas('sets', fn (Builder $sets) => $sets->where('status', 'completed'));
        self::applyDates($query, $filters);

        return $query->with([
            'workoutSession:id,name,workout_date',
            'sets' => fn ($sets) => $sets->where('status', 'completed'),
        ])->orderByDesc('workout_sessions.workout_date')
            ->orderByDesc('workout_sessions.completed_at')->orderByDesc('workout_sessions.id')
            ->orderBy('workout_session_exercises.position')->paginate(15);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, string>  $filters
     */
    private static function applyDates(Builder $query, array $filters): void
    {
        if ($filters['from'] !== '') {
            $query->whereDate('workout_sessions.workout_date', '>=', $filters['from']);
        }
        if ($filters['to'] !== '') {
            $query->whereDate('workout_sessions.workout_date', '<=', $filters['to']);
        }
    }
}
