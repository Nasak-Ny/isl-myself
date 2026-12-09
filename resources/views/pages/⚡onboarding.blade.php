<?php

use App\Models\User;
use App\Support\PersonalSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::onboarding'), Title('Set up your account')] class extends Component {
    private const PROFILE_STEP = 2;

    private const PREFERENCES_STEP = 3;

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

    #[Locked]
    public ?array $editorBaseline = null;

    public function mount(): void
    {
        Gate::authorize('manage-personal-settings');
        $user = Auth::user();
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

    public function continueSetup(): void
    {
        $this->applyStepChange(function (User $user): void {
            abort_unless($this->step < User::FINAL_ONBOARDING_STEP, 403);

            if ($this->step === self::PROFILE_STEP) {
                PersonalSettings::saveProfile($user, $this->validate(PersonalSettings::profileRules($user)));
            } elseif ($this->step === self::PREFERENCES_STEP) {
                $user->preferences()->updateOrCreate([], $this->validate(PersonalSettings::preferenceRules()));
            }

            $user->onboarding_step = $this->step + 1;
        });
    }

    public function back(): void
    {
        $this->applyStepChange(function (User $user): void {
            abort_unless($this->step > User::FIRST_ONBOARDING_STEP, 403);

            $user->onboarding_step = $this->step - 1;
        });
    }

    public function skipStep(): void
    {
        $this->applyStepChange(function (User $user): void {
            abort_unless(in_array($this->step, [self::PROFILE_STEP, self::PREFERENCES_STEP], true), 403);

            $user->onboarding_step = $this->step + 1;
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

    private function finishSetup(User $user): void
    {
        $user->onboarding_step = User::FINAL_ONBOARDING_STEP;
        $user->onboarding_completed_at = now();
    }

    private function authorizeOwner(): void
    {
        Gate::authorize('manage-personal-settings');
        abort_unless(Auth::id() === $this->ownerId, 403);
    }

    /** @param \Closure(User): void $update */
    private function applyStepChange(\Closure $update): void
    {
        $this->authorizeOwner();

        DB::transaction(function () use ($update): void {
            $user = User::query()->lockForUpdate()->findOrFail(Auth::id());
            Gate::forUser($user)->authorize('manage-personal-settings');

            if ($user->hasCompletedOnboarding()) {
                $this->redirectRoute('dashboard');

                return;
            }

            if ($this->step !== $user->currentOnboardingStep()) {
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
        });
    }

    private function loadStep(User $user): void
    {
        $this->step = $user->currentOnboardingStep();
        $this->editorBaseline = null;
        $this->resetValidation();
        $this->reset(['display_name', 'date_of_birth', 'gender', 'timezone', 'measurement_system', 'time_format']);

        if ($this->step === self::PROFILE_STEP) {
            $this->display_name = $user->profile?->display_name;
            $this->date_of_birth = $user->profile?->date_of_birth?->toDateString();
            $this->gender = $user->profile?->gender;
        } elseif ($this->step === self::PREFERENCES_STEP) {
            $this->timezone = $user->preferences->timezone;
            $this->measurement_system = $user->preferences->measurement_system;
            $this->time_format = $user->preferences->time_format;
            $this->editorBaseline = ['values' => $this->only(['timezone', 'measurement_system', 'time_format'])];
        }
    }
}; ?>

<section class="min-w-0 space-y-6" x-data="workoutDraftGuard(null, [], { inline: true })"
    x-on:submit.window="guardLanguageSwitch($event)">
    <div class="space-y-2">
        <flux:text>{{ __('Step :step of :total', ['step' => $step, 'total' => 4]) }}</flux:text>
        <div
            role="progressbar"
            aria-label="{{ __('Setup progress') }}"
            aria-valuemin="0"
            aria-valuemax="4"
            aria-valuenow="{{ $step }}"
            class="grid grid-cols-4 gap-2"
        >
            @for ($position = 1; $position <= 4; $position++)
                <span @class(['h-1.5 rounded-full', 'bg-zinc-800 dark:bg-zinc-100' => $position <= $step, 'bg-zinc-200 dark:bg-zinc-700' => $position > $step])></span>
            @endfor
        </div>
    </div>

    @if ($step < 4)
        <div data-draft-editor wire:ignore.self x-bind:hidden="confirmation !== null" class="space-y-6">
            @if ($step === 3)
                <div class="space-y-2">
                    <flux:heading size="xl" level="1">{{ __('Preferences') }}</flux:heading>
                    <x-language-switcher />
                </div>
            @endif

            <form wire:submit="continueSetup" wire:key="onboarding-form-{{ $step }}" class="space-y-6">
                @switch($step)
                    @case(1)
                        <div class="space-y-3">
                            <flux:heading size="xl" level="1">{{ __('Welcome to ISL MYself') }}</flux:heading>
                            <flux:text>{{ __('I Sror Lanh Myself means I Love Myself.') }}</flux:text>
                            <flux:text>{{ __('This is your private space to organize the parts of life that matter to you. Start by choosing how the app should feel for you.') }}</flux:text>
                        </div>
                        @break
                    @case(2)
                        <div class="space-y-2">
                            <flux:heading size="xl" level="1">{{ __('Personal profile') }}</flux:heading>
                            <flux:text>{{ __('These details are private. You can leave any field blank.') }}</flux:text>
                        </div>
                        @include('partials.personal-profile-fields')
                        @break
                    @case(3)
                        @include('partials.personal-preference-fields')
                        @break
                @endswitch

                <div class="flex flex-wrap items-center gap-2">
                    @if ($step > 1)
                        <flux:button type="button" wire:click="back" wire:loading.attr="disabled">{{ __('Back') }}</flux:button>
                        <flux:button type="button" variant="ghost" wire:click="skipStep" wire:loading.attr="disabled">{{ __('Skip this step') }}</flux:button>
                    @endif
                    <flux:button variant="primary" type="submit">{{ $step === 1 ? __('Begin setup') : __('Continue') }}</flux:button>
                </div>
            </form>

            <flux:button type="button" variant="ghost" wire:click="skipSetup" wire:loading.attr="disabled">{{ __('Skip setup') }}</flux:button>
        </div>
        @include('fitness.workout-draft-confirmation', [
            'confirmationId' => 'discard-onboarding-preferences',
            'confirmationMessage' => __('Switching languages will discard your unsaved choices.'),
        ])
    @else
        @php($user = auth()->user()->load(['profile', 'preferences']))

        <div wire:key="onboarding-completion" class="space-y-6">
            <div class="space-y-2">
                <flux:heading size="xl" level="1">{{ __('Welcome, :name', ['name' => $user->displayName()]) }}</flux:heading>
                <flux:text>{{ __('You can change these choices later in Settings.') }}</flux:text>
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

            <div class="flex flex-wrap gap-2">
                <flux:button type="button" wire:click="back" wire:loading.attr="disabled">{{ __('Back') }}</flux:button>
                <flux:button type="button" variant="primary" wire:click="complete" wire:loading.attr="disabled">{{ __('Get started') }}</flux:button>
            </div>
        </div>
    @endif
</section>
