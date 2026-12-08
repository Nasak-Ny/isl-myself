<?php

namespace App\Actions;

use App\Models\Food;
use App\Models\User;
use App\Support\FoodCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManageFood
{
    /** @param array<string, mixed> $draft */
    public function save(User $user, array $draft, ?int $id, ?string $snapshot): void
    {
        Gate::forUser($user)->authorize($id === null ? 'create' : 'viewAny', Food::class);
        $details = self::validateDraft($draft);

        if ($id === null) {
            $user->foods()->create($details);

            return;
        }

        DB::transaction(function () use ($user, $id, $snapshot, $details): void {
            $food = $this->ownedFood($user, $id, 'update');
            $this->ensureCurrent($food, $snapshot);
            $previousSource = $food->sourceSnapshot();
            $documented = $food->source_type !== 'estimate';
            $food->fill($details);

            if ($food->source_snapshot === null && $documented && $food->nutritionReference() !== $previousSource['nutrition']) {
                $food->forceFill(['source_snapshot' => $previousSource]);
            }

            $food->save();
        }, attempts: 3);
    }

    public function duplicate(User $user, int $id): Food
    {
        Gate::forUser($user)->authorize('create', Food::class);

        return DB::transaction(function () use ($user, $id): Food {
            $source = Food::query()->readableBy($user)->lockForUpdate()->findOrFail($id);
            Gate::forUser($user)->authorize('view', $source);

            $copy = $user->foods()->make($source->only($source->getFillable()));
            $copy->forceFill(['source_snapshot' => $source->sourceSnapshot()])->save();

            return $copy;
        }, attempts: 3);
    }

    public function archive(User $user, int $id, string $snapshot): void
    {
        DB::transaction(function () use ($user, $id, $snapshot): void {
            $food = $this->ownedFood($user, $id, 'archive');
            $this->ensureCurrent($food, $snapshot);
            $food->forceFill(['archived_at' => now()])->save();
        }, attempts: 3);
    }

    public function restore(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id): void {
            $food = $this->ownedFood($user, $id, 'restore');
            if ($food->archived_at !== null) {
                $food->forceFill(['archived_at' => null])->save();
            }
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public static function validateDraft(array $draft): array
    {
        $draft = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $draft);
        $serving = ($draft['reference_unit'] ?? null) === 'serving';
        $documented = in_array($draft['source_type'] ?? null, ['database', 'label', 'other'], true);
        $validated = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:name,name_km,brand,category,description,reference_amount,reference_unit,reference_label,calories_kcal,protein_g,carbohydrates_g,fat_g,source_type,source_reference,is_estimated'],
            'draft.name' => ['required', 'string', 'max:120'],
            'draft.name_km' => ['nullable', 'string', 'max:120'],
            'draft.brand' => ['nullable', 'string', 'max:120'],
            'draft.category' => ['required', 'string', Rule::in(array_keys(FoodCatalog::CATEGORIES))],
            'draft.description' => ['nullable', 'string', 'max:2000'],
            'draft.reference_amount' => ['bail', 'required', FoodCatalog::DECIMAL, 'numeric', 'min:0.001', 'max:'.FoodCatalog::MAX_REFERENCE],
            'draft.reference_unit' => ['required', 'string', Rule::in(array_keys(FoodCatalog::UNITS))],
            'draft.reference_label' => [
                'bail', Rule::requiredIf($serving), 'nullable', 'string', 'max:120',
                ...($serving ? ['regex:/\p{L}/u'] : []),
            ],
            'draft.calories_kcal' => ['bail', 'nullable', FoodCatalog::DECIMAL, 'numeric', 'min:0', 'max:'.FoodCatalog::MAX_ENERGY],
            'draft.protein_g' => ['bail', 'nullable', FoodCatalog::DECIMAL, 'numeric', 'min:0', 'max:'.FoodCatalog::MAX_MACRONUTRIENT],
            'draft.carbohydrates_g' => ['bail', 'nullable', FoodCatalog::DECIMAL, 'numeric', 'min:0', 'max:'.FoodCatalog::MAX_MACRONUTRIENT],
            'draft.fat_g' => ['bail', 'nullable', FoodCatalog::DECIMAL, 'numeric', 'min:0', 'max:'.FoodCatalog::MAX_MACRONUTRIENT],
            'draft.source_type' => ['required', 'string', Rule::in(array_keys(FoodCatalog::SOURCES))],
            'draft.source_reference' => [Rule::requiredIf($documented), 'nullable', 'string', 'max:500'],
            'draft.is_estimated' => ['required', 'boolean:strict'],
        ], [
            'draft.reference_label.regex' => __('Describe what the serving contains.'),
            'regex' => __('Enter a decimal number with up to three decimal places.'),
        ], [
            'draft' => __('Food'), 'draft.name' => __('Food name'), 'draft.name_km' => __('Khmer name'),
            'draft.brand' => __('Brand'), 'draft.category' => __('Category'), 'draft.description' => __('Description'),
            'draft.reference_amount' => __('Reference amount'), 'draft.reference_unit' => __('Reference unit'),
            'draft.reference_label' => __('Reference label'), 'draft.calories_kcal' => __('Calories'),
            'draft.protein_g' => __('Protein'), 'draft.carbohydrates_g' => __('Carbohydrates'), 'draft.fat_g' => __('Fat'),
            'draft.source_type' => __('Source type'), 'draft.source_reference' => __('Source reference'),
            'draft.is_estimated' => __('Estimated values'),
        ])->validate()['draft'];

        foreach (['name_km', 'brand', 'description', 'reference_label', 'source_reference', ...array_keys(FoodCatalog::NUTRIENTS)] as $optional) {
            $validated[$optional] = filled($validated[$optional] ?? null) ? $validated[$optional] : null;
        }
        if (array_filter(array_intersect_key($validated, FoodCatalog::NUTRIENTS), fn (mixed $value): bool => $value !== null) === []) {
            throw ValidationException::withMessages(['draft.nutrition' => __('Enter at least one known nutritional value.')]);
        }

        $validated['is_estimated'] = $validated['source_type'] === 'estimate' || $validated['is_estimated'];

        return $validated;
    }

    private function ownedFood(User $user, int $id, string $ability): Food
    {
        $food = $user->foods()->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, $food);

        return $food;
    }

    private function ensureCurrent(Food $food, ?string $snapshot): void
    {
        if ($food->snapshot() !== $snapshot) {
            throw ValidationException::withMessages(['food' => __('This food changed elsewhere. Close the dialog and reopen the food.')]);
        }
    }
}
