<?php

namespace App\Actions;

use App\Models\Recipe;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\SavedFoodPortionValues;
use App\Support\SiblingOrder;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** @phpstan-import-type SelectedSource from FoodCatalog */
class ManageRecipe
{
    /** @param array<string, mixed> $draft */
    public function create(User $user, array $draft, string $token): Recipe
    {
        return DB::transaction(function () use ($user, $draft, $token): Recipe {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($owner)->authorize('create', Recipe::class);

            return $owner->recipes()->where('creation_token', $token)->first()
                ?? $owner->recipes()->forceCreate([...$this->details($draft), 'creation_token' => $token]);
        }, attempts: 3);
    }

    /** @param array<string, mixed> $draft */
    public function updateDetails(User $user, int $id, int $revision, array $draft): int
    {
        return $this->change($user, $id, $revision, function (Recipe $recipe) use ($draft): bool {
            $recipe->fill($this->details($draft));

            return $recipe->isDirty() && $recipe->save();
        });
    }

    public function duplicate(User $user, int $id, int $revision, string $token): Recipe
    {
        return DB::transaction(function () use ($user, $id, $revision, $token): Recipe {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($owner)->authorize('create', Recipe::class);
            $existing = $owner->recipes()->where('creation_token', $token)->first();
            if ($existing !== null) {
                return $existing;
            }

            $source = $this->lockedRecipe($owner, $id, $revision, 'view');
            $copy = $owner->recipes()->forceCreate([
                'name' => mb_substr(__('Copy of recipe :name', ['name' => $source->name]), 0, 120),
                'serving_yield' => $source->serving_yield, 'is_yield_estimated' => $source->is_yield_estimated,
                'creation_token' => $token,
            ]);
            foreach ($source->ingredients as $ingredient) {
                $copy->ingredients()->save($ingredient->replicate());
            }

            return $copy;
        }, attempts: 3);
    }

    public function setArchived(User $user, int $id, int $revision, bool $archive): int
    {
        return $this->change($user, $id, $revision, function (Recipe $recipe) use ($archive): bool {
            if (($recipe->archived_at !== null) === $archive) {
                return false;
            }

            return $recipe->forceFill(['archived_at' => $archive ? now() : null])->save();
        }, 'view');
    }

    /** @param SelectedSource|null $selection */
    public function saveIngredient(
        User $user, int $id, int $revision, ?int $ingredientId, ?array $selection, mixed $quantity, mixed $unit,
    ): int {
        return $this->change($user, $id, $revision, function (Recipe $recipe, User $owner) use ($ingredientId, $selection, $quantity, $unit): bool {
            $ingredient = $ingredientId === null ? null : $recipe->ingredients()->findOrFail($ingredientId);
            $values = SavedFoodPortionValues::prepare($owner, $ingredient, $selection, $quantity, $unit);
            if ($values === null) {
                return false;
            }

            if ($ingredient !== null) {
                $ingredient->forceFill($values);

                return $ingredient->isDirty() && $ingredient->save();
            }

            $position = $recipe->ingredients()->count() + 1;
            if ($position > Recipe::MAX_INGREDIENTS) {
                throw ValidationException::withMessages(['entry' => __('A recipe can contain up to :count ingredients.', ['count' => Recipe::MAX_INGREDIENTS])]);
            }

            $recipe->ingredients()->forceCreate([...$values, 'position' => $position]);

            return true;
        });
    }

    public function removeIngredient(User $user, int $id, int $revision, int $ingredientId): int
    {
        return $this->change($user, $id, $revision, function (Recipe $recipe) use ($ingredientId): bool {
            $ingredient = $recipe->ingredients()->findOrFail($ingredientId);
            SiblingOrder::remove($recipe->ingredients(), $ingredient, $ingredient->position);

            return true;
        });
    }

    public function moveIngredient(User $user, int $id, int $revision, int $ingredientId, int|string $destination): int
    {
        return $this->change($user, $id, $revision, fn (Recipe $recipe): bool => SiblingOrder::move(
            $recipe->ingredients(), $recipe->ingredients()->findOrFail($ingredientId), $destination, 'recipe',
        ));
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{name: string, serving_yield: string, is_yield_estimated: bool}
     */
    private function details(array $draft): array
    {
        $draft = array_map(static fn (mixed $value): mixed => is_string($value) ? trim($value) : $value, $draft);
        $values = Validator::make(['draft' => $draft], [
            'draft.name' => ['required', 'string', 'max:120'],
            'draft.serving_yield' => FoodCatalog::quantityRules(),
            'draft.is_yield_estimated' => ['sometimes', 'boolean'],
        ], ['draft.serving_yield.regex' => __('Enter a decimal number with up to three decimal places.')], [
            'draft.name' => __('Recipe name'), 'draft.serving_yield' => __('Serving yield'), 'draft.is_yield_estimated' => __('Estimated yield'),
        ])->validate()['draft'];

        return [
            'name' => $values['name'], 'serving_yield' => $values['serving_yield'],
            'is_yield_estimated' => (bool) ($values['is_yield_estimated'] ?? false),
        ];
    }

    /** @param Closure(Recipe, User): bool $write */
    private function change(User $user, int $id, int $revision, Closure $write, string $ability = 'update'): int
    {
        return DB::transaction(function () use ($user, $id, $revision, $write, $ability): int {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $recipe = $this->lockedRecipe($owner, $id, $revision, $ability);
            if ($write($recipe, $owner)) {
                $recipe->increment('revision');
            }

            return $recipe->revision;
        }, attempts: 3);
    }

    private function lockedRecipe(User $owner, int $id, int $revision, string $ability): Recipe
    {
        $recipe = $owner->recipes()->lockForUpdate()->findOrFail($id);
        Gate::forUser($owner)->authorize($ability, $recipe);
        if ($recipe->revision !== $revision) {
            throw ValidationException::withMessages(['recipe' => __('This recipe changed elsewhere. Reload it before saving.')]);
        }

        return $recipe;
    }
}
