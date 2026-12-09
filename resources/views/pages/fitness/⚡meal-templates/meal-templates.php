<?php

use App\Actions\ManageMealTemplate;
use App\Models\MealTemplate;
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

new #[Title('Meal Templates')] class extends Component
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

    public array $draft = ['name' => ''];

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', MealTemplate::class);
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
            unset($this->templates);
        }
    }

    public function updatedStatus(): void
    {
        $this->owner();
        $status = $this->validate(['status' => ['required', Rule::in(['active', 'archived'])]])['status'];
        if ($status !== $this->appliedStatus) {
            $this->appliedStatus = $status;
            $this->resetPage();
            unset($this->templates);
        }
    }

    public function clearFilters(): void
    {
        $this->owner();
        $this->reset(['search', 'status', 'appliedSearch', 'appliedStatus']);
        $this->resetValidation(['search', 'status']);
        $this->resetPage();
        unset($this->templates);
    }

    /** @return LengthAwarePaginator<int, MealTemplate> */
    #[Computed]
    public function templates(): LengthAwarePaginator
    {
        $query = $this->owner()->mealTemplates()->withCount('items');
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

    public function newTemplate(): void
    {
        $this->owner();
        Gate::authorize('create', MealTemplate::class);
        $this->resetValidation('draft.name');
        $this->draft = ['name' => ''];
        $this->editorBaseline = ['token' => (string) Str::uuid(), 'property' => 'draft', 'values' => $this->draft];
        Flux::modal('new-meal-template')->show();
    }

    public function createTemplate(ManageMealTemplate $action): void
    {
        $owner = $this->owner();
        abort_if($this->editorBaseline === null, 404);
        $template = $action->create($owner, $this->draft['name'] ?? null, $this->editorBaseline['token']);
        $this->closeForm();
        $this->redirectRoute('fitness.nutrition.templates.show', ['templateId' => $template->id], navigate: true);
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->resetValidation('draft.name');
        Flux::modal('new-meal-template')->close();
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', MealTemplate::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
