<?php

use App\Actions\ManageFoodServing;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Servings and nutrition')] class extends Component
{
    use WithPagination;

    private const DRAFT = [
        'name' => '', 'name_km' => null, 'equivalent_amount' => null,
        'measure_amount' => null, 'measure_unit' => null, 'source_reference' => null,
        'is_estimated' => true, 'reviewed' => false,
    ];

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $foodId;

    #[Locked]
    public ?int $selectedServingId = null;

    #[Locked]
    public bool $showArchived = false;

    public mixed $quantity = '';

    public mixed $quantityUnit = '';

    public array $draft = self::DRAFT;

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public ?array $pendingArchive = null;

    public function mount(int $food): void
    {
        Gate::authorize('viewAny', Food::class);
        $this->ownerId = Auth::id();
        $this->foodId = $food;
        $this->useReference();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function food(): Food
    {
        $food = Food::query()->readableBy($this->owner())->findOrFail($this->foodId);
        Gate::authorize('viewAny', [FoodServing::class, $food]);

        return $food;
    }

    /** @return LengthAwarePaginator<int, FoodServing> */
    #[Computed]
    public function servings(): LengthAwarePaginator
    {
        $owner = $this->owner();
        $query = FoodServing::query()->readableOn($owner, $this->food);
        if ($this->showArchived) {
            $query->where('user_id', $owner->id)->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }
        if (app()->isLocale('km')) {
            $query->orderByRaw("COALESCE(NULLIF(name_km, ''), name)");
        } else {
            $query->orderBy('name');
        }

        return $query->orderBy('id')->paginate(10);
    }

    #[Computed]
    public function selectedServing(): ?FoodServing
    {
        return $this->selectedServingId === null ? null : FoodServing::query()
            ->readableOn($this->owner(), $this->food)->whereNull('archived_at')->find($this->selectedServingId);
    }

    /** @return array<string, mixed>|null */
    #[Computed]
    public function preview(): ?array
    {
        $serving = $this->selectedServing;
        if ((! is_string($this->quantity) && ! is_int($this->quantity)) || ! is_string($this->quantityUnit)
            || ($this->selectedServingId !== null && $serving === null)) {
            return null;
        }

        try {
            return FoodNutritionCalculator::calculate($this->food, (string) $this->quantity, $this->quantityUnit, $serving);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function useReference(): void
    {
        $this->selectedServingId = null;
        $this->quantity = FoodCatalog::format($this->food->reference_amount);
        $this->quantityUnit = $this->food->reference_unit;
        $this->resetValidation('selection');
        unset($this->selectedServing, $this->preview);
    }

    public function useServing(int $id): void
    {
        $serving = $this->find($id, 'view');
        if ($serving->archived_at !== null || ! $serving->isCompatibleWith($this->food)) {
            $this->addError('selection', __('Choose an active serving that matches the food reference.'));

            return;
        }

        $this->selectedServingId = $id;
        $this->quantity = '1';
        $this->quantityUnit = 'portion';
        $this->resetValidation('selection');
        unset($this->selectedServing, $this->preview);
        $this->dispatch('food-serving-selected');
    }

    public function toggleArchived(): void
    {
        $this->owner();
        $this->showArchived = ! $this->showArchived;
        $this->resetPage();
        unset($this->servings);
    }

    public function newServing(): void
    {
        Gate::authorize('create', [FoodServing::class, $this->food]);
        $this->openForm();
    }

    public function editServing(int $id): void
    {
        $this->openForm($this->find($id, 'update'));
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->resetValidation();
        Flux::modal('food-serving')->close();
    }

    public function saveServing(ManageFoodServing $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);

        $serving = $action->save($owner, $this->foodId, $this->draft, $baseline['basis'], $baseline['id'], $baseline['snapshot']);
        if ($this->selectedServingId === $serving->id && ! in_array($this->quantityUnit, ['portion', $serving->measure_unit], true)) {
            $this->quantity = '1';
            $this->quantityUnit = 'portion';
        }
        $this->closeForm();
        $this->refreshServings();
        Flux::toast(variant: 'success', text: __('Serving saved.'));
    }

    public function confirmArchive(int $id): void
    {
        $serving = $this->find($id, 'archive');
        $this->resetValidation();
        $this->pendingArchive = ['id' => $id, 'name' => $serving->displayName(app()->getLocale()), 'snapshot' => $serving->snapshot()];
        Flux::modal('archive-serving')->show();
    }

    public function archiveServing(ManageFoodServing $action): void
    {
        $owner = $this->owner();
        abort_if($this->pendingArchive === null, 404);

        $action->archive($owner, $this->foodId, $this->pendingArchive['id'], $this->pendingArchive['snapshot']);
        if ($this->selectedServingId === $this->pendingArchive['id']) {
            $this->useReference();
        }
        $this->pendingArchive = null;
        $this->refreshServings();
        Flux::modal('archive-serving')->close();
        Flux::toast(variant: 'success', text: __('Serving archived.'));
    }

    public function closeArchive(): void
    {
        $this->owner();
        $this->pendingArchive = null;
    }

    public function restoreServing(int $id, ManageFoodServing $action): void
    {
        $this->resetValidation('serving');
        $action->restore($this->owner(), $this->foodId, $id);
        $this->refreshServings();
        Flux::toast(variant: 'success', text: __('Serving restored.'));
    }

    private function openForm(?FoodServing $serving = null): void
    {
        $this->resetValidation();
        $this->draft = $serving === null ? self::DRAFT : [...self::DRAFT, ...$serving->only($serving->getFillable())];
        $previousBasis = $serving !== null && ! $serving->isCompatibleWith($this->food) ? $serving->referenceBasis() : null;
        if ($previousBasis !== null) {
            $this->draft['equivalent_amount'] = $this->draft['measure_amount'] = $this->draft['measure_unit'] = null;
        }
        $this->editorBaseline = [
            'property' => 'draft', 'values' => $this->draft,
            'id' => $serving?->id, 'snapshot' => $serving?->snapshot(), 'basis' => $this->food->referenceBasis(),
            'previous_basis' => $previousBasis, 'previous_equivalent' => $serving?->equivalent_amount,
        ];
        Flux::modal('food-serving')->show();
    }

    private function refreshServings(): void
    {
        unset($this->servings, $this->selectedServing, $this->preview);
        if ($this->getPage() > 1 && $this->getPage() > $this->servings->lastPage()) {
            $this->setPage($this->servings->lastPage());
            unset($this->servings);
        }
    }

    private function find(int $id, string $ability): FoodServing
    {
        $food = $this->food;
        $serving = FoodServing::query()->readableOn($this->owner(), $food)->findOrFail($id);
        Gate::authorize($ability, [$serving, $food]);

        return $serving;
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Food::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
