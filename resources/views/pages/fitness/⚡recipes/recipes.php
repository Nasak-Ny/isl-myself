<?php

use App\Actions\ManageRecipe;
use App\Models\Recipe;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Recipes')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    public mixed $search = '';

    public mixed $status = 'active';

    #[Locked]
    public string $appliedSearch = '';

    #[Locked]
    public string $appliedStatus = 'active';

    public array $draft = [];

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Recipe::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updatedSearch(): void
    {
        $this->owner();
        $search = trim($this->validate(['search' => ['nullable', 'string', 'max:120']])['search'] ?? '');
        if ($search !== $this->appliedSearch) {
            $this->appliedSearch = $search;
            $this->resetPage();
            unset($this->recipes);
        }
    }

    public function updatedStatus(): void
    {
        $this->owner();
        $status = $this->validate(['status' => ['required', Rule::in(['active', 'archived'])]])['status'];
        if ($status !== $this->appliedStatus) {
            $this->appliedStatus = $status;
            $this->resetPage();
            unset($this->recipes);
        }
    }

    public function clearFilters(): void
    {
        $this->owner();
        $this->reset(['search', 'status', 'appliedSearch', 'appliedStatus']);
        $this->resetValidation(['search', 'status']);
        $this->resetPage();
        unset($this->recipes);
    }

    /** @return LengthAwarePaginator<int, Recipe> */
    #[Computed]
    public function recipes(): LengthAwarePaginator
    {
        $query = $this->owner()->recipes()->withCount('ingredients');
        if ($this->appliedStatus === 'archived') {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }
        if ($this->appliedSearch !== '') {
            $needle = '%'.strtr($this->appliedSearch, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [mb_strtolower($needle)]);
        }

        return $query->orderBy('name')->orderBy('id')->paginate(12);
    }

    public function newRecipe(): void
    {
        $this->owner();
        Gate::authorize('create', Recipe::class);
        abort_if($this->editorBaseline !== null, 409);
        $this->resetValidation();
        $this->draft = ['name' => '', 'serving_yield' => '1', 'is_yield_estimated' => false];
        $this->editorBaseline = ['token' => (string) Str::uuid(), 'property' => 'draft', 'values' => $this->draft];
        Flux::modal('new-recipe')->show();
    }

    public function createRecipe(ManageRecipe $action): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline === null, 404);
        $recipe = $action->create($owner, $this->draft, $this->editorBaseline['token']);
        $this->closeForm();
        $this->redirectRoute('fitness.foods.recipes.show', ['recipeId' => $recipe->id], navigate: true);
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation(['draft.name', 'draft.serving_yield', 'draft.is_yield_estimated']);
        Flux::modal('new-recipe')->close();
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Recipe::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
