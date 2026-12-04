<?php

use App\Actions\ManageFood;
use App\Models\Food;
use App\Models\User;
use App\Support\FoodCatalog;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Food Library')] class extends Component
{
    use WithPagination;

    public const SOURCES = [
        'all' => 'All active foods', 'shared' => 'Shared foods',
        'personal' => 'My active foods', 'archived' => 'My archived foods',
    ];

    private const FILTERS = ['search' => '', 'category' => '', 'source' => 'all'];

    private const DRAFT = [
        'name' => '', 'name_km' => null, 'brand' => null, 'category' => 'other', 'description' => null,
        'reference_amount' => '100', 'reference_unit' => 'g', 'reference_label' => null,
        'calories_kcal' => null, 'protein_g' => null, 'carbohydrates_g' => null, 'fat_g' => null,
        'source_type' => 'estimate', 'source_reference' => null, 'is_estimated' => false,
    ];

    #[Locked]
    public int $ownerId;

    public array $filterInput = self::FILTERS;

    #[Locked]
    public array $filters = self::FILTERS;

    #[Locked]
    public bool $filtersPending = false;

    private bool $checkedFilters = false;

    public array $draft = self::DRAFT;

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?string $editSnapshot = null;

    #[Locked]
    public ?int $detailsId = null;

    #[Locked]
    public ?array $pendingArchive = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Food::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updatedFilterInput(): void
    {
        $this->owner();
        if ($this->checkedFilters) {
            return;
        }

        $this->checkedFilters = true;
        $this->filtersPending = true;
        $values = $this->validate([
            'filterInput' => ['required', 'array:search,category,source'],
            'filterInput.search' => ['nullable', 'string', 'max:120'],
            'filterInput.category' => ['nullable', 'string', Rule::in(array_keys(FoodCatalog::CATEGORIES))],
            'filterInput.source' => ['required', 'string', Rule::in(array_keys(self::SOURCES))],
        ], attributes: [
            'filterInput' => __('Filters'), 'filterInput.search' => __('Search foods and brands'),
            'filterInput.category' => __('Category'), 'filterInput.source' => __('Catalog'),
        ])['filterInput'];

        $filters = [
            'search' => trim($values['search'] ?? ''),
            'category' => $values['category'] ?? '',
            'source' => $values['source'],
        ];
        $this->filtersPending = false;
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->results);
        }
    }

    public function resetFilters(): void
    {
        $this->owner();
        $this->filterInput = $this->filters = self::FILTERS;
        $this->filtersPending = false;
        $this->resetValidation(['filterInput', 'filterInput.*']);
        $this->resetPage();
        unset($this->results);
    }

    /** @return LengthAwarePaginator<int, Food> */
    #[Computed]
    public function results(): LengthAwarePaginator
    {
        $user = $this->owner();
        $query = Food::query()->readableBy($user);
        match ($this->filters['source']) {
            'shared' => $query->whereNull('user_id')->whereNull('archived_at'),
            'personal' => $query->where('user_id', $user->id)->whereNull('archived_at'),
            'archived' => $query->where('user_id', $user->id)->whereNotNull('archived_at'),
            default => $query->whereNull('archived_at'),
        };

        if ($this->filters['search'] !== '') {
            $needle = '%'.strtr($this->filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn (Builder $names) => $names->whereRaw("name LIKE ? ESCAPE '!'", [$needle])
                ->orWhereRaw("name_km LIKE ? ESCAPE '!'", [$needle])
                ->orWhereRaw("brand LIKE ? ESCAPE '!'", [$needle]));
        }
        if ($this->filters['category'] !== '') {
            $query->where('category', $this->filters['category']);
        }
        if (app()->isLocale('km')) {
            $query->orderByRaw("COALESCE(NULLIF(name_km, ''), name)");
        } else {
            $query->orderBy('name');
        }

        return $query->orderBy('id')->paginate(15, [
            'id', 'user_id', 'name', 'name_km', 'brand', 'category', 'reference_amount', 'reference_unit', 'reference_label',
            'calories_kcal', 'protein_g', 'carbohydrates_g', 'fat_g', 'is_estimated', 'archived_at', 'image_path',
        ]);
    }

    public function showDetails(int $id): void
    {
        $this->find($id, 'view');
        $this->detailsId = $id;
        Flux::modal('food-details')->show();
    }

    #[Computed]
    public function selectedFood(): ?Food
    {
        return $this->detailsId === null ? null : $this->find($this->detailsId, 'view');
    }

    public function closeDetails(): void
    {
        $this->owner();
        $this->detailsId = null;
    }

    public function newFood(): void
    {
        $this->owner();
        Gate::authorize('create', Food::class);
        $this->editingId = null;
        $this->editSnapshot = null;
        $this->draft = self::DRAFT;
        $this->openForm();
    }

    public function editFood(int $id): void
    {
        $food = $this->find($id, 'update');
        $this->editingId = $food->id;
        $this->editSnapshot = $food->snapshot();
        $this->draft = $food->only(array_keys(self::DRAFT));
        $this->openForm();
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->resetValidation();
        Flux::modal('food-form')->close();
    }

    public function saveFood(ManageFood $action): void
    {
        $user = $this->owner();
        abort_unless($this->editorBaseline !== null, 404);
        $action->save($user, $this->draft, $this->editingId, $this->editSnapshot);
        $this->closeForm();
        $this->refreshResults();
        Flux::toast(variant: 'success', text: __('Food saved.'));
    }

    public function duplicateFood(int $id, ManageFood $action): void
    {
        $copy = $action->duplicate($this->owner(), $id);
        $this->refreshResults();
        $this->editFood($copy->id);
        Flux::toast(variant: 'success', text: __('A private copy was created.'));
    }

    public function confirmArchive(int $id): void
    {
        $food = $this->find($id, 'archive');
        $this->resetValidation();
        $this->pendingArchive = ['id' => $id, 'name' => $food->displayName(app()->getLocale()), 'snapshot' => $food->snapshot()];
        Flux::modal('archive-food')->show();
    }

    public function archiveFood(ManageFood $action): void
    {
        $user = $this->owner();
        abort_if($this->pendingArchive === null, 404);
        $action->archive($user, $this->pendingArchive['id'], $this->pendingArchive['snapshot']);
        $this->pendingArchive = null;
        $this->refreshResults();
        Flux::modal('archive-food')->close();
        Flux::toast(variant: 'success', text: __('Food archived.'));
    }

    public function closeArchive(): void
    {
        $this->owner();
        $this->pendingArchive = null;
    }

    public function restoreFood(int $id, ManageFood $action): void
    {
        $action->restore($this->owner(), $id);
        $this->refreshResults();
        Flux::toast(variant: 'success', text: __('Food restored.'));
    }

    private function openForm(): void
    {
        $this->resetValidation();
        $this->editorBaseline = ['property' => 'draft', 'values' => $this->draft];
        Flux::modal('food-form')->show();
    }

    private function refreshResults(): void
    {
        unset($this->results, $this->selectedFood);
        if ($this->getPage() > 1 && $this->getPage() > $this->results->lastPage()) {
            $this->setPage($this->results->lastPage());
            unset($this->results);
        }
    }

    private function find(int $id, string $ability): Food
    {
        $food = Food::query()->readableBy($this->owner())->findOrFail($id);
        Gate::authorize($ability, $food);

        return $food;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Food::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
