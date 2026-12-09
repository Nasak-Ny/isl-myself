<?php

namespace App\Actions;

use App\Models\FoodDiaryEntry;
use App\Models\MealTemplate;
use App\Models\MealTemplateItem;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use App\Support\SiblingOrder;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * @phpstan-import-type SelectedSource from FoodCatalog
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 */
class ManageMealTemplate
{
    public function create(User $user, mixed $name, string $token): MealTemplate
    {
        return DB::transaction(function () use ($user, $name, $token): MealTemplate {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($owner)->authorize('create', MealTemplate::class);

            return $owner->mealTemplates()->where('creation_token', $token)->first()
                ?? $owner->mealTemplates()->forceCreate(['name' => $this->validatedName($name), 'creation_token' => $token]);
        }, attempts: 3);
    }

    /** @param array<int, string> $selection Entry IDs and their displayed snapshots. */
    public function captureMeal(User $user, string $date, string $meal, mixed $name, string $token, array $selection): MealTemplate
    {
        return DB::transaction(function () use ($user, $date, $meal, $name, $token, $selection): MealTemplate {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($owner)->authorize('create', MealTemplate::class);
            Gate::forUser($owner)->authorize('viewAny', FoodDiaryEntry::class);
            $existing = $owner->mealTemplates()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $name = $this->validatedName($name);
            app(ManageFoodDiaryEntry::class)->validateDate($owner, $date, allowExistingDate: true);
            abort_unless(isset(FoodDiaryEntry::MEALS[$meal]), 404);
            if ($selection === [] || count($selection) > MealTemplate::MAX_ITEMS) {
                throw ValidationException::withMessages([
                    'templateEntries' => __('Select between 1 and :count diary entries.', ['count' => MealTemplate::MAX_ITEMS]),
                ]);
            }

            $entries = $owner->foodDiaryEntries()->where('diary_date', $date)->where('meal_type', $meal)
                ->whereKey(array_keys($selection))->orderBy('id')->lockForUpdate()->get();
            if ($entries->count() !== count($selection) || $entries->contains(
                fn (FoodDiaryEntry $entry): bool => $entry->snapshot() !== $selection[$entry->id],
            )) {
                throw ValidationException::withMessages(['templateEntries' => __('The meal changed. Reopen the form and select the entries again.')]);
            }

            $template = $owner->mealTemplates()->forceCreate(['name' => $name, 'creation_token' => $token]);
            foreach ($entries as $index => $entry) {
                $template->items()->forceCreate([
                    'position' => $index + 1,
                    ...$entry->only([
                        'food_id', 'food_serving_id', 'food_snapshot', 'serving_snapshot', 'quantity',
                        'quantity_unit', 'equivalent_amount', ...array_keys(FoodCatalog::NUTRIENTS), 'is_estimated',
                    ]),
                ]);
            }

            return $template;
        }, attempts: 3);
    }

    public function duplicate(User $user, int $id, int $revision, string $token): MealTemplate
    {
        return DB::transaction(function () use ($user, $id, $revision, $token): MealTemplate {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($owner)->authorize('create', MealTemplate::class);
            $source = $this->lockedTemplate($owner, $id, $revision, 'view');
            $existing = $owner->mealTemplates()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $copy = $owner->mealTemplates()->forceCreate([
                'name' => mb_substr(__('Copy of :template', ['template' => $source->name]), 0, 120),
                'creation_token' => $token,
            ]);
            foreach ($source->items as $item) {
                $copy->items()->save($item->replicate());
            }

            return $copy;
        }, attempts: 3);
    }

    public function rename(User $user, int $id, int $revision, mixed $name): int
    {
        return $this->change($user, $id, $revision, function (MealTemplate $template) use ($name): bool {
            $template->name = $this->validatedName($name);

            return $template->isDirty('name') && $template->save();
        });
    }

    public function setArchived(User $user, int $id, int $revision, bool $archive): int
    {
        return $this->change($user, $id, $revision, function (MealTemplate $template) use ($archive): bool {
            if (($template->archived_at !== null) === $archive) {
                return false;
            }

            return $template->forceFill(['archived_at' => $archive ? now() : null])->save();
        }, 'view');
    }

    /** @param SelectedSource|null $selection */
    public function saveItem(
        User $user, int $id, int $revision, ?int $itemId, ?array $selection, mixed $quantity, mixed $unit,
    ): int {
        return $this->change($user, $id, $revision, function (MealTemplate $template, User $owner) use ($itemId, $selection, $quantity, $unit): bool {
            $item = $itemId === null ? null : $template->items()->findOrFail($itemId);
            abort_if($item === null && $selection === null, 404);
            $validated = Validator::make(['draft' => ['quantity' => is_string($quantity) ? trim($quantity) : $quantity], 'quantityUnit' => $unit], [
                'draft.quantity' => FoodCatalog::quantityRules(),
                'quantityUnit' => ['required', 'string', Rule::in(['portion', ...array_keys(FoodCatalog::UNITS)])],
            ], ['draft.quantity.regex' => __('Enter a decimal number with up to three decimal places.')], [
                'draft.quantity' => __('Quantity'), 'quantityUnit' => __('Quantity unit'),
            ])->validate();

            if ($selection === null && $item->quantity_unit === $validated['quantityUnit']
                && BigDecimal::of($validated['draft']['quantity'])->isEqualTo($item->quantity)) {
                return false;
            }

            try {
                [$calculation, $sources] = $this->calculateItem(
                    $owner, $item, $selection, $validated['draft']['quantity'], $validated['quantityUnit'],
                );
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    'draft.quantity' => __('Enter a positive quantity up to 10,000 within the supported equivalent range.'),
                ]);
            }

            $values = [
                ...$sources, 'quantity' => $calculation['quantity'], 'quantity_unit' => $calculation['quantity_unit'],
                'equivalent_amount' => $calculation['equivalent_amount'], ...$calculation['nutrients'],
                'is_estimated' => $calculation['is_estimated'],
            ];
            if ($item !== null) {
                $item->forceFill($values);

                return $item->isDirty() && $item->save();
            }

            $position = $template->items()->count() + 1;
            if ($position > MealTemplate::MAX_ITEMS) {
                throw ValidationException::withMessages(['entry' => __('A template can contain up to :count food items.', ['count' => MealTemplate::MAX_ITEMS])]);
            }
            $template->items()->forceCreate([...$values, 'position' => $position]);

            return true;
        });
    }

    public function removeItem(User $user, int $id, int $revision, int $itemId): int
    {
        return $this->change($user, $id, $revision, function (MealTemplate $template) use ($itemId): bool {
            $item = $template->items()->findOrFail($itemId);
            SiblingOrder::remove($template->items(), $item, $item->position);

            return true;
        });
    }

    public function moveItem(User $user, int $id, int $revision, int $itemId, int|string $destination): int
    {
        return $this->change($user, $id, $revision, fn (MealTemplate $template): bool => SiblingOrder::move(
            $template->items(), $template->items()->findOrFail($itemId), $destination, 'template',
        ));
    }

    private function validatedName(mixed $name): string
    {
        return Validator::make(['draft' => ['name' => is_string($name) ? trim($name) : $name]], [
            'draft.name' => ['required', 'string', 'max:120'],
        ], [], ['draft.name' => __('Template name')])->validate()['draft']['name'];
    }

    /**
     * @param  SelectedSource|null  $selection
     * @return array{Calculation, array<string, mixed>}
     */
    private function calculateItem(User $user, ?MealTemplateItem $item, ?array $selection, string $quantity, string $unit): array
    {
        if ($selection === null) {
            abort_if($item === null, 404);
            if ($unit !== $item->quantity_unit) {
                throw new InvalidArgumentException('Choose a current serving before changing its unit.');
            }

            return [FoodNutritionCalculator::calculateFromSnapshot($item->food_snapshot, $quantity, $unit, $item->serving_snapshot), []];
        }

        [$food, $serving] = FoodCatalog::lockReviewedSelection($user, $selection);
        $calculation = FoodNutritionCalculator::calculate($food, $quantity, $unit, $serving);

        return [$calculation, [
            'food_id' => $food->id, 'food_serving_id' => $serving?->id,
            'food_snapshot' => FoodNutritionCalculator::foodSnapshot($food), 'serving_snapshot' => $calculation['serving'],
        ]];
    }

    /** @param Closure(MealTemplate, User): bool $write */
    private function change(User $user, int $id, int $revision, Closure $write, string $ability = 'update'): int
    {
        return DB::transaction(function () use ($user, $id, $revision, $write, $ability): int {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $template = $this->lockedTemplate($owner, $id, $revision, $ability);
            if ($write($template, $owner)) {
                $template->increment('revision');
            }

            return $template->revision;
        }, attempts: 3);
    }

    private function lockedTemplate(User $owner, int $id, int $revision, string $ability): MealTemplate
    {
        $template = $owner->mealTemplates()->lockForUpdate()->findOrFail($id);
        Gate::forUser($owner)->authorize($ability, $template);
        if ($template->revision !== $revision) {
            throw ValidationException::withMessages(['template' => __('This template changed elsewhere. Reload it before saving.')]);
        }

        return $template;
    }
}
