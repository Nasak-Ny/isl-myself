<?php

namespace App\Actions;

use App\Models\Food;
use App\Models\FoodDiaryEntry;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 *
 * @phpstan-type SelectedSource array{food_id: int, food_version: string, serving_id: ?int, serving_version: ?string}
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
            $food = $this->activeFood($owner, $selection['food_id'], lock: true);
            if ($food === null || $food->snapshot() !== $selection['food_version']) {
                $this->staleSource();
            }

            $serving = null;
            if ($selection['serving_id'] !== null) {
                $serving = $this->activeServing($owner, $food, $selection['serving_id'], lock: true);
                if ($serving === null || $serving->snapshot() !== $selection['serving_version']) {
                    $this->staleSource();
                }
            }

            try {
                $calculation = FoodNutritionCalculator::calculate($food, $values['quantity'], $unit, $serving);
            } catch (InvalidArgumentException) {
                $this->invalidQuantity();
            }

            return $owner->foodDiaryEntries()->forceCreate([
                'diary_date' => $date, 'creation_token' => $token,
                'food_id' => $food->id, 'food_serving_id' => $serving?->id,
                'food_snapshot' => FoodNutritionCalculator::foodSnapshot($food), 'serving_snapshot' => $calculation['serving'],
                'quantity_unit' => $calculation['quantity_unit'], 'is_estimated' => $calculation['is_estimated'],
                ...$this->calculatedValues($calculation), 'meal_type' => $values['meal_type'], 'notes' => $values['notes'],
            ]);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft */
    public function update(User $user, string $date, int $id, string $snapshot, array $draft): void
    {
        DB::transaction(function () use ($user, $date, $id, $snapshot, $draft): void {
            $entry = $this->lockedEntry($user, $date, $id, $snapshot, 'update');
            $values = $this->validateDraft($draft);

            try {
                $calculation = FoodNutritionCalculator::calculateFromSnapshot(
                    $entry->food_snapshot, $values['quantity'], $entry->quantity_unit, $entry->serving_snapshot,
                );
            } catch (InvalidArgumentException) {
                $this->invalidQuantity();
            }

            $correction = $entry->quantity === $calculation['quantity'] ? [] : $this->calculatedValues($calculation);
            $entry->forceFill([...$correction, 'meal_type' => $values['meal_type'], 'notes' => $values['notes']])->save();
        }, attempts: 3);
    }

    public function remove(User $user, string $date, int $id, string $snapshot): void
    {
        DB::transaction(function () use ($user, $date, $id, $snapshot): void {
            $this->lockedEntry($user, $date, $id, $snapshot, 'delete')->delete();
        }, attempts: 3);
    }

    public function activeFood(User $user, int $id, bool $lock = false): ?Food
    {
        $query = Food::query()->readableBy($user)->whereNull('archived_at');
        $food = ($lock ? $query->lockForUpdate() : $query)->find($id);
        if ($food !== null) {
            Gate::forUser($user)->authorize('view', $food);
        }

        return $food;
    }

    public function activeServing(User $user, Food $food, int $id, bool $lock = false): ?FoodServing
    {
        $query = FoodServing::query()->readableOn($user, $food)->whereNull('archived_at');
        $serving = ($lock ? $query->lockForUpdate() : $query)->find($id);
        if ($serving === null || ! $serving->isCompatibleWith($food)) {
            return null;
        }

        Gate::forUser($user)->authorize('view', [$serving, $food]);

        return $serving;
    }

    public function validateDate(User $user, mixed $date): string
    {
        return Validator::make(['diaryDate' => $date], [
            'diaryDate' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.FoodDiaryEntry::EARLIEST_DATE,
                'before_or_equal:'.$user->preferences->localDate()->toDateString()],
        ], [
            'diaryDate.before_or_equal' => __('Choose today or an earlier date.'),
        ], ['diaryDate' => __('Diary date')])->validate()['diaryDate'];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{quantity: string, meal_type: string, notes: ?string}
     */
    private function validateDraft(array $draft): array
    {
        $draft = array_map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $draft);
        $values = Validator::make(['draft' => $draft], [
            'draft' => ['required', 'array:quantity,meal_type,notes'],
            'draft.quantity' => ['bail', 'required', 'string', FoodCatalog::DECIMAL, 'numeric', 'min:0.001', 'max:'.FoodCatalog::MAX_REFERENCE],
            'draft.meal_type' => ['required', 'string', Rule::in(array_keys(FoodDiaryEntry::MEALS))],
            'draft.notes' => ['nullable', 'string', 'max:2000'],
        ], [
            'draft.quantity.regex' => __('Enter a decimal number with up to three decimal places.'),
        ], [
            'draft' => __('Diary entry'), 'draft.quantity' => __('Quantity'), 'draft.meal_type' => __('Meal'), 'draft.notes' => __('Notes'),
        ])->validate()['draft'];

        return ['quantity' => $values['quantity'], 'meal_type' => $values['meal_type'], 'notes' => ($values['notes'] ?? '') === '' ? null : $values['notes']];
    }

    private function lockedEntry(User $user, string $date, int $id, string $snapshot, string $ability): FoodDiaryEntry
    {
        $entry = $user->foodDiaryEntries()->where('diary_date', $date)->lockForUpdate()->findOrFail($id);
        Gate::forUser($user)->authorize($ability, $entry);
        if ($entry->snapshot() !== $snapshot) {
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

    private function staleSource(): never
    {
        throw ValidationException::withMessages(['entry' => __('The food or serving changed. Review the current selection before saving.')]);
    }

    private function invalidQuantity(): never
    {
        throw ValidationException::withMessages(['draft.quantity' => __('Enter a positive quantity up to 10,000 within the supported equivalent range.')]);
    }
}
