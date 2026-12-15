<?php

use App\Actions\SetHabitCompletion;
use App\Models\Habit;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\HabitCalendar;
use App\Support\HabitChecklist;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** @phpstan-import-type Control from HabitChecklist */
new #[Title('Habits')] class extends Component
{
    private const OVERVIEW_LIMIT = 4;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public bool $overview = false;

    /** @var array<int, Control> */
    #[Locked]
    public array $controls = [];

    public function mount(bool $overview = false): void
    {
        Gate::authorize('viewAny', Habit::class);
        $this->ownerId = Auth::id();
        $this->overview = $overview;
    }

    public function hydrate(): void
    {
        $owner = $this->owner();
        if ($this->overview) {
            abort_unless(isset(app(FeatureRegistry::class)->visibleTo($owner)[FeatureRegistry::HABITS]), 404);
        }
    }

    public function render(): View
    {
        $owner = $this->owner();
        $now = HabitCalendar::now();
        ['daily' => $daily, 'weekly' => $weekly] = HabitChecklist::today($owner, $now);
        $dailyDone = count(array_filter($daily, fn (array $row): bool => $row['control']['checked']));
        $dailyCount = count($daily);
        $weeklyCount = count($weekly);
        if ($this->overview) {
            $daily = array_slice($daily, 0, self::OVERVIEW_LIMIT);
            $weekly = array_slice($weekly, 0, self::OVERVIEW_LIMIT);
        }
        $this->controls = array_column([...$daily, ...$weekly], 'control', 'id');

        return $this->getProvidedView()->with([
            'daily' => $daily, 'weekly' => $weekly,
            'dailyDone' => $dailyDone, 'dailyCount' => $dailyCount, 'weeklyCount' => $weeklyCount,
            'today' => $owner->preferences->localDate($now),
            'timezone' => $owner->preferences->timezone,
        ]);
    }

    /** @return array{revision: int}|array{error: string} */
    public function saveCompletion(int $id, string $date, int $scheduleId, int $revision, mixed $checked, SetHabitCompletion $action): array
    {
        $owner = $this->owner();
        abort_unless(is_bool($checked), 422);

        try {
            return ['revision' => $action->save($owner, $id, $date, $scheduleId, $revision, $checked)];
        } catch (ValidationException $exception) {
            return ['error' => $exception->errors()['checkIn'][0]];
        }
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', Habit::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
};
