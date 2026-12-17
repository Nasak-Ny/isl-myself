<?php

use App\Models\ProgressPhoto;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithoutUrlPagination;
use Livewire\WithPagination;

return new #[Title('Compare photos')] class extends Component
{
    use WithoutUrlPagination, WithPagination;

    private const PICKER_PAGE = 'comparisonPhotoPage';

    #[Locked]
    public int $ownerId;

    #[Locked]
    public int $authVersion;

    /** @var array{first: ?int, second: ?int} */
    #[Locked]
    public array $selectedIds = ['first' => null, 'second' => null];

    /** @var 'first'|'second'|null */
    #[Locked]
    public ?string $pickerSide = null;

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

    /** @return array{first: ?ProgressPhoto, second: ?ProgressPhoto, days: ?int} */
    #[Computed]
    public function comparison(): array
    {
        $owner = $this->owner();
        $ids = array_filter($this->selectedIds);
        if ($ids === []) {
            return ['first' => null, 'second' => null, 'days' => null];
        }

        $photos = $owner->progressPhotos()->useWritePdo()->whereKey(array_values($ids))
            ->get(['id', 'user_id', 'photo_date', 'angle', 'image_width', 'image_height'])
            ->filter(fn (ProgressPhoto $photo): bool => $owner->can('view', $photo))->keyBy('id');
        $firstId = $this->selectedIds['first'];
        $secondId = $this->selectedIds['second'];
        $first = $firstId === null ? null : $photos->get($firstId);
        $second = $secondId === null ? null : $photos->get($secondId);
        $days = $first !== null && $second !== null
            ? (int) $first->photo_date->shiftTimezone('UTC')->diffInDays($second->photo_date->shiftTimezone('UTC'), absolute: true)
            : null;

        return ['first' => $first, 'second' => $second, 'days' => $days];
    }

    /** @return LengthAwarePaginator<int, ProgressPhoto> */
    #[Computed]
    public function pickerPhotos(): LengthAwarePaginator
    {
        return $this->owner()->progressPhotos()->useWritePdo()
            ->whereNotIn('id', array_values(array_filter($this->selectedIds)))
            ->orderByDesc('photo_date')->orderByDesc('id')
            ->paginate(12, ['id', 'photo_date', 'angle', 'thumbnail_width', 'thumbnail_height'], self::PICKER_PAGE);
    }

    public function openPicker(string $side): void
    {
        $this->owner();
        abort_unless($side === 'first' || $side === 'second', 404);

        $this->resetValidation('selection');
        $this->pickerSide = $side;
        $this->resetPage(self::PICKER_PAGE);
        Flux::modal('comparison-photo-picker')->show();
    }

    public function selectPhoto(int $id): void
    {
        $owner = $this->owner();
        $side = $this->pickerSide;
        abort_if($side === null, 404);

        $this->resetValidation('selection');
        $photo = $owner->progressPhotos()->useWritePdo()->find($id, ['id', 'user_id']);
        if ($photo === null || $owner->cannot('view', $photo)) {
            $this->addError('selection', __('This photo is no longer available.'));

            return;
        }

        $other = $side === 'first' ? 'second' : 'first';
        if ($this->selectedIds[$other] === $photo->id) {
            $this->addError('selection', __('Choose a different photo for each side.'));

            return;
        }

        $this->selectedIds[$side] = $photo->id;
        $this->closePicker();
        Flux::modal('comparison-photo-picker')->close();
    }

    public function closePicker(): void
    {
        $this->owner();
        $this->pickerSide = null;
        $this->resetValidation('selection');
    }

    public function swapPhotos(): void
    {
        $photos = $this->comparison();
        if ($photos['first'] !== null && $photos['second'] !== null) {
            [$this->selectedIds['first'], $this->selectedIds['second']] = [$photos['second']->id, $photos['first']->id];
        }
    }

    private function owner(): User
    {
        Gate::authorize('viewAny', ProgressPhoto::class);
        $owner = Auth::user();
        abort_unless($owner->id === $this->ownerId && $owner->auth_version === $this->authVersion, 403);

        return $owner;
    }
};
