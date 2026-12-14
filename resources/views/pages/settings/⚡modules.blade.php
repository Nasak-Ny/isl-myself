<?php

use App\Models\User;
use App\Support\FeatureRegistry;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My Modules')] class extends Component {
    #[Locked]
    public int $ownerId;

    public mixed $showHealthFitness = false;

    public mixed $showFitnessProfile = false;
    public mixed $showFitnessGoals = false;
    public mixed $showFitnessPhases = false;
    public mixed $showBodyProgress = false;
    public mixed $showExerciseLibrary = false;
    public mixed $showWorkoutPrograms = false;
    public mixed $showWorkouts = false;
    public mixed $showCardio = false;
    public mixed $showRecovery = false;
    public mixed $showFoodLibrary = false;
    public mixed $showFoodDiary = false;
    public mixed $showDailyJournal = false;

    public function mount(FeatureRegistry $registry): void
    {
        Gate::authorize('manage-personal-settings');

        $user = Auth::user();
        $this->ownerId = $user->id;
        $selected = $registry->selectedFor($user);
        $this->showHealthFitness = isset($selected[FeatureRegistry::HEALTH_FITNESS]);
        $this->showFitnessProfile = isset($selected[FeatureRegistry::FITNESS_PROFILE]);
        $this->showFitnessGoals = isset($selected[FeatureRegistry::FITNESS_GOALS]);
        $this->showFitnessPhases = isset($selected[FeatureRegistry::FITNESS_PHASES]);
        $this->showBodyProgress = isset($selected[FeatureRegistry::BODY_PROGRESS]);
        $this->showExerciseLibrary = isset($selected[FeatureRegistry::EXERCISE_LIBRARY]);
        $this->showWorkoutPrograms = isset($selected[FeatureRegistry::WORKOUT_PROGRAMS]);
        $this->showWorkouts = isset($selected[FeatureRegistry::WORKOUTS]);
        $this->showCardio = isset($selected[FeatureRegistry::CARDIO]);
        $this->showRecovery = isset($selected[FeatureRegistry::RECOVERY]);
        $this->showFoodLibrary = isset($selected[FeatureRegistry::FOOD_LIBRARY]);
        $this->showFoodDiary = isset($selected[FeatureRegistry::FOOD_DIARY]);
        $this->showDailyJournal = isset($selected[FeatureRegistry::DAILY_JOURNAL]);
    }

    #[Computed]
    public function healthFitness(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::HEALTH_FITNESS];
    }

    #[Computed]
    public function fitnessProfileFeature(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::FITNESS_PROFILE];
    }

    #[Computed]
    public function fitnessGoalsFeature(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::FITNESS_GOALS];
    }

    #[Computed]
    public function fitnessPhasesFeature(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::FITNESS_PHASES];
    }

    #[Computed]
    public function bodyProgressFeature(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::BODY_PROGRESS];
    }

    #[Computed]
    public function exerciseLibraryFeature(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::EXERCISE_LIBRARY];
    }

    #[Computed]
    public function workoutProgramsFeature(): array
    {
        return app(FeatureRegistry::class)->all()[FeatureRegistry::WORKOUT_PROGRAMS];
    }

    public function save(FeatureRegistry $registry): void
    {
        Gate::authorize('manage-personal-settings');
        abort_unless(Auth::id() === $this->ownerId, 403);

        $validated = $this->validate(
            [
                'showHealthFitness' => ['required', 'boolean:strict'],
                'showFitnessProfile' => ['required', 'boolean:strict'],
                'showFitnessGoals' => ['required', 'boolean:strict'],
                'showFitnessPhases' => ['required', 'boolean:strict'],
                'showBodyProgress' => ['required', 'boolean:strict'],
                'showExerciseLibrary' => ['required', 'boolean:strict'],
                'showWorkoutPrograms' => ['required', 'boolean:strict'],
                'showWorkouts' => ['required', 'boolean:strict'],
                'showCardio' => ['required', 'boolean:strict'],
                'showRecovery' => ['required', 'boolean:strict'],
                'showFoodLibrary' => ['required', 'boolean:strict'],
                'showFoodDiary' => ['required', 'boolean:strict'],
                'showDailyJournal' => ['required', 'boolean:strict'],
            ],
            attributes: [
                'showHealthFitness' => __('Workspace visibility'),
                'showFitnessProfile' => __('Fitness profile visibility'),
                'showFitnessGoals' => __('Fitness goals visibility'),
                'showFitnessPhases' => __('Fitness phases visibility'),
                'showBodyProgress' => __('Body Progress visibility'),
                'showExerciseLibrary' => __('Exercise Library visibility'),
                'showWorkoutPrograms' => __('Workout Programs visibility'),
                'showWorkouts' => __('Strength training visibility'),
                'showCardio' => __('Cardio visibility'),
                'showRecovery' => __('Recovery visibility'),
                'showFoodLibrary' => __('Food Library visibility'),
                'showFoodDiary' => __('Food Diary visibility'),
                'showDailyJournal' => __('Daily Journal visibility'),
            ],
        );

        $user = Auth::user();

        DB::transaction(function () use ($registry, $user, $validated): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            Gate::forUser($user)->authorize('manage-personal-settings');

            $registry->setVisibility($user, FeatureRegistry::HEALTH_FITNESS, $validated['showHealthFitness']);
            $registry->setVisibility($user, FeatureRegistry::FITNESS_PROFILE, $validated['showFitnessProfile']);
            $registry->setVisibility($user, FeatureRegistry::FITNESS_GOALS, $validated['showFitnessGoals']);
            $registry->setVisibility($user, FeatureRegistry::FITNESS_PHASES, $validated['showFitnessPhases']);
            $registry->setVisibility($user, FeatureRegistry::BODY_PROGRESS, $validated['showBodyProgress']);
            $registry->setVisibility($user, FeatureRegistry::EXERCISE_LIBRARY, $validated['showExerciseLibrary']);
            $registry->setVisibility($user, FeatureRegistry::WORKOUT_PROGRAMS, $validated['showWorkoutPrograms']);
            $registry->setVisibility($user, FeatureRegistry::WORKOUTS, $validated['showWorkouts']);
            $registry->setVisibility($user, FeatureRegistry::CARDIO, $validated['showCardio']);
            $registry->setVisibility($user, FeatureRegistry::RECOVERY, $validated['showRecovery']);
            $registry->setVisibility($user, FeatureRegistry::FOOD_LIBRARY, $validated['showFoodLibrary']);
            $registry->setVisibility($user, FeatureRegistry::FOOD_DIARY, $validated['showFoodDiary']);
            $registry->setVisibility($user, FeatureRegistry::DAILY_JOURNAL, $validated['showDailyJournal']);
        });

        Flux::toast(variant: 'success', text: __('Module preferences saved.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('My Modules')" :subheading="__('Choose what appears in your workspace.')">
        <form wire:submit="save" class="flex flex-col items-start gap-6">
            <flux:card class="flex w-full flex-col gap-5">
                <div class="flex items-start gap-3">
                    <flux:icon :name="$this->healthFitness['icon']" class="size-5 shrink-0" aria-hidden="true" />

                    <div class="min-w-0">
                        <flux:heading level="2">{{ __($this->healthFitness['name']) }}</flux:heading>
                        <flux:text>{{ __($this->healthFitness['description']) }}</flux:text>
                    </div>
                </div>

                <flux:switch
                    wire:model="showHealthFitness"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->healthFitness['name'])])"
                    :description="__('Hiding a feature keeps its data.')"
                />

                <flux:separator />

                <flux:switch
                    wire:model="showFitnessProfile"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->fitnessProfileFeature['name'])])"
                    :description="__('The profile link appears when both Fitness profile and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showFitnessGoals"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->fitnessGoalsFeature['name'])])"
                    :description="__('The goals link appears when both Fitness goals and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showFitnessPhases"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->fitnessPhasesFeature['name'])])"
                    :description="__('The phases link appears when both Fitness phases and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showBodyProgress"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->bodyProgressFeature['name'])])"
                    :description="__('The Body Progress link appears when both Body Progress and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showExerciseLibrary"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->exerciseLibraryFeature['name'])])"
                    :description="__('The exercise link appears when both Exercise Library and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showWorkoutPrograms"
                    :label="__('Show :domain in my workspace', ['domain' => __($this->workoutProgramsFeature['name'])])"
                    :description="__('The program link appears when both Workout Programs and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showWorkouts"
                    :label="__('Show :domain in my workspace', ['domain' => __('Strength training')])"
                    :description="__('The strength training link appears in Workouts when Strength training and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showCardio"
                    :label="__('Show :domain in my workspace', ['domain' => __('Cardio')])"
                    :description="__('The cardio link appears in Workouts when Cardio and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showRecovery"
                    :label="__('Show :domain in my workspace', ['domain' => __('Recovery')])"
                    :description="__('The Recovery link appears when both Recovery and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showFoodLibrary"
                    :label="__('Show :domain in my workspace', ['domain' => __('Food Library')])"
                    :description="__('The food link appears when both Food Library and Health & Fitness are shown.')"
                />
                <flux:switch
                    wire:model="showFoodDiary"
                    :label="__('Show :domain in my workspace', ['domain' => __('Food Diary')])"
                    :description="__('The diary link appears when both Food Diary and Health & Fitness are shown.')"
                />
            </flux:card>

            <flux:card class="w-full">
                <flux:switch wire:model="showDailyJournal" :label="__('Show :domain in my workspace', ['domain' => __('Daily Journal')])"
                    :description="__('Hiding a feature keeps its data.')" />
            </flux:card>
            <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
        </form>
    </x-pages::settings.layout>
</section>
