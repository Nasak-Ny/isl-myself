<?php

use App\Actions\ManageSharedCatalog;
use App\Models\Exercise;
use App\Models\Food;
use App\Models\FoodServing;
use App\Models\User;
use App\Support\ExerciseClassification;
use App\Support\SharedCatalog;
use App\Support\SharedFoodIllustration;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('Shared Catalogs')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Locked]
    public SharedCatalog $catalog;

    #[Locked]
    public int $actorId;

    #[Locked]
    public ?int $parentId = null;

    #[Locked]
    public ?int $detailsId = null;

    #[Locked]
    public bool $selectingParent = false;

    /** @var array<string, mixed> */
    public array $filterInput = [];

    /** @var array<string, string> */
    #[Locked]
    public array $filters = [];

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array{id: ?int, snapshot: ?string, key: string, property: 'draft', values: array<string, mixed>, food_id?: int, basis?: array{reference_amount: string, reference_unit: string, reference_label: ?string}, previous_basis?: ?array{reference_amount: string, reference_unit: string, reference_label: ?string}, previous_equivalent?: string, food_name?: string}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    /** @var array{id: int, snapshot: string, archive: bool, name: string, food_id: ?int}|null */
    #[Locked]
    public ?array $statusReview = null;

    /** @var array{id: int, snapshot: string, name: string}|null */
    #[Locked]
    public ?array $imageReview = null;

    public mixed $illustration = null;

    public string $parentSearch = '';

    public function mount(string $catalogKey): void
    {
        Gate::authorize('manage-shared-catalogs');
        $this->actorId = Auth::user()->id;
        $this->catalog = SharedCatalog::tryFrom($catalogKey) ?? abort(404);
        if ($this->catalog === SharedCatalog::Serving && request()->has('food')) {
            $id = filter_var(request()->query('food'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            abort_if($id === false, 404);
            $this->parentId = SharedCatalog::foods()->findOrFail($id)->id;
        }

        $this->resetFilters();
    }

    public function hydrate(): void
    {
        $this->actor();
    }

    public function updatedFilterInput(): void
    {
        $this->actor();
        $rules = ['filterInput.search' => ['nullable', 'string', 'max:120']];
        foreach ($this->catalog->filters() as $key => $choices) {
            $rules['filterInput.'.$key] = ['nullable', 'string', Rule::in(array_keys($choices))];
        }
        $validated = $this->validate($rules)['filterInput'];
        $this->filters = array_map(static fn (?string $value): string => trim($value ?? ''), $validated);
        unset($this->results);
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->actor();
        $this->filterInput = ['search' => ''] + array_fill_keys(array_keys($this->catalog->filters()), '');
        $this->updatedFilterInput();
        $this->resetValidation();
    }

    /** @return LengthAwarePaginator<int, Exercise|Food|FoodServing> */
    #[Computed]
    public function results(): LengthAwarePaginator
    {
        $this->actor();
        $query = $this->catalog->query();
        $columns = $this->catalog === SharedCatalog::Food ? ['name', 'name_km', 'brand'] : ['name', 'name_km'];
        $search = $this->filters['search'] ?? '';
        if ($this->catalog === SharedCatalog::Serving) {
            $query->with('food')->when($this->parentId, fn (Builder $servings, int $id) => $servings->where('food_id', $id));
            $query->where(function (Builder $servings) use ($columns, $search): void {
                SharedCatalog::search($servings, $search, $columns);
                if ($search !== '') {
                    $servings->orWhereHas('food', function (Builder $foods) use ($search): void {
                        $foods->whereNull('user_id');
                        SharedCatalog::search($foods, $search, ['name', 'name_km', 'brand']);
                    });
                }
            });
        } else {
            SharedCatalog::search($query, $search, $columns);
        }

        if ($this->catalog === SharedCatalog::Exercise) {
            $query->with('muscles');
        }
        foreach ($this->filters as $key => $value) {
            if ($key === 'search' || $value === '') {
                continue;
            }
            match ($key) {
                'status' => $value === 'active' ? $query->whereNull('archived_at') : $query->whereNotNull('archived_at'),
                'muscle' => $query->whereHas('muscles', fn (Builder $muscles) => $muscles->where('muscle_key', $value)),
                'estimated' => $query->where('is_estimated', $value === 'yes'),
                'equipment_type', 'tracking_mode', 'category', 'source_type' => $query->where($key, $value),
            };
        }

        return $query->orderBy('name')->orderBy('id')->paginate(15);
    }

    #[Computed]
    public function parentFood(): ?Food
    {
        $this->actor();

        return $this->parentId === null ? null : SharedCatalog::foods()->findOrFail($this->parentId);
    }

    /** @return Collection<int, Food> */
    #[Computed]
    public function parentChoices(): Collection
    {
        $this->actor();
        abort_unless($this->catalog === SharedCatalog::Serving, 404);
        $query = SharedCatalog::foods()->whereNull('archived_at');
        SharedCatalog::search($query, mb_substr(trim($this->parentSearch), 0, 120), ['name', 'name_km', 'brand']);

        return $query->orderBy('name')->orderBy('id')->limit(12)->get();
    }

    public function chooseFood(): void
    {
        $this->actor();
        abort_unless($this->catalog === SharedCatalog::Serving, 404);
        $this->parentSearch = '';
        $this->selectingParent = true;
        Flux::modal('catalog-parent')->show();
    }

    public function closeParentPicker(): void
    {
        $this->actor();
        $this->selectingParent = false;
    }

    public function openEditor(?int $id = null, ?int $foodId = null): void
    {
        $this->actor();
        $this->resetValidation();
        $record = $id === null ? null : $this->record($id);
        $baseline = [
            'id' => $id, 'snapshot' => $record === null ? null : $this->catalog->snapshot($record), 'key' => 'admin-'.Str::uuid(), 'property' => 'draft',
        ];
        if ($this->catalog === SharedCatalog::Serving) {
            $foodId ??= $this->parentId;
            abort_if($this->parentId !== null && $foodId !== $this->parentId, 404);
            if ($record instanceof FoodServing) {
                abort_if($foodId !== null && $foodId !== $record->food_id, 404);
                $foodId = $record->food_id;
            }
            $food = SharedCatalog::foods()->whereNull('archived_at')->findOrFail($foodId ?? 0);
            $review = $record instanceof FoodServing && ! $record->isCompatibleWith($food);
            $baseline += [
                'food_id' => $food->id,
                'food_name' => $food->displayName(app()->getLocale()),
                'basis' => $food->referenceBasis(),
                'previous_basis' => $review ? $record->referenceBasis() : null,
                'previous_equivalent' => $review ? $record->equivalent_amount : '',
            ];
            if ($id === null && $this->parentId === null) {
                $this->closeParentPicker();
                Flux::modal('catalog-parent')->close();
            }
        }

        $this->draft = $this->initialDraft($record);
        $this->editorBaseline = [...$baseline, 'values' => $this->draft];
        Flux::modal('catalog-form')->show();
    }

    public function updatedDraftEquipmentType(): void
    {
        $this->actor();
        if ($this->catalog === SharedCatalog::Exercise && $this->editorBaseline !== null && $this->editorBaseline['id'] === null
            && is_string($this->draft['equipment_type']) && isset(ExerciseClassification::EQUIPMENT[$this->draft['equipment_type']])) {
            $this->draft = array_replace($this->draft, ExerciseClassification::suggested($this->draft['equipment_type']));
        }
    }

    public function updatedDraftTrackingMode(): void
    {
        $this->actor();
        if ($this->catalog !== SharedCatalog::Exercise || $this->editorBaseline === null || $this->editorBaseline['id'] !== null) {
            return;
        }
        $mode = $this->draft['tracking_mode'];
        if (is_string($mode) && isset(ExerciseClassification::TRACKING[$mode])) {
            $load = $this->draft['load_convention'];
            if (! is_string($load) || ! ExerciseClassification::acceptsLoad($mode, $load)) {
                $this->draft['load_convention'] = ExerciseClassification::allowedLoads($mode)[0] ?? null;
            }
        }
    }

    public function saveCatalog(ManageSharedCatalog $action): void
    {
        $actor = $this->actor();
        $review = $this->editorBaseline;
        abort_if($review === null, 404);
        match ($this->catalog) {
            SharedCatalog::Exercise => $action->saveExercise($actor->id, $review['id'], $review['snapshot'], $review['key'], $this->draft),
            SharedCatalog::Food => $action->saveFood($actor->id, $review['id'], $review['snapshot'], $review['key'], $this->draft),
            SharedCatalog::Serving => $action->saveServing($actor->id, $review['food_id'] ?? 0, $review['id'], $review['snapshot'], $review['key'], $review['basis'] ?? abort(404), $this->draft),
        };

        $this->closeEditor();
        Flux::toast(__('Catalog record saved.'), variant: 'success');
    }

    public function closeEditor(): void
    {
        $this->actor();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation();
        Flux::modal('catalog-form')->close();
    }

    public function reviewStatus(int $id, bool $archive): void
    {
        $this->actor();
        $record = $this->record($id);
        $this->resetValidation();
        $this->statusReview = [
            'id' => $id, 'snapshot' => $this->catalog->snapshot($record), 'archive' => $archive, 'name' => $record->displayName(app()->getLocale()),
            'food_id' => $record instanceof FoodServing ? $record->food_id : null,
        ];
        Flux::modal('catalog-status')->show();
    }

    public function confirmStatus(ManageSharedCatalog $action): void
    {
        $actor = $this->actor();
        $review = $this->statusReview;
        abort_if($review === null, 404);
        $changed = $action->changeStatus($actor->id, $this->catalog, $review['id'], $review['snapshot'], $review['archive'], $review['food_id']);
        $this->closeStatus();
        if ($changed) {
            Flux::toast($review['archive'] ? __('Catalog record archived.') : __('Catalog record restored.'), variant: 'success');
        }
    }

    public function closeStatus(): void
    {
        $this->actor();
        $this->statusReview = null;
        $this->resetValidation();
        Flux::modal('catalog-status')->close();
    }

    public function showDetails(int $id): void
    {
        $this->actor();
        abort_unless($this->catalog === SharedCatalog::Food, 404);
        $this->detailsId = SharedCatalog::foods()->findOrFail($id)->id;
        Flux::modal('catalog-details')->show();
    }

    public function closeDetails(): void
    {
        $this->actor();
        $this->detailsId = null;
    }

    #[Computed]
    public function detailFood(): ?Food
    {
        $this->actor();

        return $this->detailsId === null ? null : SharedCatalog::foods()->findOrFail($this->detailsId);
    }

    public function openImage(int $id): void
    {
        $this->actor();
        abort_unless($this->catalog === SharedCatalog::Food, 404);
        $food = SharedCatalog::foods()->findOrFail($id);
        $this->illustration = null;
        $this->imageReview = ['id' => $id, 'snapshot' => SharedCatalog::Food->snapshot($food), 'name' => $food->displayName(app()->getLocale())];
        $this->resetValidation();
        Flux::modal('catalog-image')->show();
    }

    #[Computed]
    public function imageFood(): ?Food
    {
        $this->actor();

        return $this->imageReview === null ? null : SharedCatalog::foods()->findOrFail($this->imageReview['id']);
    }

    public function updatedIllustration(): void
    {
        $this->actor();
        abort_unless($this->catalog === SharedCatalog::Food && $this->imageReview !== null, 404);
        $this->resetValidation('illustration');
        SharedFoodIllustration::prepare($this->uploadedIllustration());
    }

    #[Computed]
    public function imagePreview(): ?string
    {
        $this->actor();
        if ($this->imageReview === null || $this->uploadedIllustration() === null) {
            return null;
        }

        try {
            return 'data:image/png;base64,'.base64_encode(SharedFoodIllustration::prepare($this->uploadedIllustration()));
        } catch (ValidationException) {
            return null;
        }
    }

    public function saveImage(ManageSharedCatalog $action): void
    {
        $actor = $this->actor();
        abort_unless($this->catalog === SharedCatalog::Food && $this->imageReview !== null, 404);
        $changed = $action->replaceIllustration($actor->id, $this->imageReview['id'], $this->imageReview['snapshot'], $this->uploadedIllustration());
        $this->closeImage();
        if ($changed) {
            Flux::toast(__('Food illustration saved.'), variant: 'success');
        }
    }

    public function closeImage(): void
    {
        $this->actor();
        $this->imageReview = null;
        $this->illustration = null;
        $this->resetValidation();
        Flux::modal('catalog-image')->close();
    }

    private function uploadedIllustration(): ?TemporaryUploadedFile
    {
        return $this->illustration instanceof TemporaryUploadedFile ? $this->illustration : null;
    }

    private function actor(): User
    {
        Gate::authorize('manage-shared-catalogs');
        $actor = Auth::user();
        abort_unless($actor->id === $this->actorId, 403);

        return $actor;
    }

    private function record(int $id): Exercise|Food|FoodServing
    {
        return $this->catalog->query()->when(
            $this->catalog === SharedCatalog::Serving && $this->parentId !== null,
            fn (Builder $query) => $query->where('food_id', $this->parentId),
        )->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function initialDraft(Exercise|Food|FoodServing|null $record): array
    {
        $defaults = match ($this->catalog) {
            SharedCatalog::Exercise => [
                'name' => '', 'name_km' => null, 'equipment_type' => 'barbell', ...ExerciseClassification::suggested('barbell'),
                'primary' => [], 'secondary' => [], 'instructions' => null, 'instructions_km' => null,
                'common_mistakes' => null, 'common_mistakes_km' => null,
            ],
            SharedCatalog::Food => [
                'name' => '', 'name_km' => null, 'brand' => null, 'category' => 'other', 'description' => null, 'reference_amount' => '100',
                'reference_unit' => 'g', 'reference_label' => null, 'calories_kcal' => null, 'protein_g' => null, 'carbohydrates_g' => null,
                'fat_g' => null, 'source_type' => 'database', 'source_reference' => null, 'is_estimated' => false,
            ],
            SharedCatalog::Serving => [
                'name' => '', 'name_km' => null, 'equivalent_amount' => null, 'measure_amount' => null, 'measure_unit' => null,
                'source_reference' => null, 'is_estimated' => false, 'reviewed' => false,
            ],
        };
        if ($record === null) {
            return $defaults;
        }

        $values = array_replace($defaults, $record->only(array_keys($defaults)));
        if ($record instanceof Exercise) {
            foreach (['primary', 'secondary'] as $role) {
                $values[$role] = $record->muscles->where('role', $role)->pluck('muscle_key')->values()->all();
            }
        }
        if ($record instanceof FoodServing) {
            $values['reviewed'] = false;
        }

        return $values;
    }
};
