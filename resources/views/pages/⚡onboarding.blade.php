<?php

use App\Actions\SaveBodyMeasurement;
use App\Actions\SaveFitnessGoal;
use App\Models\BodyMeasurement;
use App\Models\Goal;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\FitnessGoalMeasurement;
use App\Support\OnboardingStep;
use App\Support\PersonalSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::onboarding'), Title('Set up your account')] class extends Component {
    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $step = User::FIRST_ONBOARDING_STEP;

    public ?string $display_name = null;
    public ?string $date_of_birth = null;
    public ?string $gender = null;
    public string $timezone = '';
    public string $measurement_system = '';
    public string $time_format = '';
    public array $moduleSelections = [];
    public mixed $title = null;
    public mixed $kind = 'custom';
    public mixed $comparison = 'at_least';
    public mixed $targetValue = null;
    public mixed $targetUpperValue = null;
    public array $values = [];

    #[Locked]
    public string $formMeasurementSystem = '';

    #[Locked]
    public ?string $measurementDate = null;

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        Gate::authorize('manage-personal-settings');
        $user = Auth::user();
        abort_unless($user->hasAcknowledgedEligibility(), 403);
        $this->ownerId = $user->id;

        if ($user->hasCompletedOnboarding()) {
            $this->redirectRoute('dashboard');

            return;
        }

        $this->loadStep($user);
    }

    public function hydrate(): void
    {
        $this->authorizeOwner();
    }

    public function continueSetup(SaveFitnessGoal $goals, SaveBodyMeasurement $measurements): void
    {
        $this->applyStepChange(function (User $user) use ($goals, $measurements): void {
            $step = OnboardingStep::from($this->step);
            switch ($step) {
                case OnboardingStep::Profile:
                    PersonalSettings::saveProfile($user, $this->validate(PersonalSettings::profileRules($user)));
                    break;
                case OnboardingStep::Preferences:
                    $user->preferences()->updateOrCreate([], $this->validate(PersonalSettings::preferenceRules()));
                    break;
                case OnboardingStep::Modules:
                    $this->saveModules($user);
                    break;
                case OnboardingStep::Goal:
                    $this->saveGoal($user, $goals);
                    break;
                case OnboardingStep::Measurements:
                    $this->saveMeasurements($user, $measurements);
                    break;
                case OnboardingStep::Welcome:
                    break;
                case OnboardingStep::Summary:
                    abort(403);
            }

            $this->move($user, $step, 1);
        });
    }

    public function back(): void
    {
        $this->applyStepChange(function (User $user): void {
            $this->move($user, OnboardingStep::from($this->step), -1);
        });
    }

    public function skipStep(): void
    {
        $this->applyStepChange(function (User $user): void {
            abort_if(in_array($this->step, [User::FIRST_ONBOARDING_STEP, User::FINAL_ONBOARDING_STEP], true), 403);
            $this->move($user, OnboardingStep::from($this->step), 1);
        });
    }

    public function skipSetup(): void
    {
        $this->applyStepChange($this->finishSetup(...));
    }

    public function complete(): void
    {
        $this->applyStepChange(function (User $user): void {
            abort_unless($this->step === User::FINAL_ONBOARDING_STEP, 403);
            $this->finishSetup($user);
        });
    }

    #[Computed]
    public function progress(): array
    {
        $user = $this->authorizeOwner();
        $flow = OnboardingStep::flowFor($user);

        $position = array_search(OnboardingStep::from($this->step), $flow, true);

        return ['position' => $position + 1, 'total' => count($flow)];
    }

    #[Computed]
    public function moduleOptions(): array
    {
        return array_filter(app(FeatureRegistry::class)->all(), fn (array $feature): bool => $feature['available']);
    }

    #[Computed]
    public function visibleModules(): array
    {
        return app(FeatureRegistry::class)->visibleTo($this->authorizeOwner());
    }

    #[Computed]
    public function initialGoal(): ?Goal
    {
        $user = $this->authorizeOwner();
        if (! isset($this->visibleModules[FeatureRegistry::FITNESS_GOALS])) {
            return null;
        }

        return $user->goals()->fitness()->withTargetOn($user->preferences->localDate()->toDateString())->oldest('id')->first();
    }

    #[Computed]
    public function baseline(): ?BodyMeasurement
    {
        if (! isset($this->visibleModules[FeatureRegistry::BODY_PROGRESS])) {
            return null;
        }

        return $this->authorizeOwner()->bodyMeasurements()->recent()->first();
    }

    private function finishSetup(User $user): void
    {
        $user->onboarding_step = User::FINAL_ONBOARDING_STEP;
        $user->onboarding_completed_at = now();
    }

    private function authorizeOwner(): User
    {
        Gate::authorize('manage-personal-settings');
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId && $user->hasAcknowledgedEligibility(), 403);

        return $user;
    }

    private function move(User $user, OnboardingStep $step, int $direction): void
    {
        $flow = OnboardingStep::flowFor($user);
        $position = array_search($step, $flow, true);
        abort_unless($position !== false && isset($flow[$position + $direction]), 403);

        $user->onboarding_step = $flow[$position + $direction]->value;
    }

    private function saveModules(User $user): void
    {
        $keys = implode(',', array_keys($this->moduleOptions));
        $validated = $this->validate([
            'moduleSelections' => ['present', 'array:'.$keys],
            'moduleSelections.*' => ['required', 'boolean:strict'],
        ], attributes: ['moduleSelections' => __('My Modules'), 'moduleSelections.*' => __('Module visibility')]);

        $registry = app(FeatureRegistry::class);
        foreach ($validated['moduleSelections'] as $key => $enabled) {
            if ($enabled !== ($this->editorBaseline['values']['moduleSelections.'.$key] ?? null)) {
                $registry->setVisibility($user, $key, $enabled);
            }
        }
    }

    private function saveGoal(User $user, SaveFitnessGoal $goals): void
    {
        if ($user->goals()->fitness()->exists()) {
            return;
        }

        $validated = $this->validate([
            'title' => Goal::titleRules(),
            'kind' => ['required', 'string', Rule::in(array_keys(Goal::KINDS))],
        ], attributes: ['title' => __('Goal title'), 'kind' => __('Goal type')]);
        $kind = $validated['kind'];
        $target = $kind === 'custom' ? null : FitnessGoalMeasurement::validateTarget(
            $kind, $this->formMeasurementSystem, $this->comparison, $this->targetValue, $this->targetUpperValue,
        );
        $goals->createDuringOnboarding($user, $kind, trim($validated['title']), $this->formMeasurementSystem, $target);
    }

    private function saveMeasurements(User $user, SaveBodyMeasurement $measurements): void
    {
        if ($user->bodyMeasurements()->exists()) {
            return;
        }

        $fields = BodyMeasurement::GROUPS['primary'];
        $keys = implode(',', array_keys($fields));
        $rules = [
            'measurementDate' => BodyMeasurement::dateRules(),
            'values' => ['required', 'array:'.$keys, 'required_array_keys:'.$keys],
        ];
        $attributes = ['measurementDate' => __('Measurement date'), 'values' => __('Measurements')];
        foreach ($fields as $field => $label) {
            $rules['values.'.$field] = BodyMeasurement::valueRules($field, $this->formMeasurementSystem);
            $attributes['values.'.$field] = __($label);
        }
        $validated = $this->validate($rules, attributes: $attributes);
        $values = array_map(fn (mixed $value): ?string => filled($value) ? (string) $value : null, $validated['values']);
        $measurements->createDuringOnboarding($user, $validated['measurementDate'], $this->formMeasurementSystem, $values);
    }

    /** @param \Closure(User): void $update */
    private function applyStepChange(\Closure $update): void
    {
        $this->authorizeOwner();

        DB::transaction(function () use ($update): void {
            $user = User::query()->lockForUpdate()->findOrFail(Auth::id());
            Gate::forUser($user)->authorize('manage-personal-settings');
            abort_unless($user->hasAcknowledgedEligibility(), 403);

            if ($user->hasCompletedOnboarding()) {
                $this->redirectRoute('dashboard');

                return;
            }

            if ($this->step !== OnboardingStep::currentFor($user)->value) {
                $this->loadStep($user);

                return;
            }

            $update($user);
            $user->save();

            if ($user->hasCompletedOnboarding()) {
                $this->redirectRoute('dashboard');

                return;
            }

            $this->loadStep($user);
        }, attempts: 3);
    }

    private function loadStep(User $user): void
    {
        $step = OnboardingStep::currentFor($user);
        $this->step = $step->value;
        $this->editorBaseline = null;
        $this->resetValidation();
        $this->reset([
            'display_name', 'date_of_birth', 'gender', 'timezone', 'measurement_system', 'time_format',
            'moduleSelections', 'title', 'kind', 'comparison', 'targetValue', 'targetUpperValue',
            'values', 'formMeasurementSystem', 'measurementDate',
        ]);

        if ($step === OnboardingStep::Profile) {
            $this->display_name = $user->profile?->display_name;
            $this->date_of_birth = $user->profile?->date_of_birth?->toDateString();
            $this->gender = $user->profile?->gender;
            $this->editorBaseline = ['values' => $this->only(['display_name', 'date_of_birth', 'gender'])];
        } elseif ($step === OnboardingStep::Preferences) {
            $this->timezone = $user->preferences->timezone;
            $this->measurement_system = $user->preferences->measurement_system;
            $this->time_format = $user->preferences->time_format;
            $this->editorBaseline = ['values' => $this->only(['timezone', 'measurement_system', 'time_format'])];
        } elseif ($step === OnboardingStep::Modules) {
            $selected = app(FeatureRegistry::class)->selectedFor($user);
            $baseline = [];
            foreach (array_keys($this->moduleOptions) as $key) {
                $baseline['moduleSelections.'.$key] = $this->moduleSelections[$key] = isset($selected[$key]);
            }
            $this->editorBaseline = ['values' => $baseline];
        } elseif ($step === OnboardingStep::Goal && ! $user->goals()->fitness()->exists()) {
            $this->formMeasurementSystem = $user->preferences->measurement_system;
            $this->editorBaseline = ['values' => $this->only(['title', 'kind', 'comparison', 'targetValue', 'targetUpperValue'])];
        } elseif ($step === OnboardingStep::Measurements && ! $user->bodyMeasurements()->exists()) {
            $this->formMeasurementSystem = $user->preferences->measurement_system;
            $this->measurementDate = $user->preferences->localDate()->toDateString();
            $this->values = array_fill_keys(array_keys(BodyMeasurement::GROUPS['primary']), null);
            $this->editorBaseline = ['values' => ['values.weight_kg' => null, 'values.waist_cm' => null]];
        }

        unset($this->progress, $this->visibleModules, $this->initialGoal, $this->baseline);
    }
}; ?>

@use('App\Support\DateDisplay')
@use('App\Support\FitnessMeasurementUnits')

<section class="min-w-0 space-y-6" x-data="workoutDraftGuard(null, ['targetValue', 'targetUpperValue', 'values.weight_kg', 'values.waist_cm'], { inline: true })"
    x-on:submit.window="guardLanguageSwitch($event)">
    <div x-bind:hidden="confirmation !== null" class="space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:text aria-live="polite">{{ __('Step :step of :total', ['step' => $this->progress['position'], 'total' => $this->progress['total']]) }}</flux:text>
            <x-language-switcher />
        </div>
        <div role="progressbar" aria-label="{{ __('Setup progress') }}" aria-valuemin="1"
            aria-valuemax="{{ $this->progress['total'] }}" aria-valuenow="{{ $this->progress['position'] }}" class="flex gap-2">
            @for ($position = 1; $position <= $this->progress['total']; $position++)
                <span @class(['h-1.5 flex-1 rounded-full', 'bg-zinc-800 dark:bg-zinc-100' => $position <= $this->progress['position'], 'bg-zinc-200 dark:bg-zinc-700' => $position > $this->progress['position']])></span>
            @endfor
        </div>
    </div>

    @if ($step !== OnboardingStep::Summary->value)
        <div data-draft-editor wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-6">
            <form wire:submit="continueSetup" wire:key="onboarding-form-{{ $step }}" class="space-y-6">
                @switch($step)
                    @case(OnboardingStep::Welcome->value)
                        <div class="space-y-3">
                            <flux:heading size="xl" level="1">{{ __('Welcome to ISL MYself') }}</flux:heading>
                            <flux:text>{{ __('I Sror Lanh Myself means I Love Myself.') }}</flux:text>
                            <flux:text>{{ __('This is your private space to organize the parts of life that matter to you. Start by choosing how the app should feel for you.') }}</flux:text>
                        </div>
                        @break
                    @case(OnboardingStep::Profile->value)
                        <div class="space-y-2">
                            <flux:heading size="xl" level="1">{{ __('Personal profile') }}</flux:heading>
                            <flux:text>{{ __('These details are private. You can leave any field blank.') }}</flux:text>
                        </div>
                        @include('partials.personal-profile-fields')
                        @break
                    @case(OnboardingStep::Preferences->value)
                        <flux:heading size="xl" level="1">{{ __('Preferences') }}</flux:heading>
                        @include('partials.personal-preference-fields')
                        @break
                    @case(OnboardingStep::Modules->value)
                        @include('partials.onboarding-module-selection')
                        @break
                    @case(OnboardingStep::Goal->value)
                        <div class="space-y-2">
                            <flux:heading size="xl" level="1">{{ __('Set an initial fitness goal') }}</flux:heading>
                            <flux:text>{{ __('You can skip this step and set a goal later.') }}</flux:text>
                        </div>
                        @if ($this->initialGoal !== null)
                            <flux:callout icon="check-circle">
                                <flux:callout.heading>{{ __('Your existing goal is saved.') }}</flux:callout.heading>
                                <flux:callout.text class="wrap-anywhere">{{ $this->initialGoal->title }}</flux:callout.text>
                            </flux:callout>
                        @else
                            <flux:error name="goal" />
                            <flux:input wire:model="title" :label="__('Goal title')" maxlength="120" />
                            <flux:select wire:model.live="kind" :label="__('Goal type')">
                                @foreach (Goal::KINDS as $value => $label)
                                    <flux:select.option :$value>{{ __($label) }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            @if (is_string($kind) && $kind !== 'custom' && isset(Goal::KINDS[$kind]))
                                @include('fitness.goal-target-fields')
                            @endif
                        @endif
                        @break
                    @case(OnboardingStep::Measurements->value)
                        <div class="space-y-2">
                            <flux:heading size="xl" level="1">{{ __('Record baseline measurements') }}</flux:heading>
                            <flux:text>{{ __('You can enter your weight, waist measurement, or both. You can also skip this step.') }}</flux:text>
                        </div>
                        @if ($this->baseline !== null)
                            <flux:callout icon="check-circle">
                                <flux:callout.heading>{{ __('Your existing measurements are saved.') }}</flux:callout.heading>
                                <flux:callout.text>{{ __('Measurement date: :date', ['date' => DateDisplay::general($this->baseline->measurement_date)]) }}</flux:callout.text>
                            </flux:callout>
                        @else
                            <flux:text>{{ __('Measurement date: :date', ['date' => DateDisplay::general(\Carbon\CarbonImmutable::parse($measurementDate))]) }}</flux:text>
                            <flux:error name="measurementDate" />
                            <flux:error name="record" />
                            <flux:error name="values" />
                            @include('fitness.body-measurement-inputs', ['fields' => BodyMeasurement::GROUPS['primary'], 'formSystem' => $formMeasurementSystem])
                        @endif
                        @break
                @endswitch

                <div class="flex flex-wrap items-center gap-2">
                    @if ($step !== OnboardingStep::Welcome->value)
                        <flux:button type="button" wire:click="back" wire:loading.attr="disabled">{{ __('Back') }}</flux:button>
                        <flux:button type="button" variant="ghost" wire:click="skipStep" wire:loading.attr="disabled">{{ __('Skip this step') }}</flux:button>
                    @endif
                    <flux:button variant="primary" type="submit">{{ $step === OnboardingStep::Welcome->value ? __('Begin setup') : __('Continue') }}</flux:button>
                </div>
            </form>

            <flux:button type="button" variant="ghost" wire:click="skipSetup" wire:loading.attr="disabled">{{ __('Skip setup') }}</flux:button>
        </div>
        @include('fitness.workout-draft-confirmation', [
            'confirmationId' => 'discard-onboarding-changes',
            'confirmationMessage' => __('Switching languages will discard your unsaved choices.'),
        ])
    @else
        @php($user = auth()->user()->load(['profile', 'preferences']))

        <div wire:key="onboarding-completion" class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="xl" level="1">{{ __('Welcome, :name', ['name' => $user->displayName()]) }}</flux:heading>
                <flux:text>{{ __('You can change your preferences and modules later in Settings.') }}</flux:text>
            </div>

            <dl class="grid gap-4 rounded-lg border border-zinc-200 p-4 sm:grid-cols-2 dark:border-zinc-700">
                <div>
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Language') }}</dt>
                    <dd>{{ config('app.supported_locales')[app()->getLocale()] }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Timezone') }}</dt>
                    <dd class="break-words">{{ $user->preferences->timezone }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Measurement system') }}</dt>
                    <dd>{{ $user->preferences->measurement_system === 'imperial' ? __('Imperial (lb, ft, in, mi)') : __('Metric (kg, cm, km)') }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-zinc-600 dark:text-zinc-400">{{ __('Time format') }}</dt>
                    <dd>{{ $user->preferences->time_format === '24h' ? __('24-hour (18:30)') : __('12-hour (6:30 PM)') }}</dd>
                </div>
            </dl>

            @include('partials.onboarding-saved-selections')

            <div class="flex flex-wrap gap-2">
                <flux:button type="button" wire:click="back" wire:loading.attr="disabled">{{ __('Back') }}</flux:button>
                <flux:button type="button" variant="primary" wire:click="complete" wire:loading.attr="disabled">{{ __('Get started') }}</flux:button>
            </div>
        </div>
    @endif
</section>
