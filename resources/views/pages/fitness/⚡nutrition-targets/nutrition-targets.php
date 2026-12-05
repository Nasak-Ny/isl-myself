<?php

use App\Actions\ManageNutritionTarget;
use App\Models\NutritionTarget;
use App\Models\User;
use App\Support\FoodCatalog;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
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

    #[Locked]
    public ?array $editorBaseline = null;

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
        abort_if($this->editorBaseline === null, 404);
        $this->editorBaseline['latest_id'] = $this->latestRevisionId;
        $this->draft['backdated_confirmed'] = false;
        $this->resetValidation(['target', 'draft.backdated_confirmed']);
        unset($this->reviewOutdated);
    }

    public function save(ManageNutritionTarget $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);

        $action->append($owner, $baseline['token'], $baseline['latest_id'], $this->draft, $baseline['stopping']);
        $this->closeForm();
        $this->resetPage();
        unset($this->history, $this->current, $this->latestRevisionId);
        Flux::toast(variant: 'success', text: __('Target revision saved.'));
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->resetValidation();
        Flux::modal('nutrition-target')->close();
    }

    private function openEditor(bool $stopping): void
    {
        Gate::forUser($this->owner())->authorize('create', NutritionTarget::class);
        $latestId = $this->latestRevisionId;
        $values = $stopping ? [] : ($this->current?->values() ?? array_fill_keys(array_keys(FoodCatalog::NUTRIENTS), null));
        $this->draft = ['effective_from' => $this->today, 'notes' => null, 'backdated_confirmed' => false, ...$values];
        $this->editorBaseline = [
            'token' => (string) Str::uuid(), 'latest_id' => $latestId,
            'stopping' => $stopping, 'property' => 'draft', 'values' => $this->draft,
        ];
        $this->resetValidation();
        unset($this->reviewDate, $this->applicable, $this->reviewOutdated);
        Flux::modal('nutrition-target')->show();
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', NutritionTarget::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
