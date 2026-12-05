<?php

namespace App\Actions;

use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FoodCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManageNutritionTarget
{
    /** @param  array<string, mixed>  $draft */
    public function append(User $user, string $token, ?int $reviewedId, array $draft, bool $stopTracking = false): NutritionTarget
    {
        Gate::forUser($user)->authorize('create', NutritionTarget::class);

        return DB::transaction(function () use ($user, $token, $reviewedId, $draft, $stopTracking): NutritionTarget {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = $owner->nutritionTargets()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }
            if (NutritionTarget::latestRevisionIdFor($owner) !== $reviewedId) {
                throw ValidationException::withMessages(['target' => __('Targets changed elsewhere. Review the latest targets before saving.')]);
            }

            $today = $owner->preferences->localDate()->toDateString();
            $values = $this->validateDraft($draft, $today, $stopTracking);

            return $owner->nutritionTargets()->forceCreate([...$values, 'creation_token' => $token]);
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, string|null>
     */
    private function validateDraft(array $draft, string $today, bool $stopTracking): array
    {
        $nutrients = array_keys(FoodCatalog::NUTRIENTS);
        $fields = ['effective_from', 'notes', 'backdated_confirmed'];
        $draft = array_map(function (mixed $value): mixed {
            if (is_string($value)) {
                $value = trim($value);
            }

            return $value === '' ? null : $value;
        }, $draft);

        $rules = [
            'draft' => ['required', 'array:'.implode(',', $stopTracking ? $fields : [...$fields, ...$nutrients])],
            'draft.effective_from' => NutritionTarget::dateRules($today),
            'draft.notes' => ['nullable', 'string', 'max:2000'],
            'draft.backdated_confirmed' => ['sometimes', 'boolean:strict'],
        ];
        $attributes = ['draft' => __('Nutrition Targets'), 'draft.effective_from' => __('Effective date'), 'draft.notes' => __('Notes')];
        if (! $stopTracking) {
            foreach (FoodCatalog::NUTRIENTS as $key => $label) {
                $rules['draft.'.$key] = ['bail', 'nullable', 'string', FoodCatalog::DECIMAL, 'numeric',
                    'min:'.NutritionTarget::MIN_AMOUNT, 'max:'.NutritionTarget::MAX_AMOUNT];
                $attributes['draft.'.$key] = __($label);
            }
        }

        $values = Validator::make(['draft' => $draft], $rules, [
            'draft.effective_from.before_or_equal' => __('Choose today or an earlier date.'),
            'regex' => __('Enter a decimal number with up to three decimal places.'),
        ], $attributes)->validate()['draft'];

        if ($values['effective_from'] < $today && ($values['backdated_confirmed'] ?? false) !== true) {
            throw ValidationException::withMessages(['draft.backdated_confirmed' => __('Confirm that this date may change earlier diary comparisons.')]);
        }

        $amounts = array_replace(array_fill_keys($nutrients, null), array_intersect_key($values, FoodCatalog::NUTRIENTS));
        if (! $stopTracking && array_filter($amounts, fn (?string $value): bool => $value !== null) === []) {
            throw ValidationException::withMessages(['target' => __('Enter at least one target or use Stop tracking targets.')]);
        }

        return [...$amounts, 'effective_from' => $values['effective_from'], 'notes' => $values['notes'] ?? null];
    }
}
