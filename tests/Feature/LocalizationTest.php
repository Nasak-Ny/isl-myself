<?php

use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

test('public pages default to English and show the application brand', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSeeHtml('<html lang="en">')
        ->assertSee('ISL MYself')
        ->assertDontSee('Laravel');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Log in to your account');
});

test('guests can switch languages and keep their selection when navigating', function () {
    $this->from(route('home'))
        ->post(route('locale.update'), ['locale' => 'km'])
        ->assertRedirect(route('home'))
        ->assertSessionHas('locale', 'km');

    $this->get(route('login'))
        ->assertOk()
        ->assertSeeHtml('<html lang="km"')
        ->assertSee('ចូលគណនីរបស់អ្នក');

    $this->from(route('login'))
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('login'))
        ->assertSessionHas('locale', 'en');

    $this->get(route('login'))->assertSee('Log in to your account');
});

test('an unsupported stored guest locale falls back to English', function () {
    $this->withSession(['locale' => 'fr'])
        ->get(route('home'))
        ->assertOk()
        ->assertSeeHtml('<html lang="en">');
});

test('accounts use the session language until they save a preference that survives signing out and back in', function () {
    $user = User::factory()->onboarded()->create();

    $this->withSession(['locale' => 'km'])
        ->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeHtml('<html lang="km"');

    $this->from(route('dashboard'))
        ->post(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('locale', 'km');

    expect($user->fresh()->locale)->toBe('en');

    $this->get(route('dashboard'))->assertSeeHtml('<html lang="en"');
    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();

    $this->withSession(['locale' => 'km'])
        ->post(route('login'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
    $this->get(route('dashboard'))->assertSeeHtml('<html lang="en"');
});

test('the language endpoint only changes the authenticated account', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $otherUser = User::factory()->onboarded()->create(['locale' => 'en']);

    $this->actingAs($user)
        ->post(route('locale.update'), ['locale' => 'km', 'user_id' => $otherUser->id])
        ->assertRedirect();

    expect($user->fresh()->locale)->toBe('km');
    expect($otherUser->fresh()->locale)->toBe('en');

    $this->actingAs($otherUser)->get(route('dashboard'))->assertSeeHtml('<html lang="en"');
});

test('unsupported language input leaves guest and account preferences untouched', function () {
    $this->withSession(['locale' => 'km'])
        ->postJson(route('locale.update'), ['locale' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale')
        ->assertSessionHas('locale', 'km');

    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)
        ->postJson(route('locale.update'), ['locale' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale');

    expect($user->fresh()->locale)->toBe('en');
});

test('a separate Livewire request localizes validation for the account language', function () {
    $user = User::factory()->create(['locale' => 'km', 'name' => 'Dashboard']);

    $page = $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('ការកំណត់គណនី - ISL MYself')
        ->assertSee('Dashboard');

    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    expect($matches)->toHaveCount(2);

    app()->setLocale('en');

    $response = $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
            'updates' => ['name' => ''],
            'calls' => [['path' => '', 'method' => 'updateProfileInformation', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertOk();

    expect($response->json('components.0.effects.html'))->toContain('សូមបំពេញវាល ឈ្មោះ។');
    expect($user->fresh()->name)->toBe('Dashboard');
});

test('incorrect credentials are rejected in the guest language', function () {
    $user = User::factory()->create();

    $this->withSession(['locale' => 'km'])
        ->post(route('login'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'ព័ត៌មានចូលគណនីមិនត្រឹមត្រូវទេ។']);

    $this->assertGuest();
});

test('verification and reset emails use the recipient language', function () {
    $user = User::factory()->unverified()->create(['locale' => 'km']);
    $transport = Mail::mailer()->getSymfonyTransport();

    $user->sendEmailVerificationNotification();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertSessionHas('status', __('passwords.sent', locale: 'en'));

    $subjects = $transport->messages()
        ->map(fn ($message) => $message->getOriginalMessage()->getSubject())
        ->all();

    expect($subjects)->toBe([
        'ផ្ទៀងផ្ទាត់អាសយដ្ឋានអ៊ីមែលរបស់អ្នក',
        'កំណត់ពាក្យសម្ងាត់របស់អ្នកឡើងវិញ',
    ]);
});
