<?php

namespace App\Actions;

use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use App\Support\RecipeNutrition;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 * @phpstan-import-type SelectedSource from FoodCatalog
 * @phpstan-import-type RecipeSnapshot from RecipeNutrition
 */
class ManageFoodDiaryEntry
{
    /**
     * @param  SelectedSource  $selection
     * @param  array<string, mixed>  $draft
     */
    public function create(User $user, string $date, string $token, array $selection, string $unit, array $draft): FoodDiaryEntry
    {
        Gate::forUser($user)->authorize('create', FoodDiaryEntry::class);

        return DB::transaction(function () use ($user, $date, $token, $selection, $unit, $draft): FoodDiaryEntry {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = $owner->foodDiaryEntries()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $this->validateDate($owner, $date);
            $values = $this->validateDraft($draft);
            [$food, $serving] = FoodCatalog::lockReviewedSelection($owner, $selection);

            try {
                $calculation = FoodNutritionCalculator::calculate($food, $values['quantity'], $unit, $serving);
            } catch (InvalidArgumentException) {
                $this->invalidQuantity();
            }

            return $this->record($owner, $date, $values['meal_type'], $token, $food, $serving, $calculation, $values['notes']);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft */
    public function createRecipe(User $user, string $date, string $token, int $recipeId, int $revision, array $draft): FoodDiaryEntry
    {
        Gate::forUser($user)->authorize('create', FoodDiaryEntry::class);

        return DB::transaction(function () use ($user, $date, $token, $recipeId, $revision, $draft): FoodDiaryEntry {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $existing = $owner->foodDiaryEntries()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $this->validateDate($owner, $date);
            $values = $this->validateDraft($draft);
            $recipe = $owner->recipes()->lockForUpdate()->findOrFail($recipeId);
            Gate::forUser($owner)->authorize('view', $recipe);
            if ($recipe->archived_at !== null || $recipe->revision !== $revision) {
                throw ValidationException::withMessages(['entry' => __('This recipe changed. Reopen the preview before logging.')]);
            }

            $ingredients = $recipe->ingredients()->lockForUpdate()->get();
            if ($ingredients->isEmpty()) {
                throw ValidationException::withMessages(['entry' => __('This recipe has no ingredients yet.')]);
            }

            foreach ($ingredients as $ingredient) {
                $food = $ingredient->food_id === null ? null : FoodCatalog::activeFood($owner, $ingredient->food_id, lock: true);
                $serving = $food === null || $ingredient->food_serving_id === null
                    ? null : FoodCatalog::activeServing($owner, $food, $ingredient->food_serving_id, lock: true);
                $ingredient->setRelation('food', $food)->setRelation('serving', $serving);
                if ($ingredient->sourceState() !== 'current') {
                    throw ValidationException::withMessages(['entry' => __('Review or repair the recipe’s ingredient sources before logging.')]);
                }
            }

            $snapshot = RecipeNutrition::snapshot($recipe->setRelation('ingredients', $ingredients));

            return $owner->foodDiaryEntries()->forceCreate([
                'diary_date' => $date, 'meal_type' => $values['meal_type'], 'notes' => $values['notes'],
                'creation_token' => $token, 'entry_type' => FoodDiaryEntry::RECIPE, 'recipe_id' => $recipe->id,
                'recipe_snapshot' => $snapshot, 'quantity_unit' => 'serving',
                ...$this->recipeValues($snapshot, $values['quantity']),
            ]);
        }, attempts: 3);
    }

    /** @param array<int, mixed> $quantities Quantities keyed by template item ID. */
    public function logTemplate(User $user, string $date, string $meal, int $id, int $revision, string $token, array $quantities): void
    {
        Gate::forUser($user)->authorize('create', FoodDiaryEntry::class);

        DB::transaction(function () use ($user, $date, $meal, $id, $revision, $token, $quantities): void {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $batches = DB::table('meal_template_log_batches');
            if ((clone $batches)->where('user_id', $owner->id)->where('token', $token)->exists()) {
                return;
            }

            $this->validateDate($owner, $date);
            abort_unless(isset(FoodDiaryEntry::MEALS[$meal]), 404);
            $template = $owner->mealTemplates()->lockForUpdate()->findOrFail($id);
            Gate::forUser($owner)->authorize('view', $template);
            if ($template->archived_at !== null || $template->revision !== $revision) {
                throw ValidationException::withMessages(['template' => __('This template changed. Reopen the preview before logging.')]);
            }

            $items = $template->items()->lockForUpdate()->get();
            if ($items->isEmpty() || count($quantities) !== $items->count()) {
                throw ValidationException::withMessages(['template' => __('Choose a template with food items and a quantity for each item.')]);
            }

            $batches->insert(['user_id' => $owner->id, 'token' => $token]);
            foreach ($items as $item) {
                $field = 'templateQuantities.'.$item->id;
                $quantity = Validator::make(['templateQuantities' => $quantities], [
                    $field => FoodCatalog::quantityRules(),
                ], [$field.'.regex' => __('Enter a decimal number with up to three decimal places.')], [
                    $field => __('Quantity'),
                ])->validate()['templateQuantities'][$item->id];

                $food = $item->food_id === null ? null : FoodCatalog::activeFood($owner, $item->food_id, lock: true);
                $serving = $food === null || $item->food_serving_id === null
                    ? null : FoodCatalog::activeServing($owner, $food, $item->food_serving_id, lock: true);
                $item->setRelation('food', $food)->setRelation('serving', $serving);
                if ($food === null || $item->sourceState() !== 'current') {
                    throw ValidationException::withMessages(['template' => __('Review or repair the template’s food and serving sources before logging.')]);
                }

                try {
                    $calculation = FoodNutritionCalculator::calculate($food, $quantity, $item->quantity_unit, $serving);
                } catch (InvalidArgumentException) {
                    $this->invalidQuantity($field);
                }
                $this->record($owner, $date, $meal, (string) Str::uuid(), $food, $serving, $calculation);
            }
        }, attempts: 3);
    }

    /** @param Calculation $calculation */
    private function record(
        User $owner, string $date, string $meal, string $token, Food $food,
        ?FoodServing $serving, array $calculation, ?string $notes = null,
    ): FoodDiaryEntry {
        return $owner->foodDiaryEntries()->forceCreate([
            'diary_date' => $date, 'creation_token' => $token,
            'food_id' => $food->id, 'food_serving_id' => $serving?->id,
            'food_snapshot' => FoodNutritionCalculator::foodSnapshot($food), 'serving_snapshot' => $calculation['serving'],
            'quantity_unit' => $calculation['quantity_unit'], 'is_estimated' => $calculation['is_estimated'],
            ...$this->calculatedValues($calculation), 'meal_type' => $meal, 'notes' => $notes,
        ]);
    }

    /** @param array<string, mixed> $draft */
    public function update(User $user, string $date, int $id, string $snapshot, array $draft, bool $correctDate = false): void
    {
        DB::transaction(function () use ($user, $date, $id, $snapshot, $draft, $correctDate): void {
            $entry = $this->lockedEntry($user, $date, $id, $snapshot, 'update');
            $values = $this->validateDraft($draft, $correctDate ? $user : null);

            $entry->forceFill([
                'diary_date' => $values['diary_date'] ?? $date,
                'meal_type' => $values['meal_type'],
                'notes' => $values['notes'],
            ]);
            if ($entry->quantity !== (string) BigDecimal::of($values['quantity'])->toScale(3)) {
                if ($entry->recipe_snapshot !== null) {
                    $entry->forceFill($this->recipeValues($entry->recipe_snapshot, $values['quantity']));
                } else {
                    abort_if($entry->food_snapshot === null, 404);
                    try {
                        $calculation = FoodNutritionCalculator::calculateFromSnapshot(
                            $entry->food_snapshot, $values['quantity'], $entry->quantity_unit, $entry->serving_snapshot,
                        );
                    } catch (InvalidArgumentException) {
                        $this->invalidQuantity();
                    }
                    $entry->forceFill($this->calculatedValues($calculation));
                }
            }

            if ($entry->isDirty()) {
                $entry->revision++;
                $entry->save();
            }
        }, attempts: 3);
    }

    public function remove(User $user, string $date, int $id, string $snapshot): void
    {
        DB::transaction(function () use ($user, $date, $id, $snapshot): void {
            $this->lockedEntry($user, $date, $id, $snapshot, 'delete')->delete();
        }, attempts: 3);
    }

    public function validateDate(User $user, mixed $date, bool $allowExistingDate = false): string
    {
        return Validator::make(['diaryDate' => $date], [
            'diaryDate' => $this->dateRules($allowExistingDate ? null : $user),
        ], [
            'diaryDate.before_or_equal' => __('Choose today or an earlier date.'),
        ], ['diaryDate' => __('Diary date')])->validate()['diaryDate'];
    }

    /** @return list<string> */
    private function dateRules(?User $user): array
    {
        return ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.FoodDiaryEntry::EARLIEST_DATE,
            ...($user === null ? [] : ['before_or_equal:'.$user->preferences->localDate()->toDateString()])];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{quantity: string, meal_type: string, notes: ?string, diary_date?: string}
     */
    private function validateDraft(array $draft, ?User $dateOwner = null): array
    {
        $draft = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $draft);
        $values = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:quantity,meal_type,notes'.($dateOwner === null ? '' : ',diary_date')],
            'draft.quantity' => FoodCatalog::quantityRules(),
            'draft.meal_type' => ['required', 'string', Rule::in(array_keys(FoodDiaryEntry::MEALS))],
            'draft.notes' => ['nullable', 'string', 'max:2000'],
            ...($dateOwner === null ? [] : ['draft.diary_date' => $this->dateRules($dateOwner)]),
        ], [
            'draft.quantity.regex' => __('Enter a decimal number with up to three decimal places.'),
            'draft.diary_date.before_or_equal' => __('Choose today or an earlier date.'),
        ], [
            'draft' => __('Diary entry'), 'draft.quantity' => __('Quantity'), 'draft.meal_type' => __('Meal'), 'draft.notes' => __('Notes'),
            'draft.diary_date' => __('Diary date'),
        ])->validate()['draft'];

        return [
            'quantity' => $values['quantity'], 'meal_type' => $values['meal_type'],
            'notes' => ($values['notes'] ?? '') === '' ? null : $values['notes'],
            ...($dateOwner === null ? [] : ['diary_date' => $values['diary_date']]),
        ];
    }

    private function lockedEntry(User $user, string $date, int $id, string $snapshot, string $ability): FoodDiaryEntry
    {
        $entry = $user->foodDiaryEntries()->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, $entry);
        if ($entry->diary_date->toDateString() !== $date || $entry->snapshot() !== $snapshot) {
            throw ValidationException::withMessages(['entry' => __('This entry changed elsewhere. Close the dialog and reopen the entry.')]);
        }

        return $entry;
    }

    /**
     * @param  Calculation  $calculation
     * @return array<string, string|null>
     */
    private function calculatedValues(array $calculation): array
    {
        return [
            'quantity' => $calculation['quantity'], 'equivalent_amount' => $calculation['equivalent_amount'],
            ...$calculation['nutrients'],
        ];
    }

    /**
     * @param  RecipeSnapshot  $snapshot
     * @return array<string, mixed>
     */
    private function recipeValues(array $snapshot, string $quantity): array
    {
        try {
            $calculation = RecipeNutrition::forServings($snapshot, $quantity);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['draft.quantity' => __('Enter a serving quantity within the supported nutrition range.')]);
        }

        return [
            'quantity' => $calculation['quantity'], 'is_estimated' => $calculation['is_estimated'],
            ...array_map(static fn (array $nutrient): ?string => $nutrient['amount'], $calculation['nutrients']),
            'incomplete_nutrients' => array_map(static fn (array $nutrient): bool => $nutrient['incomplete'], $calculation['nutrients']),
        ];
    }

    private function invalidQuantity(string $field = 'draft.quantity'): never
    {
        throw ValidationException::withMessages([$field => __('Enter a positive quantity up to 10,000 within the supported equivalent range.')]);
    }
}
