<?php

namespace App\Actions;

use App\Models\CardioActivity;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\CardioMetrics;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageCardioActivity
{
    /** @param array<string, mixed> $draft */
    public function save(User $user, array $draft, string $system, ?string $token, ?int $id = null, ?int $revision = null): CardioActivity
    {
        return DB::transaction(function () use ($user, $draft, $system, $token, $id, $revision): CardioActivity {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($id === null) {
                Gate::forUser($owner)->authorize('create', CardioActivity::class);
                abort_if($token === null, 404);
                $existing = $owner->cardioActivities()->where('creation_token', $token)->lockForUpdate()->first();
                if ($existing !== null) {
                    return $existing;
                }

                $activity = $owner->cardioActivities()->make()->forceFill(['creation_token' => $token]);
            } else {
                $activity = $this->lockedActivity($owner, $id, $revision, 'update');
            }

            $preferences = $owner->preferences()->lockForUpdate()->first() ?? new UserPreference;
            $activity->forceFill($this->values($draft, $system, $preferences, $activity));
            if ($activity->isDirty()) {
                if ($activity->exists) {
                    $activity->revision++;
                }
                $activity->save();
            }

            return $activity;
        }, attempts: 3);
    }

    public function remove(User $user, int $id, int $revision): void
    {
        DB::transaction(function () use ($user, $id, $revision): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $this->lockedActivity($owner, $id, $revision, 'delete')->delete();
        }, attempts: 3);
    }

    private function lockedActivity(User $owner, int $id, ?int $revision, string $ability): CardioActivity
    {
        $activity = $owner->cardioActivities()->lockForUpdate()->findOrFail($id);
        Gate::forUser($owner)->authorize($ability, $activity);
        if ($activity->revision !== $revision) {
            throw ValidationException::withMessages(['activity' => __('This activity changed elsewhere. Reopen it before saving.')]);
        }

        return $activity;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{activity_type: string, activity_date: string, duration_seconds: int, distance_metres: ?int, activity_count: ?int, intensity: ?int, notes: ?string}
     */
    private function values(array $input, string $system, UserPreference $preferences, CardioActivity $activity): array
    {
        $draft = array_map(static fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : $value, $input);
        $type = is_string($draft['activity_type'] ?? null) ? $draft['activity_type'] : '';
        $originalDate = $activity->exists ? $activity->activity_date->toDateString() : null;
        $submittedDate = $draft['activity_date'] ?? null;
        $maxDate = $originalDate !== null && $submittedDate === $originalDate
            ? $originalDate : $preferences->localDate()->toDateString();
        $values = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:activity_type,activity_date,minutes,seconds,distance,activity_count,intensity,notes'],
            'draft.activity_type' => ['required', 'string', Rule::in(array_keys(CardioActivity::TYPES))],
            'draft.activity_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.CardioActivity::EARLIEST_DATE, 'before_or_equal:'.$maxDate],
            'draft.minutes' => ['required', 'integer', 'between:0,1440'],
            'draft.seconds' => ['required', 'integer', 'between:0,59'],
            'draft.distance' => CardioActivity::allowsDistance($type)
                ? ['bail', 'nullable', 'regex:/^\d+(?:\.\d{1,3})?$/D', 'numeric', 'gt:0', 'max:1000'] : ['prohibited'],
            'draft.activity_count' => CardioActivity::countLabel($type) !== null
                ? ['nullable', 'integer', 'between:1,1000000'] : ['prohibited'],
            'draft.intensity' => ['nullable', 'integer', 'between:1,10'],
            'draft.notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'draft.activity_date.before_or_equal' => __('Choose today or an earlier date.'),
            'draft.distance.regex' => __('Enter a decimal number with up to three decimal places.'),
        ], [
            'draft' => __('Cardio activity'), 'draft.activity_type' => __('Activity type'), 'draft.activity_date' => __('Activity date'),
            'draft.minutes' => __('Minutes'), 'draft.seconds' => __('Seconds'), 'draft.distance' => __('Distance'),
            'draft.activity_count' => __(CardioActivity::countLabel($type) ?? 'Count'), 'draft.intensity' => __('Perceived intensity'),
            'draft.notes' => __('Notes'),
        ])->validate()['draft'];

        $duration = (int) $values['minutes'] * 60 + (int) $values['seconds'];
        if ($duration < 1 || $duration > 86400) {
            throw ValidationException::withMessages(['draft.minutes' => __('Enter a duration from 1 second to 24 hours.')]);
        }

        $distance = $values['distance'] ?? null;
        if ($distance !== null && $system !== $preferences->measurement_system) {
            throw ValidationException::withMessages(['activity' => __('Measurement preferences changed. Reopen the form before saving.')]);
        }

        return [
            'activity_type' => $type, 'activity_date' => $values['activity_date'], 'duration_seconds' => $duration,
            'distance_metres' => $distance === null ? null : CardioMetrics::storeDistance((string) $distance, $system, $activity->distance_metres),
            'activity_count' => isset($values['activity_count']) ? (int) $values['activity_count'] : null,
            'intensity' => isset($values['intensity']) ? (int) $values['intensity'] : null,
            'notes' => isset($values['notes']) ? trim($values['notes']) : null,
        ];
    }
}
