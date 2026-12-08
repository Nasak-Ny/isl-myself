<?php

use App\Models\User;
use App\Support\AccountEligibility;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk()->assertSee([route('policy.privacy'), route('policy.terms')])->assertDontSee('name="date_of_birth"', false);
});

test('new users can register', function () {
    $this->freezeSecond();
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'adult_confirmed' => '1',
        'terms_accepted' => '1',
        'policy_version' => AccountEligibility::POLICY_VERSION,
        'eligibility_acknowledged_at' => '1999-01-01 00:00:00',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    $user = User::where('email', 'test@example.com')->sole();
    expect($user->eligibility_acknowledged_at->toDateTimeString())->toBe(now()->toDateTimeString());
    expect($user->eligibility_policy_version)->toBe(AccountEligibility::POLICY_VERSION);
    expect($user->profile)->toBeNull();
});

test('registration validates the two acknowledgements and current policy version on the server', function (array $acknowledgement, array $errors) {
    $this->postJson(route('register.store'), [
        'name' => 'Test User',
        'email' => 'eligibility@example.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$acknowledgement,
    ])->assertUnprocessable()->assertJsonValidationErrors($errors);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'eligibility@example.test']);
})->with([
    'missing fields' => [[], ['adult_confirmed', 'terms_accepted', 'policy_version']],
    'age not confirmed' => [['adult_confirmed' => '0', 'terms_accepted' => '1', 'policy_version' => AccountEligibility::POLICY_VERSION], ['adult_confirmed']],
    'terms declined' => [['adult_confirmed' => '1', 'terms_accepted' => '0', 'policy_version' => AccountEligibility::POLICY_VERSION], ['terms_accepted']],
    'stale policy' => [['adult_confirmed' => '1', 'terms_accepted' => '1', 'policy_version' => 'older'], ['policy_version']],
]);
