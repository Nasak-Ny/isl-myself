<?php

use App\Support\WorkspaceNavigation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $ownerId;

    public function mount(): void
    {
        Gate::authorize('manage-personal-settings');
        $this->ownerId = Auth::id();
    }

    #[On('module-visibility-saved')]
    public function refreshNavigation(): void
    {
        unset($this->domains);
    }

    #[Computed]
    public function domains(): array
    {
        Gate::authorize('manage-personal-settings');
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        return app(WorkspaceNavigation::class)->domainsFor($user);
    }
}; ?>

@include('partials.workspace-sidebar-domains', ['domains' => $this->domains])
