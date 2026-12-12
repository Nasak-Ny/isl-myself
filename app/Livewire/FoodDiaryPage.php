<?php

namespace App\Livewire;

use App\Actions\ManageFoodDiaryEntry;
use App\Models\FoodDiaryEntry;
use App\Models\User;
use App\Support\FoodCatalog;
use App\Support\FoodNutritionCalculator;
use App\Support\RecipeNutrition;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @phpstan-import-type Calculation from FoodNutritionCalculator
 * @phpstan-import-type RecipeCalculation from RecipeNutrition
 *
 * @property-read FoodDiaryEntry|null $editingEntry
 */
abstract class FoodDiaryPage extends Component
{
    #[Locked]
    public int $ownerId;

    /** @var array<string, mixed> */
    public array $draft = [];

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $editorBaseline = null;

    /** @var array{id: int, date: string, snapshot: string, name: string}|null */
    #[Locked]
    public ?array $pendingRemoval = null;

    #[Locked]
    public ?int $detailsId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', FoodDiaryEntry::class);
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

    public function editEntry(int $id): void
    {
        abort_if(isset($this->editorBaseline['templateMode']), 409);
        $entry = $this->findEntry($id, 'update');
        $date = $entry->diary_date->toDateString();
        $this->draft = [
            'quantity' => FoodCatalog::format($entry->quantity),
            'meal_type' => $entry->meal_type, 'notes' => $entry->notes,
        ];
        if ($this->allowsDateCorrection()) {
            $this->draft['diary_date'] = $date;
        }
        $this->openEditor(['id' => $id, 'snapshot' => $entry->snapshot()], $date);
    }

    #[Computed]
    public function editingEntry(): ?FoodDiaryEntry
    {
        if (! isset($this->editorBaseline['id'])) {
            return null;
        }

        $entry = $this->entryQuery($this->owner())->whereKey($this->editorBaseline['id'])->first();
        if ($entry !== null) {
            Gate::authorize('update', $entry);
        }

        return $entry;
    }

    /** @return Calculation|null */
    #[Computed]
    public function preview(): ?array
    {
        $entry = $this->editingEntry;
        $quantity = $this->draft['quantity'] ?? null;
        if ($entry === null || $entry->food_snapshot === null || ! is_string($quantity)) {
            return null;
        }

        try {
            return FoodNutritionCalculator::calculateFromSnapshot(
                $entry->food_snapshot, $quantity, $entry->quantity_unit, $entry->serving_snapshot,
            );
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** @return RecipeCalculation|null */
    #[Computed]
    public function recipePreview(): ?array
    {
        $snapshot = $this->editingEntry?->recipe_snapshot;
        $quantity = $this->draft['quantity'] ?? null;
        if ($snapshot === null || ! is_string($quantity)) {
            return null;
        }

        try {
            return RecipeNutrition::forServings($snapshot, $quantity);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function showDetails(int $id): void
    {
        $this->findEntry($id, 'view');
        $this->detailsId = $id;
        unset($this->details);
        Flux::modal('food-history-details')->show();
    }

    #[Computed]
    public function details(): ?FoodDiaryEntry
    {
        if ($this->detailsId === null) {
            return null;
        }

        $entry = $this->entryQuery($this->owner())->withSharedImage()->find($this->detailsId);
        if ($entry !== null) {
            Gate::authorize('view', $entry);
        }

        return $entry;
    }

    public function closeDetails(): void
    {
        $this->owner();
        $this->detailsId = null;
        unset($this->details);
    }

    public function saveEntry(ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        $baseline = $this->editorBaseline;
        abort_unless(isset($baseline['id']), 404);
        $action->update($owner, $baseline['date'], $baseline['id'], $baseline['snapshot'], $this->draft, $this->allowsDateCorrection());
        $this->finishSave();
    }

    public function closeForm(): void
    {
        $this->owner();
        $this->editorBaseline = null;
        $this->resetValidation();
        unset($this->editingEntry, $this->preview, $this->recipePreview);
        Flux::modal('diary-entry')->close();
    }

    public function confirmRemoval(int $id): void
    {
        $entry = $this->findEntry($id, 'delete');
        $this->resetValidation('entry');
        $this->pendingRemoval = [
            'id' => $id, 'date' => $entry->diary_date->toDateString(),
            'snapshot' => $entry->snapshot(), 'name' => $entry->displayName(app()->getLocale()),
        ];
        Flux::modal('remove-diary-entry')->show();
    }

    public function removeEntry(ManageFoodDiaryEntry $action): void
    {
        $owner = $this->owner();
        $pending = $this->pendingRemoval;
        abort_if($pending === null, 404);
        $action->remove($owner, $pending['date'], $pending['id'], $pending['snapshot']);
        $this->pendingRemoval = null;
        $this->refreshEntries();
        Flux::modal('remove-diary-entry')->close();
        Flux::toast(variant: 'success', text: __('Diary entry removed.'));
    }

    public function cancelRemoval(): void
    {
        $this->owner();
        $this->pendingRemoval = null;
        $this->resetValidation('entry');
    }

    /** @param  array<string, mixed>  $identity */
    protected function openEditor(array $identity, string $date): void
    {
        $this->resetValidation();
        $this->editorBaseline = [...$identity, 'date' => $date, 'property' => 'draft', 'values' => $this->draft];
        unset($this->editingEntry, $this->preview, $this->recipePreview);
        Flux::modal('diary-entry')->show();
    }

    protected function finishSave(): void
    {
        $this->closeForm();
        $this->refreshEntries();
        Flux::toast(variant: 'success', text: __('Diary entry saved.'));
    }

    protected function findEntry(int $id, string $ability): FoodDiaryEntry
    {
        $entry = $this->entryQuery($this->owner())->findOrFail($id);
        Gate::authorize($ability, $entry);

        return $entry;
    }

    /** @return Builder<FoodDiaryEntry> */
    protected function entryQuery(User $owner): Builder
    {
        return $owner->foodDiaryEntries()->getQuery();
    }

    protected function allowsDateCorrection(): bool
    {
        return false;
    }

    protected function owner(): User
    {
        Gate::authorize('viewAny', FoodDiaryEntry::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return $user;
    }

    abstract protected function refreshEntries(): void;
}
