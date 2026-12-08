<?php

namespace App\Actions;

use App\Models\Exercise;
use App\Models\User;
use App\Support\ExerciseClassification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageExercise
{
    /** @param array<string, mixed> $draft */
    public function save(User $user, array $draft, ?int $id, ?string $snapshot): void
    {
        Gate::forUser($user)->authorize($id === null ? 'create' : 'viewAny', Exercise::class);
        [$details, $roles] = self::validateDraft($draft);

        DB::transaction(function () use ($user, $id, $snapshot, $details, $roles): void {
            if ($id === null) {
                $exercise = $user->exercises()->create($details);
            } else {
                $exercise = $this->ownedExercise($user, $id, 'update');
                $this->ensureCurrent($exercise, $snapshot);
                $exercise->update($details);
            }

            $exercise->syncMuscles($roles);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{array<string, ?string>, array<string, string>}
     */
    public static function validateDraft(array $draft, bool $shared = false): array
    {
        $localized = $shared ? ['name_km' => 120, 'instructions_km' => 4000, 'common_mistakes_km' => 4000] : [];
        $localizedRules = [];
        foreach ($localized as $field => $limit) {
            $localizedRules['draft.'.$field] = ['nullable', 'string', 'max:'.$limit];
        }

        $validated = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:'.implode(',', ['name', 'equipment_type', 'tracking_mode', 'load_convention', 'instructions', 'common_mistakes', 'primary', 'secondary', ...array_keys($localized)])],
            'draft.name' => ['required', 'string', 'max:120'],
            'draft.equipment_type' => ['bail', 'required', 'string', Rule::in(array_keys(ExerciseClassification::EQUIPMENT))],
            'draft.tracking_mode' => ['bail', 'required', 'string', Rule::in(array_keys(ExerciseClassification::TRACKING))],
            'draft.load_convention' => ['nullable', 'string', Rule::in(array_keys(ExerciseClassification::LOADS))],
            'draft.instructions' => ['nullable', 'string', 'max:4000'],
            'draft.common_mistakes' => ['nullable', 'string', 'max:4000'],
            'draft.primary' => ['required', 'array', 'list', 'max:16'],
            'draft.secondary' => ['present', 'array', 'list', 'max:16'],
            'draft.primary.*' => ['bail', 'required', 'string', 'distinct:strict', Rule::in(array_keys(ExerciseClassification::MUSCLES))],
            'draft.secondary.*' => ['bail', 'required', 'string', 'distinct:strict', Rule::in(array_keys(ExerciseClassification::MUSCLES))],
            ...$localizedRules,
        ], [
            'draft.primary.required' => __('Choose at least one primary muscle.'),
        ], [
            'draft' => __('Exercise'), 'draft.name' => __('Exercise name'), 'draft.equipment_type' => __('Equipment'),
            'draft.tracking_mode' => __('Tracking mode'), 'draft.load_convention' => __('Load convention'),
            'draft.instructions' => __('Instructions'), 'draft.common_mistakes' => __('Common mistakes'),
            'draft.primary' => __('Primary muscles'), 'draft.primary.*' => __('Primary muscle'),
            'draft.secondary' => __('Secondary muscles'), 'draft.secondary.*' => __('Secondary muscle'),
            'draft.name_km' => __('Khmer name'),
            'draft.instructions_km' => __('Khmer instructions'), 'draft.common_mistakes_km' => __('Khmer common mistakes'),
        ])->validate()['draft'];

        $load = filled($validated['load_convention'] ?? null) ? $validated['load_convention'] : null;
        if (! ExerciseClassification::acceptsLoad($validated['tracking_mode'], $load)) {
            throw ValidationException::withMessages(['draft.load_convention' => __('Choose a load convention compatible with the tracking mode.')]);
        }

        if (array_intersect($validated['primary'], $validated['secondary']) !== []) {
            throw ValidationException::withMessages(['draft.secondary' => __('A muscle can have only one role in an exercise.')]);
        }

        $details = [
            'name' => trim($validated['name']),
            'equipment_type' => $validated['equipment_type'],
            'tracking_mode' => $validated['tracking_mode'],
            'load_convention' => $load,
            'instructions' => filled($validated['instructions'] ?? null) ? trim($validated['instructions']) : null,
            'common_mistakes' => filled($validated['common_mistakes'] ?? null) ? trim($validated['common_mistakes']) : null,
        ];
        $roles = array_fill_keys($validated['primary'], 'primary') + array_fill_keys($validated['secondary'], 'secondary');
        foreach (array_keys($localized) as $field) {
            $details[$field] = filled($validated[$field] ?? null) ? trim($validated[$field]) : null;
        }

        return [$details, $roles];
    }

    public function archive(User $user, int $id, string $snapshot): void
    {
        DB::transaction(function () use ($user, $id, $snapshot): void {
            $exercise = $this->ownedExercise($user, $id, 'archive');
            $this->ensureCurrent($exercise, $snapshot);
            $exercise->forceFill(['archived_at' => now()])->save();
        }, attempts: 3);
    }

    public function restore(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $exercise = $this->ownedExercise($user, $id, 'restore');
            if ($exercise->archived_at !== null) {
                $exercise->forceFill(['archived_at' => null])->save();
            }
        }, attempts: 3);
    }

    private function ownedExercise(User $user, int $id, string $ability): Exercise
    {
        $exercise = $user->exercises()->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, $exercise);

        return $exercise;
    }

    private function ensureCurrent(Exercise $exercise, ?string $snapshot): void
    {
        if ($exercise->snapshot() !== $snapshot) {
            throw ValidationException::withMessages(['exercise' => __('This exercise changed elsewhere. Close the dialog and reopen the exercise.')]);
        }
    }
}
