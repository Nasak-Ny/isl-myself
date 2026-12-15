<?php

use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\WorkspaceNavigation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('My Modules')] class extends Component {
    private const SWITCH_HELP = [
        FeatureRegistry::HEALTH_FITNESS => 'Hiding a feature keeps its data.',
        FeatureRegistry::FITNESS_PROFILE => 'The profile link appears when both Fitness profile and Health & Fitness are shown.',
        FeatureRegistry::FITNESS_GOALS => 'The goals link appears when both Fitness goals and Health & Fitness are shown.',
        FeatureRegistry::FITNESS_PHASES => 'The phases link appears when both Fitness phases and Health & Fitness are shown.',
        FeatureRegistry::BODY_PROGRESS => 'The Body Progress link appears when both Body Progress and Health & Fitness are shown.',
        FeatureRegistry::EXERCISE_LIBRARY => 'The exercise link appears when both Exercise Library and Health & Fitness are shown.',
        FeatureRegistry::WORKOUT_PROGRAMS => 'The program link appears when both Workout Programs and Health & Fitness are shown.',
        FeatureRegistry::WORKOUTS => 'The strength training link appears in Workouts when Strength training and Health & Fitness are shown.',
        FeatureRegistry::CARDIO => 'The cardio link appears in Workouts when Cardio and Health & Fitness are shown.',
        FeatureRegistry::RECOVERY => 'The Recovery link appears when both Recovery and Health & Fitness are shown.',
        FeatureRegistry::SUPPLEMENTS => 'The Supplements link appears when both Supplements and Health & Fitness are shown.',
        FeatureRegistry::FOOD_LIBRARY => 'The food link appears when both Food Library and Health & Fitness are shown.',
        FeatureRegistry::FOOD_DIARY => 'The diary link appears when both Food Diary and Health & Fitness are shown.',
        FeatureRegistry::DAILY_JOURNAL => 'Hiding a feature keeps its data.',
        FeatureRegistry::HABITS => 'Hiding a feature keeps its data.',
    ];

    #[Locked]
    public int $ownerId;

    /** @var array<string, bool> */
    #[Locked]
    public array $visibility = [];

    public function mount(FeatureRegistry $registry): void
    {
        Gate::authorize('manage-personal-settings');
        $user = Auth::user();
        $this->ownerId = $user->id;

        $selected = $registry->selectedFor($user);
        foreach (array_keys($this->features) as $key) {
            $this->visibility[$key] = isset($selected[$key]);
        }
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function features(): array
    {
        $features = array_intersect_key(app(FeatureRegistry::class)->all(), self::SWITCH_HELP);
        $available = [];
        foreach ($features as $key => $feature) {
            if ($feature['available']) {
                $available[$key] = [...$feature, 'help' => self::SWITCH_HELP[$key]];
            }
        }

        return $available;
    }

    public function saveVisibility(string $key, mixed $enabled, FeatureRegistry $registry): bool
    {
        $user = $this->owner();
        if (! isset($this->features[$key]) || ! is_bool($enabled)) {
            return false;
        }

        try {
            DB::transaction(function () use ($registry, $user, $key, $enabled): void {
                $owner = User::query()->lockForUpdate()->findOrFail($user->id);
                Gate::forUser($owner)->authorize('manage-personal-settings');
                $registry->setVisibility($owner, $key, $enabled);
            }, attempts: 3);
        } catch (QueryException $exception) {
            report($exception);

            return false;
        } catch (ValidationException) {
            return false;
        }

        $this->visibility[$key] = $enabled;
        $this->dispatch('module-visibility-saved')->to('workspace-sidebar-domains');

        return true;
    }

    private function owner(): User
    {
        Gate::authorize('manage-personal-settings');
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}; ?>

<section class="w-full" x-data="moduleVisibility($wire.visibility)">
    @include('partials.settings-heading')

    <x-pages::settings.layout :heading="__('My Modules')" :subheading="__('Choose what appears in your workspace.')">
        <div class="flex flex-col items-start gap-6">
            @if ($health = $this->features[FeatureRegistry::HEALTH_FITNESS] ?? null)
                <flux:card class="flex w-full flex-col gap-5">
                    <div class="flex items-start gap-3">
                        <flux:icon :name="$health['icon']" class="size-5 shrink-0" aria-hidden="true" />

                        <div class="min-w-0">
                            <flux:heading level="2">{{ __($health['name']) }}</flux:heading>
                            <flux:text>{{ __($health['description']) }}</flux:text>
                        </div>
                    </div>

                    @include('pages.settings.module-visibility-switch', ['moduleKey' => FeatureRegistry::HEALTH_FITNESS, 'module' => $health])

                    <flux:separator />
                    @foreach ($this->features as $key => $feature)
                        @if (($feature['parent'] ?? null) === FeatureRegistry::HEALTH_FITNESS)
                            @include('pages.settings.module-visibility-switch', ['moduleKey' => $key, 'module' => $feature])
                        @endif
                    @endforeach
                </flux:card>
            @endif

            @foreach (WorkspaceNavigation::WORKSPACE_FEATURES as $key)
                @if ($feature = $this->features[$key] ?? null)
                    <flux:card class="w-full">
                        @include('pages.settings.module-visibility-switch', ['moduleKey' => $key, 'module' => $feature])
                    </flux:card>
                @endif
            @endforeach
        </div>
    </x-pages::settings.layout>
</section>
