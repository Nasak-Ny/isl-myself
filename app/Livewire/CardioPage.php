<?php

namespace App\Livewire;

use App\Actions\ManageCardioActivity;
use App\Models\CardioActivity;
use App\Models\User;
use App\Support\CardioMetrics;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read LengthAwarePaginator<int, CardioActivity> $activities
 * @property-read string $today
 * @property-read string $measurementSystem
 */
abstract class CardioPage extends Component
{
    use WithPagination;

    #[Locked]
    public int $ownerId;

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array{id: ?int, revision: ?int, token: ?string, system: string, property: string, values: array<string, mixed>}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    /** @var array{id: int, revision: int, name: string, date: string}|null */
    #[Locked]
    public ?array $pendingRemoval = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', CardioActivity::class);
        $this->ownerId = Auth::user()->id;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    #[Computed]
    public function today(): string
    {
        return $this->owner()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function measurementSystem(): string
    {
        return $this->owner()->preferences->measurement_system;
    }

    /** @return LengthAwarePaginator<int, CardioActivity> */
    #[Computed]
    public function activities(): LengthAwarePaginator
    {
        return $this->owner()->cardioActivities()->latest('activity_date')->latest('id')->paginate(12);
    }

    public function newActivity(): void
    {
        $this->owner();
        Gate::authorize('create', CardioActivity::class);
        $this->openEditor(null);
    }

    public function editActivity(int $id): void
    {
        $this->openEditor($this->ownedActivity($id, 'update'));
    }

    private function openEditor(?CardioActivity $activity): void
    {
        abort_if($this->editorBaseline !== null || $this->pendingRemoval !== null, 409);
        $system = $this->measurementSystem;
        $duration = $activity->duration_seconds ?? 0;
        $distance = $activity->distance_metres ?? null;
        $this->draft = [
            'activity_type' => $activity->activity_type ?? '', 'activity_date' => $activity?->activity_date->toDateString() ?? $this->today,
            'minutes' => intdiv($duration, 60), 'seconds' => $duration % 60,
            'distance' => $distance === null ? null : CardioMetrics::displayDistance($distance, $system),
            'activity_count' => $activity->activity_count ?? null, 'intensity' => $activity->intensity ?? null, 'notes' => $activity->notes ?? null,
        ];
        $this->editorBaseline = [
            'id' => $activity?->id, 'revision' => $activity?->revision, 'token' => $activity === null ? (string) Str::uuid() : null,
            'system' => $system, 'property' => 'draft', 'values' => $this->draft,
        ];
        $this->resetValidation();
        Flux::modal('cardio-editor')->show();
    }

    public function updatedDraftActivityType(mixed $type): void
    {
        $this->owner();
        abort_if($this->editorBaseline === null, 404);
        $this->draft['activity_count'] = null;
        if (! is_string($type) || ! CardioActivity::allowsDistance($type)) {
            $this->draft['distance'] = null;
        }
        $this->resetValidation(['draft.activity_type', 'draft.distance', 'draft.activity_count']);
    }

    public function saveActivity(ManageCardioActivity $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_if($baseline === null, 404);
        $action->save($owner, $this->draft, $baseline['system'], $baseline['token'], $baseline['id'], $baseline['revision']);
        $this->closeEditor();
        $this->refreshActivities(resetPage: $baseline['id'] === null);
        Flux::toast(variant: 'success', text: __('Cardio activity saved.'));
    }

    public function closeEditor(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->draft = [];
        $this->resetValidation();
        Flux::modal('cardio-editor')->close();
    }

    public function confirmRemoval(int $id): void
    {
        $activity = $this->ownedActivity($id, 'delete');
        abort_if($this->editorBaseline !== null, 409);
        $this->pendingRemoval = [
            'id' => $activity->id, 'revision' => $activity->revision,
            'name' => CardioActivity::TYPES[$activity->activity_type], 'date' => $activity->activity_date->toDateString(),
        ];
        $this->resetValidation('activity');
        Flux::modal('remove-cardio-activity')->show();
    }

    public function removeActivity(ManageCardioActivity $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingRemoval;
        abort_if($pending === null, 404);
        $action->remove($owner, $pending['id'], $pending['revision']);
        $this->cancelRemoval();
        $this->refreshActivities();
        Flux::modal('remove-cardio-activity')->close();
        Flux::toast(variant: 'success', text: __('Cardio activity removed.'));
    }

    public function cancelRemoval(): void
    {
        $this->owner();
        $this->pendingRemoval = null;
        $this->resetValidation('activity');
    }

    private function ownedActivity(int $id, string $ability): CardioActivity
    {
        $activity = $this->owner()->cardioActivities()->findOrFail($id);
        Gate::authorize($ability, $activity);

        return $activity;
    }

    private function refreshActivities(bool $resetPage = false): void
    {
        unset($this->activities);
        if ($resetPage) {
            $this->resetPage();
        } elseif ($this->getPage() > 1 && $this->getPage() > $this->activities->lastPage()) {
            $this->setPage($this->activities->lastPage());
            unset($this->activities);
        }
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', CardioActivity::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId, 403);

        return $owner;
    }
}
