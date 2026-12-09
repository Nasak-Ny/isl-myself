<?php

use App\Actions\ManageRecurringGoal;
use App\Actions\SaveFitnessGoal;
use App\Models\FitnessGoalTarget;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use App\Support\FitnessGoalMeasurement;
use App\Support\FitnessGoalProgress;
use App\Support\RecurringGoalCalendar;
use Carbon\CarbonImmutable;
use Flux\Flux;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Fitness goals')] class extends Component {
    use WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public bool $openShortcut = false;

    #[Locked]
    public string $statusFilter = 'active';

    #[Locked]
    public ?int $editingGoalId = null;

    #[Locked]
    public ?int $scheduleVersion = null;

    #[Locked]
    public ?string $goalTimezone = null;

    #[Locked]
    public ?int $historyGoalId = null;

    #[Locked]
    public string $formMeasurementSystem;

    public mixed $kind = 'custom';
    public mixed $title = null;
    public mixed $notes = null;
    public mixed $startDate = null;
    public mixed $targetDate = null;
    public mixed $frequency = 'once';
    public mixed $comparison = 'at_least';
    public mixed $targetValue = null;
    public mixed $targetUpperValue = null;

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', Goal::class);
        $user = Auth::user();
        $this->ownerId = $user->id;
        $this->formMeasurementSystem = $user->preferences->measurement_system;
        $this->startDate = $user->preferences->localDate()->toDateString();
        $this->openShortcut = request()->query('action') === 'create'
            && Gate::allows('create', Goal::class)
            && isset(app(FeatureRegistry::class)->visibleTo($user)[FeatureRegistry::FITNESS_GOALS]);
    }

    public function hydrate(): void
    {
        $this->authorizeOwner();
    }

    #[Computed]
    public function preferences(): UserPreference
    {
        return $this->authorizeOwner()->preferences;
    }

    #[Computed]
    public function goals(): Paginator
    {
        $now = $this->goalClock;

        return $this->authorizeOwner()->goals()->fitness()
            ->where('status', $this->statusFilter)
            ->withTargetOn($this->preferences->localDate()->toDateString())
            ->with([
                'scheduleWindows' => fn ($query) => $query->remainingAt($now)->oldest('starts_at')->oldest('id'),
                'periodCompletions' => fn ($query) => $query->where('period_start', '>=', $now->subDays(8)->toDateString()),
            ])
            ->latest('id')
            ->simplePaginate(8);
    }

    #[Computed]
    public function goalClock(): CarbonImmutable
    {
        return RecurringGoalCalendar::now();
    }

    #[Computed]
    public function analyticsVisible(): bool
    {
        return isset(app(FeatureRegistry::class)->visibleTo($this->authorizeOwner())[FeatureRegistry::BODY_PROGRESS]);
    }

    #[Computed]
    public function cardProgress(): array
    {
        if (! $this->analyticsVisible || ! in_array($this->statusFilter, ['active', 'paused'], true)) {
            return [];
        }

        return FitnessGoalProgress::currentFor($this->authorizeOwner(), $this->goals->items(), $this->preferences->localDate()->toDateString());
    }

    public function filter(string $status): void
    {
        $this->authorizeOwner();
        abort_unless(isset(Goal::STATUSES[$status]), 404);
        $this->statusFilter = $status;
        $this->resetErrorBag('lifecycle');
        $this->resetPage();
    }

    public function newGoal(): void
    {
        $user = $this->authorizeOwner();
        Gate::authorize('create', Goal::class);
        $this->openShortcut = false;

        $this->resetValidation();
        $this->reset('editingGoalId', 'kind', 'title', 'notes', 'targetDate', 'frequency', 'goalTimezone', 'scheduleVersion', 'comparison', 'targetValue', 'targetUpperValue');
        $this->startDate = $user->preferences->localDate()->toDateString();
        $this->formMeasurementSystem = $user->preferences->measurement_system;
        $this->openGoalForm();
    }

    public function edit(int $goalId): void
    {
        $user = $this->authorizeOwner();
        $goal = $user->goals()->fitness()->findOrFail($goalId);
        Gate::authorize('update', $goal);
        abort_unless($goal->isEditable(), 403);

        $this->resetValidation();
        $this->editingGoalId = $goal->id;
        $this->kind = $goal->kind;
        $this->title = $goal->title;
        $this->notes = $goal->notes;
        $this->startDate = $goal->start_date->toDateString();
        $this->targetDate = $goal->target_date?->toDateString();
        $this->goalTimezone = $goal->recurrence_timezone;
        $this->frequency = 'once';
        $this->scheduleVersion = null;
        if ($this->goalTimezone !== null) {
            $now = $this->goalClock;
            $windows = $goal->scheduleWindows()->remainingAt($now)->latest('starts_at')->latest('id')->get();
            $this->frequency = $windows->firstOrFail()->frequency;
            $this->scheduleVersion = (int) $windows->max('id');
        }
        $this->formMeasurementSystem = $units = $user->preferences->measurement_system;
        $target = $goal->targetOn(max($this->startDate, $user->preferences->localDate()->toDateString()));
        $this->comparison = $target?->comparison ?? 'at_least';
        $this->targetValue = $target === null ? null : FitnessGoalMeasurement::forDisplay($target->target_value, $goal->kind, $units);
        $this->targetUpperValue = $target?->target_upper_value === null ? null : FitnessGoalMeasurement::forDisplay($target->target_upper_value, $goal->kind, $units);
        $this->openGoalForm();
    }

    private function openGoalForm(): void
    {
        $this->editorBaseline = ['values' => [
            'kind' => $this->kind,
            'title' => $this->title,
            'notes' => $this->notes,
            'startDate' => $this->startDate,
            'targetDate' => $this->targetDate,
            ...($this->kind === 'custom' ? ['frequency' => $this->frequency] : []),
            ...($this->kind === 'custom' ? [] : ['comparison' => $this->comparison, 'targetValue' => $this->targetValue]),
            ...($this->kind !== 'custom' && $this->comparison === 'range' ? ['targetUpperValue' => $this->targetUpperValue] : []),
        ]];
        Flux::modal('goal-form')->show();
    }

    public function closeGoalForm(): void
    {
        $this->authorizeOwner();
        $this->editorBaseline = null;
        Flux::modal('goal-form')->close();
    }

    public function updatedKind(): void
    {
        if ($this->kind !== 'custom') {
            $this->frequency = 'once';
        }
    }

    public function save(SaveFitnessGoal $action): void
    {
        $user = $this->authorizeOwner();
        $goal = $this->editingGoalId === null ? null : $user->goals()->fitness()->findOrFail($this->editingGoalId);
        if ($goal === null) {
            Gate::authorize('create', Goal::class);
        } else {
            Gate::authorize('update', $goal);
        }

        $preferences = $user->load('preferences')->preferences;
        $today = $preferences->localDate()->toDateString();
        $frequencies = $this->kind === 'custom' ? array_keys(RecurringGoalCalendar::FREQUENCIES) : [];
        if ($goal?->recurrence_timezone === null) {
            $frequencies = $goal === null ? ['once', ...$frequencies] : ['once'];
        }

        $rules = [
            'title' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'kind' => ['required', 'string', Rule::in($goal === null ? array_keys(Goal::KINDS) : [$goal->kind])],
            'frequency' => ['required', 'string', Rule::in($frequencies)],
        ];

        if ($goal === null && $this->frequency === 'once') {
            $rules['startDate'] = ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.Goal::EARLIEST_DATE, 'before_or_equal:'.$today];
        }

        $details = $this->validate($rules, messages: [
            'startDate.before_or_equal' => __('The start date cannot be in the future.'),
        ], attributes: [
            'title' => __('Goal title'), 'notes' => __('Notes'), 'kind' => __('Goal type'), 'startDate' => __('Start date'), 'frequency' => __('Repeat'),
        ]);

        $frequency = $details['frequency'];
        $startDate = $goal?->start_date->toDateString() ?? ($details['startDate'] ?? $today);
        $deadline = $frequency !== 'once' ? null : $this->validate([
            'targetDate' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:'.$startDate],
        ], messages: [
            'targetDate.after_or_equal' => __('The target date must be on or after the start date.'),
        ], attributes: ['targetDate' => __('Target date')])['targetDate'];

        $kind = $details['kind'];
        if ($kind !== 'custom' && $preferences->measurement_system !== $this->formMeasurementSystem) {
            throw ValidationException::withMessages(['goal' => __('Your measurement units changed. Reload this page before saving.')]);
        }

        $action->execute($user, $goal?->id, $kind, $startDate, [
            'title' => trim($details['title']),
            'notes' => filled($details['notes']) ? trim($details['notes']) : null,
            'target_date' => filled($deadline) ? $deadline : null,
        ], $kind === 'custom' ? null : $this->validatedTarget($kind), $today, $frequency, $this->scheduleVersion);

        if ($goal === null) {
            $this->filter('active');
        }

        $this->closeGoalForm();
        Flux::toast(variant: 'success', text: __('Goal saved.'));
    }

    public function changeStatus(int $goalId, string $status, SaveFitnessGoal $action): void
    {
        $action->transition($this->authorizeOwner(), $goalId, $status);
        $this->resetErrorBag('lifecycle');
        $this->resetPage();
        Flux::toast(variant: 'success', text: __('Goal status updated.'));
    }

    public function checkIn(int $goalId, int $windowId, string $periodStart, int $revision, bool $complete, ManageRecurringGoal $action): void
    {
        $action->checkIn($this->authorizeOwner(), $goalId, $windowId, $periodStart, $revision, $complete);
        $this->resetErrorBag('checkIn');
        Flux::toast(variant: 'success', text: $complete ? __('Period marked done.') : __('Period completion undone.'));
    }

    public function showHistory(int $goalId): void
    {
        $this->readHistoryGoal($goalId);
        $this->historyGoalId = $goalId;
        $this->resetPage('historyPage');
        Flux::modal('goal-target-history')->show();
    }

    #[Computed]
    public function historyGoal(): ?Goal
    {
        return $this->historyGoalId === null ? null : $this->readHistoryGoal($this->historyGoalId);
    }

    #[Computed]
    public function targetHistory(): ?Paginator
    {
        $goal = $this->historyGoal;

        return $goal?->recurrence_timezone === null ? $goal?->targets()->latest('effective_from')->latest('id')->simplePaginate(8, pageName: 'historyPage') : null;
    }

    #[Computed]
    public function completionHistory(): ?Paginator
    {
        $goal = $this->historyGoal;

        return $goal?->recurrence_timezone === null ? null : RecurringGoalCalendar::history($goal);
    }

    private function authorizeOwner(): User
    {
        Gate::authorize('viewAny', Goal::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }

    private function readHistoryGoal(int $goalId): Goal
    {
        $goal = $this->authorizeOwner()->goals()->fitness()->findOrFail($goalId);
        Gate::authorize('view', $goal);
        abort_if($goal->kind === 'custom' && $goal->recurrence_timezone === null, 404);

        return $goal;
    }

    /** @return array{comparison: string, target_value: string, target_upper_value: ?string} */
    private function validatedTarget(string $kind): array
    {
        $units = $this->formMeasurementSystem;
        $decimalPlaces = $units === 'imperial' ? 3 : 2;
        $numberRules = ['bail', 'required', 'numeric', 'decimal:0,'.$decimalPlaces];
        $values = $this->validate([
            'comparison' => ['required', 'string', Rule::in(array_keys(FitnessGoalTarget::COMPARISONS))],
            'targetValue' => $numberRules,
            'targetUpperValue' => $this->comparison === 'range' ? $numberRules : ['exclude'],
        ], attributes: [
            'comparison' => __('Target condition'),
            'targetValue' => $this->comparison === 'range' ? __('Lower target') : __('Target value'),
            'targetUpperValue' => __('Upper target'),
        ]);

        $value = FitnessGoalMeasurement::forStorage((string) $values['targetValue'], $kind, $units, 'targetValue');
        $upper = $values['comparison'] === 'range'
            ? FitnessGoalMeasurement::forStorage((string) $values['targetUpperValue'], $kind, $units, 'targetUpperValue')
            : null;

        if ($upper !== null && $upper <= $value) {
            throw ValidationException::withMessages(['targetUpperValue' => __('The upper target must be greater than the lower target at saved precision.')]);
        }

        return ['comparison' => $values['comparison'], 'target_value' => $value, 'target_upper_value' => $upper];
    }
}; ?>

@use('App\Support\DateDisplay')

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8" @if ($openShortcut) wire:init="newGoal" @endif>
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Fitness goals') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <section aria-labelledby="fitness-goals-heading" class="flex min-w-0 flex-col gap-4 rounded-3xl border border-emerald-100 bg-emerald-50 p-6 sm:flex-row sm:items-center sm:gap-6 sm:p-9 dark:border-emerald-400/15 dark:bg-[#123427]">
        <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white text-emerald-700 sm:size-14 dark:bg-white/10 dark:text-emerald-200">
            <flux:icon.flag class="size-6" aria-hidden="true" />
        </div>

        <div class="min-w-0 flex-1">
            <h1 id="fitness-goals-heading" class="text-3xl leading-tight font-semibold wrap-anywhere text-emerald-950 sm:text-4xl dark:text-white">{{ __('Fitness goals') }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-emerald-900 sm:text-base dark:text-emerald-50/90">{{ __('Set private fitness goals and keep a history of how your targets change.') }}</p>
        </div>

        <flux:button wire:click="newGoal" variant="primary" icon="plus" class="self-start sm:self-center">{{ __('Create goal') }}</flux:button>
    </section>

    <div role="group" aria-label="{{ __('Filter goals by status') }}" class="flex flex-wrap gap-2">
        @foreach (Goal::STATUSES as $status => $label)
            <flux:button
                size="sm"
                :variant="$statusFilter === $status ? 'filled' : 'ghost'"
                :aria-pressed="$statusFilter === $status ? 'true' : 'false'"
                wire:click="filter('{{ $status }}')"
            >{{ __($label) }}</flux:button>
        @endforeach
    </div>

    <flux:error name="lifecycle" />
    <flux:error name="checkIn" />

    <div class="grid min-w-0 gap-4 lg:grid-cols-2">
        @forelse ($this->goals as $goal)
            @include('fitness.goal-card', [
                'goal' => $goal, 'units' => $this->preferences->measurement_system,
                'analyticsVisible' => $this->analyticsVisible, 'progress' => $this->cardProgress[$goal->id] ?? null,
                'goalClock' => $this->goalClock,
            ])
        @empty
            <flux:card class="flex flex-col items-start gap-2 lg:col-span-2">
                <flux:heading level="2">{{ __('No goals with this status') }}</flux:heading>
                <flux:text>{{ __('New goals appear under Active. Use the filters to see goals with another status.') }}</flux:text>
            </flux:card>
        @endforelse
    </div>

    {{ $this->goals->links(data: ['scrollTo' => false]) }}

    <div x-data="workoutDraftGuard('closeGoalForm', ['targetValue', 'targetUpperValue'])"
        x-on:close.capture="handleEditorClose($event)" x-on:livewire:navigate.window="guardNavigation($event)" x-on:beforeunload.window="guardUnload($event)">
        <flux:modal name="goal-form" :closable="false" :dismissible="false" :escapable="false" data-draft-modal
            x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'goal-form-heading')"
            x-on:keydown.escape.stop.prevent="if (!closing) confirmation ? continueEditing() : requestDiscard()"
            class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6">
            @if ($editorBaseline !== null)
                <div wire:ignore.self x-bind:hidden="confirmation !== null">
                    @include('fitness.goal-form')
                </div>
                @include('fitness.workout-draft-confirmation', ['confirmationId' => 'discard-goal'])
            @endif
        </flux:modal>
    </div>

    <flux:modal name="goal-target-history" class="w-[calc(100%-2rem)] min-w-0 max-w-xl p-4 sm:p-6"
        x-init="$el.querySelector('dialog').setAttribute('aria-labelledby', 'goal-history-heading')">
        <flux:heading size="lg" level="2" id="goal-history-heading">{{ $this->historyGoal?->recurrence_timezone === null ? __('Target history') : __('Completion history') }}</flux:heading>
        @if ($this->historyGoal)
            <flux:text class="mt-1 wrap-anywhere">{{ $this->historyGoal->title }}</flux:text>
            @if ($this->historyGoal->recurrence_timezone !== null)
                @include('fitness.goal-completion-history', ['goal' => $this->historyGoal, 'history' => $this->completionHistory])
            @else
                <ul class="mt-4 divide-y divide-zinc-200 dark:divide-white/10">
                    @foreach ($this->targetHistory as $target)
                        <li wire:key="target-{{ $target->id }}" class="flex flex-wrap items-baseline justify-between gap-2 py-3">
                            <span class="text-sm font-medium">{{ FitnessGoalMeasurement::describe($target, $this->historyGoal->kind, $this->preferences->measurement_system) }}</span>
                            <flux:text>{{ __('Effective :date', ['date' => DateDisplay::general($target->effective_from)]) }}</flux:text>
                        </li>
                    @endforeach
                </ul>
                {{ $this->targetHistory->links(data: ['scrollTo' => false]) }}
            @endif
        @endif
    </flux:modal>
</div>
