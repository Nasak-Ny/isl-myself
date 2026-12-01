<?php

use App\Models\User;
use App\Models\UserFeaturePreference;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Gate;

test('eligible accounts see a localized fitness workspace and the active sidebar destination', function (string $locale, string $heading, string $profilePrompt, string $profileTitle) {
    $user = User::factory()->onboarded()->create(['locale' => $locale]);

    $response = $this->actingAs($user)->get(route('fitness.index'))->assertOk()
        ->assertSeeHtml('<html lang="'.$locale.'"')
        ->assertSeeText($heading)
        ->assertSeeText($profilePrompt)
        ->assertSeeText($profileTitle)
        ->assertSeeHtml('href="'.route('fitness.profile').'"');

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    expect($document->querySelector('h1')?->textContent)->toBe($heading);
    expect($document->querySelector('nav [data-flux-sidebar-item][aria-current="page"]')?->getAttribute('href'))->toBe(route('fitness.index'));
    expect($document->querySelector('[data-flux-breadcrumbs] a')?->getAttribute('href'))->toBe(route('dashboard'));
    expect($document->querySelector('#workspace-content ul a'))->toBeNull();
})->with([
    'English' => ['en', 'Health & Fitness', 'Add optional details about your height, activity, and training.', 'Fitness profile'],
    'Khmer' => ['km', 'សុខភាព និងកាយសម្បទា', 'អ្នកអាចបន្ថែមព័ត៌មានអំពីកម្ពស់ សកម្មភាព និងការហាត់ប្រាណ។', 'ប្រវត្តិរូបកាយសម្បទា'],
]);

test('guests are redirected to sign in from the fitness workspace', function () {
    $this->get('/fitness')->assertRedirect(route('login'));
});

test('accounts without completed onboarding are redirected to their setup', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('fitness.index'))->assertRedirect(route('onboarding.index'));
});

test('completed local accounts can open fitness before verifying email', function () {
    $user = User::factory()->onboarded()->unverified()->create();
    app()->detectEnvironment(fn (): string => 'local');

    $this->actingAs($user)->get(route('fitness.index'))->assertOk();

    expect($user->refresh()->email_verified_at)->toBeNull();
});

test('unverified accounts outside local development must verify before opening fitness', function (string $environment) {
    $user = User::factory()->onboarded()->unverified()->create();
    app()->detectEnvironment(fn (): string => $environment);

    $this->actingAs($user)->get(route('fitness.index'))->assertRedirect(route('verification.notice'));
})->with(['production', 'staging']);

test('a denied fitness ability removes the link and forbids direct access', function () {
    $user = User::factory()->onboarded()->create();
    Gate::define('access-fitness', fn (User $user): bool => false);

    $this->actingAs($user)->get(route('fitness.index'))->assertForbidden();
    $this->get(route('dashboard'))->assertOk()->assertDontSeeHtml('href="'.route('fitness.index').'"');
});

test('a saved hidden domain leaves direct fitness access available', function () {
    $user = User::factory()->onboarded()->create();
    UserFeaturePreference::factory()->for($user)->create(['is_enabled' => false]);

    $this->actingAs($user)->get(route('fitness.index'))->assertOk()
        ->assertSeeText('Health & Fitness')
        ->assertDontSeeHtml('href="'.route('fitness.index').'"');

    $this->assertDatabaseHas('user_feature_preferences', ['user_id' => $user->id, 'is_enabled' => false]);
});
