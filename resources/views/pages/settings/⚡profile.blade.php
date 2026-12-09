<?php

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Account settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';

    #[Locked]
    public int $ownerId;

    #[Locked]
    public bool $returnToVerification = false;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $user = Auth::user();
        $this->ownerId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->returnToVerification = request()->query('from') === 'verification' && ! $user->hasVerifiedEmail();
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $validated = $this->validate($this->profileRules($user->id));

        $updated = DB::transaction(function () use ($user, $validated): User {
            $current = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            abort_if($current->isSuspended() || $current->auth_version !== $user->auth_version, 403);
            if ($current->email !== $validated['email']) {
                Password::broker(config('fortify.passwords'))->deleteToken($current);
                $current->email_verified_at = null;
            }
            $current->fill($validated)->save();

            return $current;
        }, attempts: 3);
        Auth::setUser($updated);

        if ($this->returnToVerification) {
            if ($updated->wasChanged('email')) {
                Session::flash('status', 'verification-email-updated');
            }
            $this->redirectRoute('verification.notice');

            return;
        }

        Flux::toast(variant: 'success', text: __('Account updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();
        abort_unless($user->id === $this->ownerId, 403);

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Account settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Account')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required :autofocus="! $returnToVerification" autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required :autofocus="$returnToVerification" autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>
    </x-pages::settings.layout>
</section>
