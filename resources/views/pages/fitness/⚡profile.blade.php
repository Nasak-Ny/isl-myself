<?php

use App\Models\FitnessProfile;
use App\Support\FitnessHeight;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Fitness profile')] class extends Component {
    #[Locked]
    public int $ownerId;

    #[Locked]
    public string $measurementSystem;

    public mixed $heightCm = null;

    public mixed $heightFeet = null;

    public mixed $heightInches = null;

    public mixed $trainingExperience = null;

    public mixed $activityLevel = null;

    public mixed $trainingEnvironment = null;

    public function mount(): void
    {
        Gate::authorize('access-fitness');

        $user = Auth::user();
        $this->ownerId = $user->id;
        $this->measurementSystem = $user->preferences->measurement_system;
        $profile = $user->fitnessProfile;

        $this->trainingExperience = $profile?->training_experience;
        $this->activityLevel = $profile?->activity_level;
        $this->trainingEnvironment = $profile?->training_environment;

        if ($profile?->height_cm !== null) {
            if ($this->measurementSystem === 'imperial') {
                $height = FitnessHeight::toImperial($profile->height_cm);
                $this->heightFeet = $height['feet'];
                $this->heightInches = $height['inches'];
            } else {
                $this->heightCm = $profile->height_cm;
            }
        }
    }

    public function hydrate(): void
    {
        $this->authorizeOwner();
    }

    public function save(): void
    {
        $this->authorizeOwner();

        $user = Auth::user();

        if ($user->load('preferences')->preferences->measurement_system !== $this->measurementSystem) {
            $this->addError('measurementSystem', __('Your measurement units changed. Reload this page before saving.'));

            return;
        }

        $heightRules = $this->measurementSystem === 'imperial'
            ? [
                'heightFeet' => ['bail', 'nullable', 'integer', 'between:0,9'],
                'heightInches' => ['bail', 'nullable', 'numeric', 'decimal:0,3', 'between:0,11.999'],
            ]
            : [
                'heightCm' => ['bail', 'nullable', 'numeric', 'decimal:0,2', 'between:'.FitnessHeight::MIN_CM.','.FitnessHeight::MAX_CM],
            ];

        $validated = $this->validate([
            ...$heightRules,
            'trainingExperience' => ['nullable', 'string', Rule::in(array_keys(FitnessProfile::TRAINING_EXPERIENCES))],
            'activityLevel' => ['nullable', 'string', Rule::in(array_keys(FitnessProfile::ACTIVITY_LEVELS))],
            'trainingEnvironment' => ['nullable', 'string', Rule::in(array_keys(FitnessProfile::TRAINING_ENVIRONMENTS))],
        ], attributes: [
            'heightCm' => __('Height (cm)'),
            'heightFeet' => __('Feet'),
            'heightInches' => __('Inches'),
            'trainingExperience' => __('Training experience'),
            'activityLevel' => __('Activity level'),
            'trainingEnvironment' => __('Training environment'),
        ]);
        $values = array_map(fn (mixed $value): mixed => blank($value) ? null : $value, $validated);

        $attributes = [
            'height_cm' => $this->heightForStorage($values),
            'training_experience' => $values['trainingExperience'],
            'activity_level' => $values['activityLevel'],
            'training_environment' => $values['trainingEnvironment'],
        ];

        if (array_filter($attributes, fn (?string $value): bool => $value !== null) === []) {
            $user->fitnessProfile()->update($attributes);
        } else {
            $user->fitnessProfile()->upsert([$attributes], ['user_id'], array_keys($attributes));
        }

        $user->unsetRelation('fitnessProfile');

        Flux::toast(variant: 'success', text: __('Fitness profile saved.'));
    }

    private function authorizeOwner(): void
    {
        Gate::authorize('access-fitness');
        abort_unless(Auth::id() === $this->ownerId, 403);
    }

    private function heightForStorage(array $values): ?string
    {
        if ($this->measurementSystem === 'metric') {
            return $values['heightCm'] === null ? null : (string) BigDecimal::of((string) $values['heightCm'])->toScale(2);
        }

        if ($values['heightFeet'] === null && $values['heightInches'] === null) {
            return null;
        }

        $height = FitnessHeight::fromImperial((int) ($values['heightFeet'] ?? 0), (string) ($values['heightInches'] ?? 0));

        if ($height->isLessThan(FitnessHeight::MIN_CM) || $height->isGreaterThan(FitnessHeight::MAX_CM)) {
            throw ValidationException::withMessages([
                'heightInches' => __('Enter a height equivalent to :min–:max cm.', ['min' => FitnessHeight::MIN_CM, 'max' => FitnessHeight::MAX_CM]),
            ]);
        }

        return (string) $height->toScale(2, RoundingMode::HalfUp);
    }
}; ?>

<div class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-6 sm:gap-8">
    <flux:breadcrumbs role="navigation" :aria-label="__('Breadcrumbs')" class="flex-wrap">
        <flux:breadcrumbs.item :href="route('dashboard')" wire:navigate>{{ __('Overview') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item :href="route('fitness.index')" wire:navigate>{{ __('Health & Fitness') }}</flux:breadcrumbs.item>
        <flux:breadcrumbs.item aria-current="page">{{ __('Fitness profile') }}</flux:breadcrumbs.item>
    </flux:breadcrumbs>

    <section aria-labelledby="fitness-profile-heading" class="flex min-w-0 flex-col gap-4 rounded-3xl border border-emerald-100 bg-emerald-50 p-6 sm:flex-row sm:items-center sm:gap-6 sm:p-9 dark:border-emerald-400/15 dark:bg-[#123427]">
        <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white text-emerald-700 sm:size-14 dark:bg-white/10 dark:text-emerald-200">
            <flux:icon.identification class="size-6" aria-hidden="true" />
        </div>
        <div class="min-w-0">
            <h1 id="fitness-profile-heading" class="text-3xl leading-tight font-semibold wrap-anywhere text-emerald-950 sm:text-4xl dark:text-white">{{ __('Fitness profile') }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-emerald-900 sm:text-base dark:text-emerald-50/90">{{ __('Save your reference height, activity level, and training details.') }}</p>
        </div>
    </section>

    <form wire:submit="save" class="grid min-w-0 items-start gap-5 lg:grid-cols-2">
        <flux:card class="flex min-w-0 flex-col gap-4 border-zinc-200/80! dark:border-white/10!">
            <div>
                <flux:heading level="2" size="lg">{{ __('Height') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Enter a reference height equivalent to 50–300 cm.') }}</flux:text>
            </div>

            @if ($measurementSystem === 'imperial')
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <flux:input wire:model="heightFeet" :label="__('Feet')" type="number" inputmode="numeric" min="0" max="9" step="1" />
                    <flux:input wire:model="heightInches" :label="__('Inches')" type="number" inputmode="decimal" min="0" max="11.999" step="0.001" />
                </div>
            @else
                <flux:input wire:model="heightCm" :label="__('Height (cm)')" type="number" inputmode="decimal" min="50" max="300" step="0.01" />
            @endif

            <flux:error name="measurementSystem" />
            <flux:link :href="route('preferences.edit')" wire:navigate class="self-start">{{ __('Change units in Preferences') }}</flux:link>
        </flux:card>

        <flux:card class="flex min-w-0 flex-col gap-5 border-zinc-200/80! dark:border-white/10!">
            <flux:heading level="2" size="lg">{{ __('Training and activity') }}</flux:heading>

            <flux:select wire:model="trainingExperience" :label="__('Training experience')">
                <flux:select.option value="">{{ __('Leave unset') }}</flux:select.option>
                @foreach (\App\Models\FitnessProfile::TRAINING_EXPERIENCES as $value => $label)
                    <flux:select.option :$value>{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="activityLevel" :label="__('Activity level')" :description="__('Consider your overall activity on a typical day, including walking, work, and exercise.')">
                <flux:select.option value="">{{ __('Leave unset') }}</flux:select.option>
                @foreach (\App\Models\FitnessProfile::ACTIVITY_LEVELS as $value => $label)
                    <flux:select.option :$value>{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="trainingEnvironment" :label="__('Training environment')">
                <flux:select.option value="">{{ __('Leave unset') }}</flux:select.option>
                @foreach (\App\Models\FitnessProfile::TRAINING_ENVIRONMENTS as $value => $label)
                    <flux:select.option :$value>{{ __($label) }}</flux:select.option>
                @endforeach
            </flux:select>
        </flux:card>

        <div class="flex flex-col items-start gap-3 lg:col-span-2">
            <flux:text>{{ __('These details are private. You can leave any field blank.') }}</flux:text>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </div>
    </form>
</div>
