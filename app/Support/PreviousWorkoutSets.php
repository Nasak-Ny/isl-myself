<?php

namespace App\Support;

use App\Models\WorkoutSession;
use App\Models\WorkoutSessionExercise;
use App\Models\WorkoutSet;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PreviousWorkoutSets
{
    /** @return array<int, array<string, WorkoutSet>> */
    public static function forSession(WorkoutSession $session): array
    {
        $occurrences = $session->exercises->pluck('exercise_id')->filter()->countBy();
        $eligible = $session->exercises->filter(fn (WorkoutSessionExercise $entry): bool => $entry->exercise_id !== null && $occurrences->get($entry->exercise_id) === 1);
        if ($eligible->isEmpty()) {
            return [];
        }

        $ranked = DB::table('workout_session_exercises as entry')
            ->join('workout_sessions as prior', 'prior.id', '=', 'entry.workout_session_id')
            ->where('prior.user_id', $session->user_id)
            ->where('prior.status', 'completed')
            ->where('prior.id', '!=', $session->id)
            ->where(function (Builder $matches) use ($eligible): void {
                foreach ($eligible as $entry) {
                    $matches->orWhere(fn (Builder $match) => $match->where('entry.exercise_id', $entry->exercise_id)
                        ->where('entry.equipment_type', $entry->equipment_type)
                        ->where('entry.tracking_mode', $entry->tracking_mode)
                        ->where('entry.load_convention', $entry->load_convention));
                }
            })
            ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('workout_session_exercises as duplicate')
                ->whereColumn('duplicate.workout_session_id', 'entry.workout_session_id')
                ->whereColumn('duplicate.exercise_id', 'entry.exercise_id')
                ->whereColumn('duplicate.id', '!=', 'entry.id'))
            ->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('workout_sets as actual')
                ->whereColumn('actual.workout_session_exercise_id', 'entry.id')->where('actual.status', 'completed'))
            ->select('entry.id')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY entry.exercise_id, entry.equipment_type, entry.tracking_mode, entry.load_convention ORDER BY prior.completed_at DESC, prior.id DESC) AS ranking');

        $latestIds = DB::query()->fromSub($ranked, 'ranked')->where('ranking', 1)->select('id');
        $latest = WorkoutSessionExercise::query()->whereIn('id', $latestIds)
            ->with(['sets' => fn ($sets) => $sets->where('status', 'completed')])
            ->get()->keyBy('exercise_id');

        $previous = [];
        foreach ($eligible as $entry) {
            $match = $latest->get($entry->exercise_id);
            if ($match !== null) {
                $previous[$entry->id] = $match->sets->keyBy(fn (WorkoutSet $set): string => $set->position.':'.$set->set_type)->all();
            }
        }

        return $previous;
    }
}
