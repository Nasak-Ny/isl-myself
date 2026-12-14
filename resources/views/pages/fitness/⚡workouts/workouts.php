<?php

use App\Actions\StartWorkoutSession;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Strength training')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    #[Locked]
    public string $creationToken;

    public function mount(): void
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $this->ownerId = Auth::id();
        $this->creationToken = (string) Str::uuid();
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function activeWorkout(): ?WorkoutSession
    {
        return $this->owner()->workoutSessions()->where('active_slot', 1)->first();
    }

    /** @return LengthAwarePaginator<int, WorkoutProgram> */
    #[Computed]
    public function programs(): LengthAwarePaginator
    {
        return $this->owner()->workoutPrograms()->whereNull('archived_at')
            ->with(['days' => fn ($days) => $days->withCount('exercises')])
            ->orderBy('name')->orderBy('id')->paginate(12);
    }

    public function startEmpty(StartWorkoutSession $start): void
    {
        $this->open($start($this->owner(), $this->creationToken));
    }

    public function startProgramDay(int $program, int $day, int $revision, StartWorkoutSession $start): void
    {
        $this->open($start($this->owner(), $this->creationToken, $program, $day, $revision));
    }

    private function open(WorkoutSession $session): void
    {
        $this->redirectRoute('fitness.workouts.show', ['session' => $session->id], navigate: true);
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', WorkoutSession::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }
};
