<?php

use App\Actions\DeleteProgressPhoto;
use App\Actions\UpdateProgressPhoto;
use App\Models\ProgressPhoto;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

return new #[Title('Progress Photos')] class extends Component
{
    use WithPagination;

    private const PAGE = 'photoPage';

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $authVersion;

    public mixed $filterStart = '';

    public mixed $filterEnd = '';

    public mixed $filterAngle = 'all';

    /** @var array{start: ?string, end: ?string, angle: string} */
    #[Locked]
    public array $filters = ['start' => null, 'end' => null, 'angle' => 'all'];

    #[Locked]
    public bool $filtersPending = false;

    #[Locked]
    public ?int $photoId = null;

    #[Locked]
    public string $dialogMode = 'view';

    #[Locked]
    public ?int $revision = null;

    /** @var array{values: array{photo_date: string, angle: string, notes: ?string}}|null */
    #[Locked]
    public ?array $editorBaseline = null;

    public mixed $photo_date = '';

    public mixed $angle = '';

    public mixed $notes = '';

    public function mount(): void
    {
        Gate::authorize('viewAny', ProgressPhoto::class);
        $this->ownerId = Auth::user()->id;
        $this->authVersion = Auth::user()->auth_version;
    }

    public function hydrate(): void
    {
        $this->owner();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['filterStart', 'filterEnd', 'filterAngle'], true)) {
            $this->applyFilters();
        }
    }

    public function resetFilters(): void
    {
        $this->filterStart = $this->filterEnd = '';
        $this->filterAngle = 'all';
        $this->applyFilters();
    }

    /** @return LengthAwarePaginator<int, ProgressPhoto> */
    #[Computed]
    public function photos(): LengthAwarePaginator
    {
        $query = $this->owner()->progressPhotos()->useWritePdo();
        if ($this->filters['start'] !== null) {
            $query->where('photo_date', '>=', $this->filters['start']);
        }
        if ($this->filters['end'] !== null) {
            $query->where('photo_date', '<=', $this->filters['end']);
        }
        if ($this->filters['angle'] !== 'all') {
            $query->where('angle', $this->filters['angle']);
        }

        return $query->orderByDesc('photo_date')->orderByDesc('id')->paginate(12, [
            'id', 'photo_date', 'angle', 'thumbnail_width', 'thumbnail_height',
        ], self::PAGE);
    }

    /** @return array{count: int, bytes: int} */
    #[Computed]
    public function usage(): array
    {
        $usage = $this->owner()->progressPhotos()->useWritePdo()
            ->selectRaw('COUNT(*) as photo_count, COALESCE(SUM(image_bytes + thumbnail_bytes), 0) as total_bytes')
            ->toBase()->first();

        return ['count' => (int) $usage->photo_count, 'bytes' => (int) $usage->total_bytes];
    }

    #[Computed]
    public function today(): string
    {
        return $this->owner()->preferences->localDate()->toDateString();
    }

    #[Computed]
    public function selectedPhoto(): ?ProgressPhoto
    {
        if ($this->photoId === null) {
            return null;
        }

        $photo = $this->owner()->progressPhotos()->useWritePdo()->find($this->photoId);
        if ($photo !== null) {
            Gate::authorize('view', $photo);
        }

        return $photo;
    }

    public function showPhoto(int $id): void
    {
        $this->ownedPhoto($id, 'view');
        $this->resetDialog('view');
        $this->photoId = $id;
        Flux::modal('progress-photo-details')->show();
    }

    public function editPhoto(): void
    {
        $photo = $this->ownedPhoto($this->photoId, 'update');
        $this->resetDialog('edit');
        $this->revision = $photo->revision;
        $this->photo_date = $photo->photo_date->toDateString();
        $this->angle = $photo->angle;
        $this->notes = $photo->notes;
        $this->editorBaseline = ['values' => ['photo_date' => $this->photo_date, 'angle' => $this->angle, 'notes' => $this->notes]];
    }

    public function savePhoto(UpdateProgressPhoto $action): void
    {
        $owner = $this->owner();
        abort_unless($this->dialogMode === 'edit' && $this->photoId !== null && $this->revision !== null, 404);
        $action->update($owner, $this->photoId, $this->revision, [
            'photo_date' => $this->photo_date, 'angle' => $this->angle, 'notes' => $this->notes,
        ]);
        $this->returnToDetails();
        $this->refreshPhotos();
        Flux::toast(variant: 'success', text: __('Photo details saved.'));
    }

    public function confirmDeletion(): void
    {
        $photo = $this->ownedPhoto($this->photoId, 'delete');
        $this->resetDialog('delete');
        $this->revision = $photo->revision;
    }

    public function deletePhoto(DeleteProgressPhoto $action): void
    {
        $owner = $this->owner();
        abort_unless($this->dialogMode === 'delete' && $this->photoId !== null && $this->revision !== null, 404);
        $action->delete($owner, $this->photoId, $this->revision);
        $this->closeDetails();
        $this->refreshPhotos();
        Flux::toast(variant: 'success', text: __('Photo deleted.'));
    }

    public function uploadFinished(int $id): void
    {
        $this->ownedPhoto($id, 'view');
        $this->refreshPhotos();
        Flux::toast(variant: 'success', text: __('Photo uploaded.'));
    }

    public function returnToDetails(): void
    {
        $this->owner();
        $this->resetDialog('view');
    }

    public function closeDetails(): void
    {
        $this->returnToDetails();
        $this->photoId = null;
        Flux::modal('progress-photo-details')->close();
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', ProgressPhoto::class);
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId && $user->auth_version === $this->authVersion, 403);

        return $user;
    }

    private function ownedPhoto(?int $id, string $ability): ProgressPhoto
    {
        $photo = $this->owner()->progressPhotos()->useWritePdo()->findOrFail($id);
        Gate::authorize($ability, $photo);

        return $photo;
    }

    private function applyFilters(): void
    {
        $this->owner();
        $draft = [
            'filterStart' => $this->filterStart === '' ? null : $this->filterStart,
            'filterEnd' => $this->filterEnd === '' ? null : $this->filterEnd,
            'filterAngle' => $this->filterAngle,
        ];
        $validation = Validator::make($draft, [
            'filterStart' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'filterEnd' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'filterAngle' => ['required', Rule::in(['all', ...ProgressPhoto::ANGLES])],
        ], [], ['filterStart' => __('Start date'), 'filterEnd' => __('End date'), 'filterAngle' => __('Photo angle')]);
        $validation->after(function ($validator) use ($draft): void {
            if (! $validator->errors()->hasAny(['filterStart', 'filterEnd']) && $draft['filterStart'] && $draft['filterEnd'] && $draft['filterEnd'] < $draft['filterStart']) {
                $validator->errors()->add('filterEnd', __('The end date must be on or after the start date.'));
            }
        });
        $this->resetValidation(['filterStart', 'filterEnd', 'filterAngle']);
        $this->filtersPending = $validation->fails();
        if ($this->filtersPending) {
            foreach ($validation->errors()->getMessages() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        $effective = ['start' => $draft['filterStart'], 'end' => $draft['filterEnd'], 'angle' => $draft['filterAngle']];
        if ($effective !== $this->filters) {
            $this->filters = $effective;
            $this->resetPage(self::PAGE);
            unset($this->photos);
        }
    }

    private function resetDialog(string $mode): void
    {
        $this->resetValidation(['photo', 'photo_date', 'angle', 'notes']);
        $this->dialogMode = $mode;
        $this->revision = null;
        $this->editorBaseline = null;
        $this->photo_date = $this->angle = $this->notes = '';
    }

    private function refreshPhotos(): void
    {
        unset($this->photos, $this->usage, $this->selectedPhoto);
        $page = $this->getPage(self::PAGE);
        if ($page > 1) {
            $lastPage = $this->photos()->lastPage();
            if ($page > $lastPage) {
                $this->setPage($lastPage, self::PAGE);
            }
        }
    }
};
