<?php

use App\Actions\ManageAccountStatus;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\AdminUserDirectory;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('User Management')] class extends Component
{
    use WithPagination;

    #[Locked]
    public int $actorId;

    public array $filterInput = AdminUserDirectory::DEFAULT_FILTERS;

    #[Locked]
    public array $filters = AdminUserDirectory::DEFAULT_FILTERS;

    #[Locked]
    public ?int $selectedId = null;

    /** @var array{id: int, suspend: bool, was_suspended: bool, version: int}|null */
    #[Locked]
    public ?array $statusReview = null;

    public function mount(): void
    {
        Gate::authorize('manage-users');
        $this->actorId = Auth::user()->id;
    }

    public function hydrate(): void
    {
        $this->actor();
    }

    public function updatedFilterInput(): void
    {
        $this->actor();
        $filters = app(AdminUserDirectory::class)->validate($this->filterInput);
        if ($filters !== $this->filters) {
            $this->filters = $filters;
            $this->resetPage();
            unset($this->users);
        }
    }

    public function resetFilters(): void
    {
        $this->actor();
        $this->filters = $this->filterInput = AdminUserDirectory::DEFAULT_FILTERS;
        $this->resetValidation();
        $this->resetPage();
        unset($this->users);
    }

    /** @return LengthAwarePaginator<int, User> */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $this->actor();

        return app(AdminUserDirectory::class)->paginate($this->filters);
    }

    #[Computed]
    public function preferences(): UserPreference
    {
        return $this->actor()->preferences;
    }

    #[Computed]
    public function details(): ?User
    {
        $this->actor();

        return $this->selectedId === null ? null : app(AdminUserDirectory::class)->find($this->selectedId);
    }

    public function showDetails(int $id, AdminUserDirectory $directory): void
    {
        $this->actor();
        $directory->find($id);
        $this->statusReview = null;
        $this->selectedId = $id;
        unset($this->details);
        Flux::modal('admin-user-details')->show();
    }

    public function reviewStatus(int $id, bool $suspend, AdminUserDirectory $directory): void
    {
        $actor = $this->actor();
        $user = $directory->find($id);
        if ($user->id === $actor->id || $user->admin_permissions_exists) {
            throw ValidationException::withMessages(['accountStatus' => __('This account cannot be suspended or reactivated here.')]);
        }
        $this->resetValidation('accountStatus');
        $this->selectedId = $id;
        unset($this->details);
        $this->statusReview = ['id' => $id, 'suspend' => $suspend, 'was_suspended' => $user->isSuspended(), 'version' => $user->auth_version];
        Flux::modal('admin-user-details')->show();
        $this->dispatch('account-status-review');
    }

    public function confirmStatus(ManageAccountStatus $action): void
    {
        $actor = $this->actor();
        $review = $this->statusReview;
        abort_if($review === null, 404);

        $changed = $action->change($actor->id, $review['id'], $review['suspend'], $review['was_suspended'], $review['version']);
        $this->closeDialog();
        Flux::modal('admin-user-details')->close();
        unset($this->users);
        if ($changed) {
            Flux::toast(variant: 'success', text: $review['suspend'] ? __('Account suspended') : __('Account reactivated'));
        }
    }

    public function closeDialog(): void
    {
        $this->actor();
        $this->selectedId = null;
        $this->statusReview = null;
        $this->resetValidation('accountStatus');
        unset($this->details);
    }

    private function actor(): User
    {
        Gate::authorize('manage-users');
        $actor = Auth::user();
        abort_unless($actor->id === $this->actorId, 403);

        return $actor;
    }
};
