<?php

namespace App\Livewire;

use App\Actions\ManageRecipe;
use App\Models\Recipe;
use App\Models\RecipeIngredient;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\RecipeNutrition;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * @phpstan-import-type NutrientTotal from \App\Support\FoodDiaryTotals
 *
 * @property-read Recipe $recipe
 */
abstract class RecipePage extends FoodPortionPage
{
    protected const string EDITOR_MODAL = 'recipe-editor';

    protected const string EDITOR_STEP = 'recipe-editor-step';

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $recipeId;

    #[Locked]
    public int $revision;

    #[Locked]
    public string $duplicateToken;

    public function mount(int $recipeId): void
    {
        Gate::authorize('viewAny', Recipe::class);
        $this->ownerId = Auth::user()->id;
        $this->recipeId = $recipeId;
        $this->revision = $this->recipe->revision;
        $this->duplicateToken = (string) Str::uuid();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function recipe(): Recipe
    {
        $owner = $this->owner();
        $recipe = $owner->recipes()->with([
            'ingredients.food' => fn ($foods) => $foods->readableBy($owner),
            'ingredients.serving' => fn ($servings) => $servings->where(
                fn ($scope) => $scope->whereNull('user_id')->orWhere('user_id', $owner->id),
            ),
        ])->findOrFail($this->recipeId);
        Gate::authorize('view', $recipe);

        return $recipe;
    }

    /**
     * @return array{
     *     batch: array<string, NutrientTotal>, serving: array<string, NutrientTotal>,
     *     batchEstimated: bool, servingEstimated: bool
     * }
     */
    #[Computed]
    public function totals(): array
    {
        return RecipeNutrition::totals($this->recipe);
    }

    public function editDetails(): void
    {
        $this->requireClosedEditor();
        $this->authorizeItemEdit();
        $recipe = $this->recipe;
        $this->draft = [
            'name' => $recipe->name, 'serving_yield' => FoodCatalog::format($recipe->serving_yield),
            'is_yield_estimated' => $recipe->is_yield_estimated,
        ];
        $this->editorBaseline = ['mode' => 'details', 'property' => 'draft', 'values' => $this->draft];
        $this->showEditor();
    }

    public function save(ManageRecipe $action): void
    {
        $owner = $this->owner();
        $editor = $this->editorBaseline;
        abort_if($editor === null || $this->choosingFood, 404);
        $this->revision = $editor['mode'] === 'item'
            ? $action->saveIngredient($owner, $this->recipeId, $this->revision, $editor['id'], $this->selection, $this->draft['quantity'] ?? null, $this->quantityUnit)
            : $action->updateDetails($owner, $this->recipeId, $this->revision, $this->draft);
        $this->closeForm();
        $this->saved();
    }

    public function reloadRecipe(): void
    {
        unset($this->recipe, $this->totals);
        $this->revision = $this->recipe->revision;
        $this->closeForm();
    }

    public function archive(ManageRecipe $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->setArchived($this->owner(), $this->recipeId, $this->revision, true);
        $this->saved();
    }

    public function restore(ManageRecipe $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->setArchived($this->owner(), $this->recipeId, $this->revision, false);
        $this->saved();
    }

    public function duplicate(ManageRecipe $action): void
    {
        $this->requireClosedEditor();
        $copy = $action->duplicate($this->owner(), $this->recipeId, $this->revision, $this->duplicateToken);
        $this->redirectRoute('fitness.foods.recipes.show', ['recipeId' => $copy->id], navigate: true);
    }

    public function removeItem(int $id, ManageRecipe $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->removeIngredient($this->owner(), $this->recipeId, $this->revision, $id);
        $this->saved();
    }

    public function moveItem(int $id, string $direction, ManageRecipe $action): void
    {
        $this->requireClosedEditor();
        $this->revision = $action->moveIngredient($this->owner(), $this->recipeId, $this->revision, $id, $direction);
        $this->saved();
    }

    public function sortItem(mixed $id, mixed $index, ManageRecipe $action): void
    {
        $this->requireClosedEditor();
        $id = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $index = filter_var($index, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        abort_if($id === false || $index === false, 404);
        $this->revision = $action->moveIngredient($this->owner(), $this->recipeId, $this->revision, $id, $index);
        $this->saved();
    }

    private function saved(): void
    {
        $this->resetValidation('recipe');
        unset($this->recipe, $this->totals);
        Flux::toast(variant: 'success', text: __('Recipe saved.'));
    }

    protected function authorizeItemEdit(): void
    {
        Gate::authorize('update', $this->recipe);
    }

    protected function findPortion(int $id): ?RecipeIngredient
    {
        return $this->recipe->ingredients->find($id);
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', Recipe::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}
