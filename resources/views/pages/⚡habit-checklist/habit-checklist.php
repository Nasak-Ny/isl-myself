<?php

use App\Actions\SetHabitCompletion;
use App\Models\Habit;
use App\Models\User;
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
    #[Locked]
    public int $ownerId;

    /** @var array<int, Control> */
    #[Locked]
    public array $controls = [];

    public function mount(): void
    {
        Gate::authorize('viewAny', Habit::class);
        $this->ownerId = Auth::id();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function render(): View
    {
        $owner = $this->owner();
        $now = HabitCalendar::now();
        $checklist = HabitChecklist::today($owner, $now);
        $this->controls = array_column([...$checklist['daily'], ...$checklist['weekly']], 'control', 'id');

        return $this->getProvidedView()->with([
            ...$checklist,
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
