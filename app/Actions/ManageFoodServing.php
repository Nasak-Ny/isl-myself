<?php

namespace App\Actions;

use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FoodCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageFoodServing
{
    /**
     * @param  array<string, mixed>  $draft
     * @param  array{reference_amount: string, reference_unit: string, reference_label: ?string}  $referenceBasis
     */
    public function save(User $user, int $foodId, array $draft, array $referenceBasis, ?int $id, ?string $snapshot): FoodServing
    {
        return DB::transaction(function () use ($user, $foodId, $draft, $referenceBasis, $id, $snapshot): FoodServing {
            $food = $this->lockedFood($user, $foodId);
            if ($id === null) {
                Gate::forUser($user)->authorize('create', [FoodServing::class, $food]);
                $serving = $food->servings()->make()->forceFill(['user_id' => $user->id]);
            } else {
                $serving = $this->lockedServing($user, $food, $id, 'update');
                $this->ensureCurrent($serving, $snapshot);
            }
            if ($food->referenceBasis() !== $referenceBasis) {
                throw ValidationException::withMessages(['serving' => __('The food reference changed. Reopen the serving form before saving.')]);
            }

            $details = self::validateDraft($draft, $food->reference_unit);
            if ($id !== null && ! $serving->isCompatibleWith($food) && ! ($details['reviewed'] ?? false)) {
                throw ValidationException::withMessages(['draft.reviewed' => __('Confirm the equivalent amount for the current food reference.')]);
            }
            unset($details['reviewed']);

            $key = FoodServing::nameKey($details['name']);
            $this->ensureUnique($food, $user, $key, $id);
            $serving->fill($details)->forceFill(['name_key' => $key, ...$referenceBasis])->save();

            return $serving;
        }, attempts: 3);
    }

    public function archive(User $user, int $foodId, int $id, string $snapshot): void
    {
        DB::transaction(function () use ($user, $foodId, $id, $snapshot): void {
            $food = $this->lockedFood($user, $foodId);
            $serving = $this->lockedServing($user, $food, $id, 'archive');
            $this->ensureCurrent($serving, $snapshot);
            $serving->forceFill(['archived_at' => now()])->save();
        }, attempts: 3);
    }

    public function restore(User $user, int $foodId, int $id): void
    {
        DB::transaction(function () use ($user, $foodId, $id): void {
            $food = $this->lockedFood($user, $foodId);
            $serving = $this->lockedServing($user, $food, $id, 'restore');
            if ($serving->archived_at !== null) {
                $this->ensureUnique($food, $user, $serving->name_key, $id, 'serving');
                $serving->forceFill(['archived_at' => null])->save();
            }
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft
     * @return array<string, mixed>
     */
    public static function validateDraft(array $draft, string $unit): array
    {
        $draft = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $draft);
        $quantityRules = [FoodCatalog::DECIMAL, 'numeric', 'min:0.001', 'max:'.FoodCatalog::MAX_REFERENCE];
        $details = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:name,name_km,equivalent_amount,measure_amount,measure_unit,source_reference,is_estimated,reviewed'],
            'draft.name' => ['required', 'string', 'max:120'],
            'draft.name_km' => ['nullable', 'string', 'max:120'],
            'draft.equivalent_amount' => ['bail', 'required', ...$quantityRules],
            'draft.measure_amount' => ['bail', 'required_with:draft.measure_unit', 'nullable', ...$quantityRules],
            'draft.measure_unit' => ['bail', 'required_with:draft.measure_amount', 'nullable', 'string', Rule::in(FoodServing::measureUnits($unit))],
            'draft.source_reference' => ['nullable', 'string', 'max:500'],
            'draft.is_estimated' => ['required', 'boolean:strict'],
            'draft.reviewed' => ['sometimes', 'boolean:strict'],
        ], [
            'regex' => __('Enter a decimal number with up to three decimal places.'),
        ], [
            'draft' => __('Serving'), 'draft.name' => __('Serving name'), 'draft.name_km' => __('Khmer name'),
            'draft.equivalent_amount' => __('Equivalent amount'), 'draft.measure_amount' => __('Measured amount'),
            'draft.measure_unit' => __('Measurement unit'), 'draft.source_reference' => __('Source reference'),
            'draft.is_estimated' => __('Estimated values'), 'draft.reviewed' => __('Reference review'),
        ])->validate()['draft'];

        foreach (['name_km', 'measure_amount', 'measure_unit', 'source_reference'] as $field) {
            $details[$field] = filled($details[$field] ?? null) ? $details[$field] : null;
        }

        return $details;
    }

    private function lockedFood(User $user, int $id): Food
    {
        $food = Food::query()->readableBy($user)->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize('view', $food);

        return $food;
    }

    private function lockedServing(User $user, Food $food, int $id, string $ability): FoodServing
    {
        $serving = $food->servings()->where('user_id', $user->id)->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, [$serving, $food]);

        return $serving;
    }

    private function ensureCurrent(FoodServing $serving, ?string $snapshot): void
    {
        if ($serving->snapshot() !== $snapshot) {
            throw ValidationException::withMessages(['serving' => __('This serving changed elsewhere. Close the dialog and reopen the serving.')]);
        }
    }

    private function ensureUnique(Food $food, User $user, string $key, ?int $id, string $field = 'draft.name'): void
    {
        $matches = $food->servings()->where('user_id', $user->id)->where('name_key', $key)->whereNull('archived_at');
        if ($id !== null) {
            $matches->whereKeyNot($id);
        }
        if ($matches->exists()) {
            throw ValidationException::withMessages([$field => __('You already have an active serving with this name for this food.')]);
        }
    }
}
