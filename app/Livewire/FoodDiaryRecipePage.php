<?php

namespace App\Livewire;

use App\Actions\ManageFoodDiaryEntry;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\Recipe;
use App\Support\RecipeNutrition;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * @phpstan-import-type RecipeCalculation from RecipeNutrition
 *
 * @property-read Recipe|null $pickedRecipe
 * @property-read string $recipeState
 * @property-read Food|null $selectedFood
 * @property-read FoodServing|null $selectedServing
 */
abstract class FoodDiaryRecipePage extends FoodDiaryTemplatePage
{
    use PicksFood;

    public string $pickerTab = 'food';

    public mixed $recipeSearch = '';

    #[Locked]
    public string $appliedRecipeSearch = '';

    /** @var array{id: int, revision: int}|null */
    #[Locked]
    public ?array $recipeSelection = null;

    public function updatedPickerTab(): void
    {
        $this->owner();
        abort_unless($this->choosingFood && isset($this->editorBaseline['token']) && in_array($this->pickerTab, ['food', 'recipe'], true), 404);
    }

    public function updatedRecipeSearch(): void
    {
        $this->requireRecipePicker();
        $search = trim($this->validate(['recipeSearch' => ['nullable', 'string', 'max:120']])['recipeSearch'] ?? '');
        if ($this->appliedRecipeSearch !== $search) {
            $this->appliedRecipeSearch = $search;
            $this->resetPage('recipesPage');
            unset($this->pickerRecipes);
        }
    }

    /** @return LengthAwarePaginator<int, Recipe> */
    #[Computed]
    public function pickerRecipes(): LengthAwarePaginator
    {
        $this->requireRecipePicker();
        $query = $this->owner()->recipes()->whereNull('archived_at');
        if ($this->appliedRecipeSearch !== '') {
            $needle = '%'.strtr($this->appliedRecipeSearch, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [mb_strtolower($needle)]);
        }

        return $query->orderBy('name')->orderBy('id')->paginate(8, pageName: 'recipesPage');
    }

    public function selectRecipe(int $id): void
    {
        $this->requireRecipePicker();
        $recipe = $this->owner()->recipes()->whereNull('archived_at')->findOrFail($id);
        Gate::authorize('view', $recipe);
        $this->recipeSelection = ['id' => $recipe->id, 'revision' => $recipe->revision];
        $this->selection = null;
        $this->refreshFoodSelection();
        $this->draft['quantity'] = '1';
        $this->editorBaseline['values']['quantity'] = '1';
        $this->choosingFood = false;
        $this->resetValidation();
        $this->dispatch('food-diary-step');
    }

    public function backToRecipePicker(): void
    {
        $this->owner();
        abort_unless($this->recipeSelection !== null && isset($this->editorBaseline['token']), 404);
        $this->recipeSelection = null;
        $this->editorBaseline['values']['quantity'] = '';
        $this->draft = $this->editorBaseline['values'];
        $this->choosingFood = true;
        $this->resetValidation();
        $this->dispatch('food-diary-step');
    }

    #[Computed]
    public function pickedRecipe(): ?Recipe
    {
        $owner = $this->owner();
        if ($this->recipeSelection === null) {
            return null;
        }
        $recipe = $owner->recipes()->whereNull('archived_at')->withIngredientSources($owner)->find($this->recipeSelection['id']);
        if ($recipe !== null) {
            Gate::authorize('view', $recipe);
        }

        return $recipe;
    }

    #[Computed]
    public function recipeState(): string
    {
        $recipe = $this->pickedRecipe;
        if ($recipe === null || $recipe->revision !== ($this->recipeSelection['revision'] ?? null)) {
            return 'stale';
        }
        if ($recipe->ingredients->isEmpty()) {
            return 'empty';
        }

        return $recipe->ingredients->contains(fn ($ingredient): bool => $ingredient->sourceState() !== 'current')
            ? 'review' : 'ready';
    }

    /** @return RecipeCalculation|null */
    #[Computed]
    public function recipePreview(): ?array
    {
        if ($this->recipeSelection === null) {
            return parent::recipePreview();
        }

        $quantity = $this->draft['quantity'] ?? null;
        $recipe = $this->pickedRecipe;
        if ($recipe === null || ! is_string($quantity) || $this->recipeState !== 'ready') {
            return null;
        }

        try {
            return RecipeNutrition::forServings(RecipeNutrition::snapshot($recipe), $quantity);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    protected function savePickedRecipe(ManageFoodDiaryEntry $action): void
    {
        $baseline = $this->editorBaseline;
        abort_unless(isset($baseline['token']) && $this->recipeSelection !== null && ! $this->choosingFood, 404);
        $action->createRecipe(
            $this->owner(), $baseline['date'], $baseline['token'],
            $this->recipeSelection['id'], $this->recipeSelection['revision'], $this->draft,
        );
        $this->finishSave();
    }

    protected function resetRecipePicker(): void
    {
        $this->reset(['pickerTab', 'recipeSearch', 'appliedRecipeSearch', 'recipeSelection']);
        $this->resetPage('recipesPage');
        unset($this->pickerRecipes, $this->pickedRecipe, $this->recipeState);
    }

    private function requireRecipePicker(): void
    {
        $this->owner();
        Gate::authorize('viewAny', Recipe::class);
        abort_unless($this->choosingFood && $this->pickerTab === 'recipe' && isset($this->editorBaseline['token']), 404);
    }
}
