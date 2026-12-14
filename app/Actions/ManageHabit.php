<?php

namespace App\Actions;

use App\Models\Habit;
use App\Models\HabitScheduleWindow;
use App\Models\User;
use App\Support\HabitCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** @phpstan-import-type Schedule from HabitScheduleWindow */
final class ManageHabit
{
    /** @param array<string, mixed> $draft */
    public function save(User $user, array $draft, ?int $id, ?int $revision, ?string $token): void
    {
        [$details, $schedule] = $this->validateDraft($draft);

        DB::transaction(function () use ($user, $details, $schedule, $id, $revision, $token): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $gate = Gate::forUser($owner);
            $now = HabitCalendar::now();
            if ($id === null) {
                $gate->authorize('create', Habit::class);
                abort_if($token === null, 404);
                if ($owner->habits()->where('creation_token', $token)->exists()) {
                    return;
                }

                $habit = $owner->habits()->forceCreate([
                    ...$details, 'timezone' => $owner->preferences->timezone, 'creation_token' => $token,
                ]);
                $habit->scheduleWindows()->forceCreate([...$schedule, 'starts_at' => $now]);

                return;
            }

            $habit = $owner->habits()->lockForUpdate()->findOrFail($id);
            $gate->authorize('view', $habit);
            $this->checkRevision($habit, $revision, 'habit');
            $gate->authorize('update', $habit);

            $changedSchedule = $this->changeSchedule($habit, $schedule, $now);
            if ($habit->forceFill($details)->isDirty() || $changedSchedule) {
                $habit->revision++;
                $habit->save();
            }
        }, attempts: 3);
    }

    public function changeStatus(User $user, int $id, int $revision, string $status): void
    {
        DB::transaction(function () use ($user, $id, $revision, $status): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $habit = $owner->habits()->lockForUpdate()->findOrFail($id);
            Gate::forUser($owner)->authorize('manageStatus', $habit);
            $this->checkRevision($habit, $revision, 'statusAction');
            if (! in_array($status, $habit->transitions(), true)) {
                throw ValidationException::withMessages(['statusAction' => __('This habit status change is unavailable.')]);
            }

            $now = HabitCalendar::now();
            if ($habit->status === 'archived') {
                $last = $habit->scheduleWindows()->where('starts_at', '<=', $now)->latest('starts_at')->latest('id')->firstOrFail();
                $habit->scheduleWindows()->forceCreate([...$last->settings(), 'starts_at' => $now]);
            } else {
                $current = $habit->scheduleWindows()->effectiveAt($now)->sole();
                $boundary = $current->ends_at;
                $current->forceFill(['ends_at' => $now])->save();
                $pending = $habit->scheduleWindows()->where('starts_at', '>', $now);
                if ($status === 'archived') {
                    $pending->delete();
                } else {
                    $paused = $status === 'paused';
                    $pending->update(['paused' => $paused]);
                    $habit->scheduleWindows()->forceCreate([
                        ...$current->settings(), 'paused' => $paused, 'starts_at' => $now, 'ends_at' => $boundary,
                    ]);
                }
            }

            $habit->forceFill([
                'status' => $status, 'archived_at' => $status === 'archived' ? $now : null, 'revision' => $habit->revision + 1,
            ])->save();
        }, attempts: 3);
    }

    /** @param Schedule $schedule */
    private function changeSchedule(Habit $habit, array $schedule, CarbonImmutable $now): bool
    {
        $current = $habit->scheduleWindows()->effectiveAt($now)->sole();
        $pending = $habit->scheduleWindows()->where('starts_at', '>', $now)->first();
        if ($schedule === ($pending ?? $current)->settings()) {
            return false;
        }

        $pending?->delete();
        if ($schedule === $current->settings()) {
            $current->forceFill(['ends_at' => null])->save();

            return true;
        }

        $boundary = HabitCalendar::nextMonday($now->setTimezone($habit->timezone))->setTimezone($now->timezone);
        $current->forceFill(['ends_at' => $boundary])->save();
        $habit->scheduleWindows()->forceCreate([...$schedule, 'paused' => $current->paused, 'starts_at' => $boundary]);

        return true;
    }

    private function checkRevision(Habit $habit, ?int $expectedRevision, string $field): void
    {
        if ($habit->revision !== $expectedRevision) {
            throw ValidationException::withMessages([$field => __('This habit changed elsewhere. Reopen it to review the latest version.')]);
        }
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{array{name: string, description: ?string, category: ?string}, Schedule}
     */
    private function validateDraft(array $draft): array
    {
        foreach (['name', 'description', 'category'] as $field) {
            if (is_string($draft[$field] ?? null)) {
                $draft[$field] = mb_trim($draft[$field]);
            }
        }
        $input = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:name,description,category,mode,weekdays,weekly_target'],
            'draft.name' => ['required', 'string', 'max:'.Habit::NAME_LIMIT],
            'draft.description' => ['nullable', 'string', 'max:'.Habit::DESCRIPTION_LIMIT],
            'draft.category' => ['nullable', 'string', 'max:'.Habit::CATEGORY_LIMIT],
            'draft.mode' => ['required', 'string', Rule::in(array_keys(HabitScheduleWindow::MODES))],
            'draft.weekdays' => ['exclude_unless:draft.mode,weekdays', 'required', 'array:1,2,3,4,5,6,7'],
            'draft.weekdays.*' => ['exclude_unless:draft.mode,weekdays', 'boolean:strict'],
            'draft.weekly_target' => ['exclude_unless:draft.mode,weekly_target', 'required', 'regex:/^[1-7]$/D'],
        ], [
            'draft.weekly_target.regex' => __('Choose a target from 1 to 7 days.'),
        ], [
            'draft' => __('Habit'), 'draft.name' => __('Habit name'), 'draft.description' => __('Description'),
            'draft.category' => __('Category'), 'draft.mode' => __('Schedule'),
            'draft.weekdays' => __('Weekdays'), 'draft.weekdays.*' => __('Weekdays'), 'draft.weekly_target' => __('Weekly target'),
        ])->validate()['draft'];

        $weekdays = $input['mode'] === 'weekdays' ? array_keys(array_filter($input['weekdays'])) : null;
        if ($weekdays === []) {
            throw ValidationException::withMessages(['draft.weekdays' => __('Select at least one weekday.')]);
        }
        if ($weekdays !== null) {
            sort($weekdays);
        }

        return [
            [
                'name' => $input['name'],
                'description' => filled($input['description'] ?? null) ? $input['description'] : null,
                'category' => filled($input['category'] ?? null) ? $input['category'] : null,
            ],
            ['mode' => $input['mode'], 'weekdays' => $weekdays, 'weekly_target' => $input['mode'] === 'weekly_target' ? (int) $input['weekly_target'] : null],
        ];
    }
}
