<?php

use App\Actions\ManageFitnessPhase;
use App\Models\FitnessPhase;
use App\Models\User;
use App\Support\FeatureRegistry;
use Flux\Flux;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Fitness phases')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public bool $openShortcut = false;

    #[Locked]
    public string $selectedView = 'current';

    #[Locked]
    public ?int $editingPhaseId = null;

    #[Locked]
    public ?int $endingPhaseId = null;

    #[Locked]
    public ?int $managingPhaseId = null;

    #[Locked]
    public ?int $historicalPhaseId = null;

    public mixed $type = 'general_fitness';

    public mixed $title = null;

    public mixed $notes = null;

    public mixed $startDate = null;

    public mixed $endDate = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', FitnessPhase::class);
        $this->ownerId = Auth::user()->id;
        $this->startDate = $this->today;
        $this->openShortcut = request()->query('action') === 'start'
            && Gate::allows('create', FitnessPhase::class)
            && isset(app(FeatureRegistry::class)->visibleTo($this->authorizeOwner())[FeatureRegistry::FITNESS_PHASES])
            && $this->currentPhase === null;
    }

    public function hydrate(): void
    {
        $this->authorizeOwner();
    }

    #[Computed]
    public function today(): string
    {
        return $this->authorizeOwner()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function currentPhase(): ?FitnessPhase
    {
        return $this->authorizeOwner()->fitnessPhases()->active()->first();
    }

    #[Computed]
    public function phases(): Paginator
    {
        return $this->authorizeOwner()->fitnessPhases()->whereNotNull('end_date')
            ->latest('start_date')->latest('id')->simplePaginate(8, pageName: 'phaseHistoryPage');
    }

    #[Computed]
    public function historicalPhase(): ?FitnessPhase
    {
        return $this->historicalPhaseId === null ? null : $this->findPhase($this->historicalPhaseId);
    }

    #[Computed]
    public function currentGoals(): ?Paginator
    {
        return $this->currentPhase === null ? null : $this->associatedGoals($this->currentPhase, 'phaseGoalsPage');
    }

    #[Computed]
    public function historicalGoals(): ?Paginator
    {
        return $this->historicalPhase === null ? null : $this->associatedGoals($this->historicalPhase, 'historicalGoalsPage');
    }

    #[Computed]
    public function managedGoals(): ?Paginator
    {
        $phase = $this->currentPhase;

        return $phase !== null && $phase->id === $this->managingPhaseId ? $this->associatedGoals($phase, 'managedGoalsPage') : null;
    }

    #[Computed]
    public function availableGoals(): ?Paginator
    {
        $phase = $this->currentPhase;
        if ($phase === null || $phase->id !== $this->managingPhaseId) {
            return null;
        }

        return $this->authorizeOwner()->goals()->fitness()
            ->whereIn('status', ['active', 'paused'])
            ->whereDoesntHave('fitnessPhases', fn ($query) => $query->whereKey($phase->id))
            ->latest('id')->simplePaginate(6, pageName: 'availableGoalsPage');
    }

    #[Computed]
    public function analyticsVisible(): bool
    {
        return isset(app(FeatureRegistry::class)->visibleTo($this->authorizeOwner())[FeatureRegistry::BODY_PROGRESS]);
    }

    public function selectView(string $view): void
    {
        $this->authorizeOwner();
        abort_unless(in_array($view, ['current', 'history'], true), 404);
        $this->selectedView = $view;
    }

    public function newPhase(): void
    {
        $this->authorizeOwner();
        Gate::authorize('create', FitnessPhase::class);
        if ($this->openShortcut && $this->currentPhase !== null) {
            $this->openShortcut = false;

            return;
        }

        $this->openShortcut = false;
        $this->resetValidation();
        $this->reset('editingPhaseId', 'type', 'title', 'notes');
        $this->startDate = $this->today;
        Flux::modal('fitness-phase-form')->show();
    }

    public function editPhase(int $phaseId): void
    {
        $phase = $this->findPhase($phaseId, 'update');
        $this->resetValidation();
        $this->editingPhaseId = $phase->id;
        $this->type = $phase->type;
        $this->title = $phase->title;
        $this->notes = $phase->notes;
        $this->startDate = $phase->start_date->toDateString();
        Flux::modal('fitness-phase-form')->show();
    }

    public function savePhase(ManageFitnessPhase $action): void
    {
        $user = $this->authorizeOwner();
        $rules = [
            'type' => ['required', 'string', Rule::in(array_keys(FitnessPhase::TYPES))],
            'title' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
        if ($this->editingPhaseId === null) {
            Gate::authorize('create', FitnessPhase::class);
            $rules['startDate'] = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.FitnessPhase::EARLIEST_DATE];
        } else {
            $this->findPhase($this->editingPhaseId, 'update');
        }

        $values = $this->validate($rules, attributes: [
            'type' => __('Phase type'), 'title' => __('Phase title'), 'notes' => __('Notes'), 'startDate' => __('Start date'),
        ]);
        $details = [
            'type' => $values['type'],
            'title' => trim($values['title']),
            'notes' => filled($values['notes']) ? trim($values['notes']) : null,
        ];

        if ($this->editingPhaseId === null) {
            $action->start($user, $values['startDate'], $details);
            $this->selectedView = 'current';
        } else {
            $action->update($user, $this->editingPhaseId, $details);
        }

        unset($this->currentPhase);
        Flux::modal('fitness-phase-form')->close();
        Flux::toast(variant: 'success', text: __('Fitness phase saved.'));
    }

    public function confirmEnd(int $phaseId): void
    {
        $phase = $this->findPhase($phaseId, 'update');
        $this->resetValidation('endDate');
        $this->endingPhaseId = $phase->id;
        $this->endDate = $this->today;
        Flux::modal('end-fitness-phase')->show();
    }

    public function endPhase(ManageFitnessPhase $action): void
    {
        $user = $this->authorizeOwner();
        abort_if($this->endingPhaseId === null, 404);
        $this->findPhase($this->endingPhaseId);
        $values = $this->validate([
            'endDate' => ['bail', 'required', 'date_format:Y-m-d'],
        ], attributes: ['endDate' => __('End date')]);

        $action->end($user, $this->endingPhaseId, $values['endDate']);
        $this->managingPhaseId = null;
        unset($this->currentPhase, $this->currentGoals);
        $this->resetPage('phaseHistoryPage');
        Flux::modal('end-fitness-phase')->close();
        Flux::toast(variant: 'success', text: __('Fitness phase ended.'));
    }

    public function showPhase(int $phaseId): void
    {
        $phase = $this->findPhase($phaseId);
        abort_if($phase->isActive(), 404);
        $this->historicalPhaseId = $phase->id;
        $this->resetPage('historicalGoalsPage');
        Flux::modal('fitness-phase-history')->show();
    }

    public function manageGoals(int $phaseId): void
    {
        $phase = $this->findPhase($phaseId, 'update');
        $this->managingPhaseId = $phase->id;
        $this->resetValidation('goalAssociation');
        $this->resetPage('managedGoalsPage');
        $this->resetPage('availableGoalsPage');
        Flux::modal('fitness-phase-goals')->show();
    }

    public function closeGoals(): void
    {
        $this->authorizeOwner();
        $this->managingPhaseId = null;
    }

    public function closeHistory(): void
    {
        $this->authorizeOwner();
        $this->historicalPhaseId = null;
    }

    public function linkGoal(int $goalId, ManageFitnessPhase $action): void
    {
        $this->changeGoal($goalId, true, $action);
    }

    public function unlinkGoal(int $goalId, ManageFitnessPhase $action): void
    {
        $this->changeGoal($goalId, false, $action);
    }

    private function changeGoal(int $goalId, bool $linked, ManageFitnessPhase $action): void
    {
        $user = $this->authorizeOwner();
        abort_if($this->managingPhaseId === null, 404);
        $action->updateGoal($user, $this->managingPhaseId, $goalId, $linked);

        unset($this->currentGoals, $this->managedGoals, $this->availableGoals);
        $this->resetValidation('goalAssociation');
        $this->resetPage('phaseGoalsPage');
        $this->resetPage('managedGoalsPage');
        $this->resetPage('availableGoalsPage');
        Flux::toast(variant: 'success', text: $linked ? __('Goal linked to phase.') : __('Goal removed from phase.'));
    }

    private function associatedGoals(FitnessPhase $phase, string $pageName): Paginator
    {
        return $phase->goals()->where('goals.user_id', $this->authorizeOwner()->id)->fitness()
            ->latest('goals.id')->simplePaginate(6, pageName: $pageName);
    }

    private function findPhase(int $phaseId, string $ability = 'view'): FitnessPhase
    {
        $phase = $this->authorizeOwner()->fitnessPhases()->findOrFail($phaseId);
        Gate::authorize($ability, $phase);

        return $phase;
    }

    private function authorizeOwner(): User
    {
        Gate::authorize('viewAny', FitnessPhase::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
