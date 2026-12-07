<?php

use App\Actions\ManageNutritionTarget;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\NutritionEstimation;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Nutrition Targets')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    public array $draft = [];

    public array $estimateDraft = [];

    #[Locked]
    public ?array $editorBaseline = null;

    #[Locked]
    public int $estimateStep = 1;

    #[Locked]
    public string $estimateUnits = 'metric';

    #[Locked]
    public ?string $estimateWeightDate = null;

    #[Locked]
    public ?array $estimateReview = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', NutritionTarget::class);
        $this->ownerId = Auth::user()->id;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function today(): string
    {
        return $this->owner()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function current(): ?NutritionTarget
    {
        return $this->owner()->nutritionTargets()->getQuery()->effectiveOn($this->today)->first();
    }

    /** @return LengthAwarePaginator<int, NutritionTarget> */
    #[Computed]
    public function history(): LengthAwarePaginator
    {
        return $this->owner()->nutritionTargets()->latest('effective_from')->latest('id')->paginate(10);
    }

    #[Computed]
    public function latestRevisionId(): ?int
    {
        return NutritionTarget::latestRevisionIdFor($this->owner());
    }

    #[Computed]
    public function reviewOutdated(): bool
    {
        return $this->editorBaseline !== null && $this->editorBaseline['latest_id'] !== $this->latestRevisionId;
    }

    #[Computed]
    public function reviewDate(): ?string
    {
        $date = $this->draft['effective_from'] ?? null;

        return Validator::make(['date' => $date], ['date' => NutritionTarget::dateRules($this->today)])->passes() ? $date : null;
    }

    #[Computed]
    public function applicable(): ?NutritionTarget
    {
        $date = $this->reviewDate;

        return $date === null ? null : $this->owner()->nutritionTargets()->getQuery()->effectiveOn($date)->first();
    }

    public function newRevision(): void
    {
        $this->openEditor(stopping: false);
    }

    public function stopTracking(): void
    {
        $this->openEditor(stopping: true);
    }

    public function openEstimate(NutritionEstimation $estimation): void
    {
        $owner = $this->owner();
        Gate::forUser($owner)->authorize('create', NutritionTarget::class);
        abort_if($this->editorBaseline !== null, 409);
        $defaults = $estimation->defaults($owner);
        $this->estimateDraft = $defaults['draft'];
        $this->estimateUnits = $defaults['units'];
        $this->estimateWeightDate = $defaults['measurement_date'];
        $this->editorBaseline = [
            'token' => (string) Str::uuid(), 'latest_id' => $this->latestRevisionId,
            'property' => 'estimateDraft', 'values' => $this->estimateDraft,
        ];
        $this->resetValidation();
        Flux::modal('nutrition-estimate')->show();
    }

    public function reviewInformation(NutritionEstimation $estimation): void
    {
        $owner = $this->estimationOwner();
        abort_unless($this->estimateStep === 1, 404);
        $this->resetValidation();
        $estimation->information($owner, $this->estimateDraft, $this->estimateUnits, $owner->preferences->localDate());
        $this->setEstimateStep(2);
    }

    public function previewEstimate(NutritionEstimation $estimation): void
    {
        $owner = $this->estimationOwner();
        abort_unless($this->estimateStep === 2, 404);
        $this->resetValidation();
        $this->estimateReview = $estimation->review($owner, $this->estimateDraft, $this->estimateUnits);
        $this->setEstimateStep(3);
    }

    public function editEstimate(): void
    {
        $this->estimationOwner();
        $this->estimateReview = null;
        $this->resetValidation();
        $this->setEstimateStep($this->estimateStep === 3 ? 2 : 1);
    }

    public function updatedEstimateDraft(): void
    {
        $this->estimationOwner();
        $this->estimateReview = null;
    }

    public function reviewLatestEstimate(): void
    {
        $this->estimationOwner();
        $this->editorBaseline['latest_id'] = $this->latestRevisionId;
        $this->estimateReview = null;
        $this->resetValidation();
        $this->setEstimateStep(2);
    }

    public function applyEstimate(ManageNutritionTarget $action): void
    {
        $owner = $this->estimationOwner();
        $review = $this->reviewedEstimate();
        $action->appendEstimated($owner, $this->editorBaseline['token'], $this->editorBaseline['latest_id'], $this->estimateDraft, $this->estimateUnits, $review);
        $this->revisionSaved();
    }

    public function editEstimateAsManual(NutritionEstimation $estimation): void
    {
        $owner = $this->estimationOwner();
        $review = $estimation->confirm($owner, $this->estimateDraft, $this->estimateUnits, $this->reviewedEstimate());
        $this->closeForm();
        $this->openEditor(stopping: false, startingValues: $review['calculation']['outputs']);
    }

    public function updatedDraftEffectiveFrom(): void
    {
        $this->owner();
        $this->draft['backdated_confirmed'] = false;
        $this->resetValidation(['draft.effective_from', 'draft.backdated_confirmed']);
        unset($this->reviewDate, $this->applicable);
    }

    public function reviewLatest(): void
    {
        $this->owner();
        abort_unless(($this->editorBaseline['property'] ?? null) === 'draft', 404);
        $this->editorBaseline['latest_id'] = $this->latestRevisionId;
        $this->draft['backdated_confirmed'] = false;
        $this->resetValidation(['target', 'draft.backdated_confirmed']);
        unset($this->reviewOutdated);
    }

    public function save(ManageNutritionTarget $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_unless(($baseline['property'] ?? null) === 'draft', 404);

        $action->append($owner, $baseline['token'], $baseline['latest_id'], $this->draft, $baseline['stopping']);
        $this->revisionSaved();
    }

    private function revisionSaved(): void
    {
        $this->closeForm();
        $this->resetPage();
        unset($this->history, $this->current, $this->latestRevisionId);
        Flux::toast(variant: 'success', text: __('Target revision saved.'));
    }

    public function closeForm(): void
    {
        $this->owner();
        $modal = ($this->editorBaseline['property'] ?? null) === 'estimateDraft' ? 'nutrition-estimate' : 'nutrition-target';
        $this->editorBaseline = null;
        $this->reset(['estimateDraft', 'estimateStep', 'estimateUnits', 'estimateWeightDate', 'estimateReview']);
        $this->resetValidation();
        Flux::modal($modal)->close();
    }

    /** @param array<string, string>|null $startingValues */
    private function openEditor(bool $stopping, ?array $startingValues = null): void
    {
        Gate::forUser($this->owner())->authorize('create', NutritionTarget::class);
        abort_if($this->editorBaseline !== null, 409);
        $latestId = $this->latestRevisionId;
        $values = $stopping ? [] : ($startingValues ?? $this->current?->values() ?? array_fill_keys(array_keys(FoodCatalog::NUTRIENTS), null));
        $this->draft = ['effective_from' => $this->today, 'notes' => null, 'backdated_confirmed' => false, ...$values];
        $this->editorBaseline = [
            'token' => (string) Str::uuid(), 'latest_id' => $latestId,
            'stopping' => $stopping, 'property' => 'draft',
            'values' => $startingValues === null ? $this->draft : array_replace($this->draft, array_fill_keys(array_keys($startingValues), null)),
        ];
        $this->resetValidation();
        unset($this->reviewDate, $this->applicable, $this->reviewOutdated);
        Flux::modal('nutrition-target')->show();
    }

    private function estimationOwner(): User
    {
        $owner = $this->owner();
        Gate::forUser($owner)->authorize('create', NutritionTarget::class);
        abort_unless(($this->editorBaseline['property'] ?? null) === 'estimateDraft', 404);

        return $owner;
    }

    private function reviewedEstimate(): array
    {
        if ($this->estimateStep !== 3 || $this->estimateReview === null) {
            throw ValidationException::withMessages(['estimation' => __('The estimate changed. Calculate and review it again before applying it.')]);
        }

        return $this->estimateReview;
    }

    private function setEstimateStep(int $step): void
    {
        $this->estimateStep = $step;
        $this->dispatch('estimate-step-changed');
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', NutritionTarget::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
