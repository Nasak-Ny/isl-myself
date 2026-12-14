<?php

use App\Models\FitnessProfile;
use App\Models\User;
use App\Models\UserPreference;
use App\Support\FeatureRegistry;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('an existing account opens and saves a blank fitness form without creating a record', function () {
    $user = User::factory()->onboarded()->create();

    $this->actingAs($user)->get(route('fitness.profile'))->assertOk()
        ->assertSeeText('These details are private. You can leave any field blank.')
        ->assertSee(route('preferences.edit'));
    Livewire::test('pages::fitness.profile')
        ->assertSet('heightCm', null)
        ->assertSet('trainingExperience', null)
        ->assertSet('activityLevel', null)
        ->assertSet('trainingEnvironment', null)
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseEmpty('fitness_profiles');
});

test('repeated fitness profile saves update the single record and preserve creation time', function () {
    $user = User::factory()->onboarded()->create();
    $this->actingAs($user);
    $this->freezeSecond();

    $form = Livewire::test('pages::fitness.profile')
        ->set('heightCm', '172.45')
        ->set('trainingExperience', 'intermediate')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', slots: ['text' => 'Fitness profile saved.']);

    $profile = $user->fitnessProfile()->firstOrFail();
    expect($profile->height_cm)->toBe('172.45');
    expect($profile->activity_level)->toBeNull();
    expect($profile->training_environment)->toBeNull();

    $this->travel(1)->minutes();
    $form->set('heightCm', '173.25')->set('trainingEnvironment', 'mixed')->call('save')->assertHasNoErrors();

    $this->assertDatabaseCount('fitness_profiles', 1);
    $updated = $profile->fresh();
    expect($updated->created_at->equalTo($profile->created_at))->toBeTrue();
    expect($updated->updated_at->greaterThan($profile->updated_at))->toBeTrue();
    expect($updated->height_cm)->toBe('173.25');
    Livewire::test('pages::fitness.profile')->assertSet('heightCm', '173.25')->assertSet('trainingEnvironment', 'mixed');
});

test('saved optional details can all be cleared and the workspace returns to its optional prompt', function () {
    $user = User::factory()->onboarded()->create();
    $profile = FitnessProfile::factory()->for($user)->create();
    $this->actingAs($user)->get(route('fitness.index'))->assertOk()
        ->assertSeeText('You have saved fitness details. You can update them anytime.');

    Livewire::test('pages::fitness.profile')
        ->set('heightCm', '')
        ->set('trainingExperience', '')
        ->set('activityLevel', null)
        ->set('trainingEnvironment', '')
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseHas('fitness_profiles', [
        'id' => $profile->id,
        'height_cm' => null,
        'training_experience' => null,
        'activity_level' => null,
        'training_environment' => null,
    ]);
    $this->get(route('fitness.index'))->assertOk()
        ->assertSeeText('Add optional details about your height, activity, and training.');
});

test('the allowed fitness selections are saved as stable values', function (string $experience, string $activity, string $environment) {
    $user = User::factory()->onboarded()->create();

    Livewire::actingAs($user)->test('pages::fitness.profile')
        ->set('trainingExperience', $experience)
        ->set('activityLevel', $activity)
        ->set('trainingEnvironment', $environment)
        ->call('save')->assertHasNoErrors();

    $this->assertDatabaseHas('fitness_profiles', [
        'user_id' => $user->id,
        'height_cm' => null,
        'training_experience' => $experience,
        'activity_level' => $activity,
        'training_environment' => $environment,
    ]);
})->with([
    ['beginner', 'sedentary', 'gym'],
    ['intermediate', 'lightly_active', 'home'],
    ['advanced', 'moderately_active', 'outdoor'],
    ['beginner', 'very_active', 'mixed'],
    ['beginner', 'extremely_active', 'gym'],
]);

test('unsupported selections are rejected', function (string $field, mixed $value) {
    $user = User::factory()->onboarded()->create();

    Livewire::actingAs($user)->test('pages::fitness.profile')->set($field, $value)->call('save')
        ->assertHasErrors([$field]);

    $this->assertDatabaseEmpty('fitness_profiles');
})->with([
    ['trainingExperience', 'expert'],
    ['activityLevel', 'active'],
    ['trainingEnvironment', 'office'],
    ['trainingEnvironment', ['gym']],
]);

test('invalid metric heights are rejected without changing the profile', function (string $height) {
    $user = User::factory()->onboarded()->create();
    $profile = FitnessProfile::factory()->for($user)->create(['height_cm' => '172.45']);

    Livewire::actingAs($user)->test('pages::fitness.profile')->set('heightCm', $height)->call('save')
        ->assertHasErrors(['heightCm']);

    expect($profile->fresh()->height_cm)->toBe('172.45');
})->with(['0', '-160', '49.99', '300.01', '171.101', 'not a number', 'NaN', 'Infinity', '1e309']);

test('imperial entries use exact centimeters and round only for storage', function (string $feet, ?string $inches, string $centimeters) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => 'imperial']);

    Livewire::actingAs($user)->test('pages::fitness.profile')
        ->assertSet('measurementSystem', 'imperial')
        ->set('heightFeet', $feet)
        ->set('heightInches', $inches)
        ->call('save')->assertHasNoErrors();

    expect($user->fitnessProfile()->firstOrFail()->height_cm)->toBe($centimeters);
})->with([
    'exact conversion' => ['5', '7', '170.18'],
    'half cent' => ['5', '7.25', '170.82'],
    'whole feet' => ['6', null, '182.88'],
]);

test('invalid imperial parts or total heights are rejected', function (string $feet, string $inches, string $error) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => 'imperial']);

    Livewire::actingAs($user)->test('pages::fitness.profile')->set('heightFeet', $feet)->set('heightInches', $inches)
        ->call('save')->assertHasErrors([$error]);

    $this->assertDatabaseEmpty('fitness_profiles');
})->with([
    'fractional feet' => ['5.5', '4', 'heightFeet'],
    'negative feet' => ['-1', '5', 'heightFeet'],
    'too many feet' => ['10', '0', 'heightFeet'],
    'negative inches' => ['5', '-1', 'heightInches'],
    'twelve inches' => ['5', '12', 'heightInches'],
    'too much precision' => ['5', '7.1111', 'heightInches'],
    'below minimum before rounding' => ['1', '7.685', 'heightInches'],
    'above maximum before rounding' => ['9', '10.111', 'heightInches'],
]);

test('previously stored metric heights round trip through imperial editing without drift', function (string $cm, string $feet, string $inches) {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => 'imperial']);
    $profile = FitnessProfile::factory()->for($user)->create(['height_cm' => $cm]);

    Livewire::actingAs($user)->test('pages::fitness.profile')
        ->assertSet('heightFeet', $feet)
        ->assertSet('heightInches', $inches)
        ->set('trainingExperience', 'advanced')
        ->call('save')->assertHasNoErrors();

    expect($profile->refresh()->height_cm)->toBe($cm);
    expect($profile->training_experience)->toBe('advanced');
})->with([
    'minimum' => ['50.00', '1', '7.686'],
    'ordinary height' => ['170.00', '5', '6.929'],
    'maximum' => ['300.00', '9', '10.11'],
]);

test('clearing both imperial fields clears the saved height', function () {
    $user = User::factory()->onboarded()->create();
    UserPreference::factory()->for($user)->create(['measurement_system' => 'imperial']);
    $profile = FitnessProfile::factory()->for($user)->create();

    Livewire::actingAs($user)->test('pages::fitness.profile')->set('heightFeet', null)->set('heightInches', '')
        ->call('save')->assertHasNoErrors();

    expect($profile->refresh()->height_cm)->toBeNull();
});

test('changing the measurement preference elsewhere requires reloading an open form before saving', function () {
    $user = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($user)->create(['measurement_system' => 'metric']);
    $profile = FitnessProfile::factory()->for($user)->create();
    $form = Livewire::actingAs($user)->test('pages::fitness.profile')->set('heightCm', '175.00');

    $preferences->update(['measurement_system' => 'imperial']);
    $form->call('save')->assertHasErrors(['measurementSystem']);

    expect($profile->refresh()->height_cm)->toBe('170.00');
});

test('account deletion cascades to only that account and the schema prevents duplicate profiles', function () {
    $owner = User::factory()->create();
    $profile = FitnessProfile::factory()->for($owner)->create();
    $other = FitnessProfile::factory()->create();

    expect(fn () => FitnessProfile::factory()->for($owner)->create())->toThrow(UniqueConstraintViolationException::class);

    $owner->delete();

    $this->assertModelMissing($profile);
    $this->assertModelExists($other);
});

test('guests need to sign in and cannot mount the fitness profile component', function () {
    $this->get('/fitness/profile')->assertRedirect(route('login'));
    Livewire::test('pages::fitness.profile')->assertForbidden();
});

test('incomplete onboarding prevents both route access and direct form mounting', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('fitness.profile'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.profile')->assertForbidden();
});

test('the local verification bypass lets an onboarded account save fitness details', function () {
    $user = User::factory()->onboarded()->unverified()->create();
    app()->detectEnvironment(fn (): string => 'local');

    $this->actingAs($user)->get(route('fitness.profile'))->assertOk();
    Livewire::test('pages::fitness.profile')->set('heightCm', '180')->call('save')->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->toBeNull();
    expect($user->fitnessProfile->height_cm)->toBe('180.00');
});

test('non-local unverified users cannot open or mount fitness profiles', function (string $environment) {
    $user = User::factory()->onboarded()->unverified()->create();
    app()->detectEnvironment(fn (): string => $environment);

    $this->actingAs($user)->get(route('fitness.profile'))->assertRedirect(route('verification.notice'));
    Livewire::test('pages::fitness.profile')->assertForbidden();
})->with(['production', 'staging']);

test('a denied fitness ability blocks a save from an already open profile form', function () {
    $user = User::factory()->onboarded()->create();
    $profile = FitnessProfile::factory()->for($user)->create();
    $form = Livewire::actingAs($user)->test('pages::fitness.profile')->set('heightCm', '175');

    Gate::define('access-fitness', fn (User $user): bool => false);
    $form->call('save')->assertForbidden();

    expect($profile->refresh()->height_cm)->toBe('170.00');
});

test('fitness form values are isolated across accounts and a stale request cannot save for either account', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $profile = FitnessProfile::factory()->for($owner)->create(['height_cm' => '171.23']);
    $otherProfile = FitnessProfile::factory()->for($other)->create(['height_cm' => '189.47']);

    $page = $this->actingAs($owner)->get(route('fitness.profile', ['user_id' => $other->id]))->assertOk()
        ->assertSee('171.23')->assertDontSee('189.47');
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    expect($matches)->toHaveCount(2);
    $this->actingAs($other)->get(route('fitness.profile'))->assertOk()->assertSee('189.47')->assertDontSee('171.23');

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'),
            'updates' => ['heightCm' => '179'],
            'calls' => [['path' => '', 'method' => 'save', 'params' => []]],
        ]],
    ], ['X-Livewire' => 'true'])->assertForbidden();

    expect($profile->refresh()->height_cm)->toBe('171.23');
    expect($otherProfile->refresh()->height_cm)->toBe('189.47');
});

test('module and parent visibility can be switched independently without deleting or exposing profile data', function () {
    $user = User::factory()->onboarded()->create();
    $profile = FitnessProfile::factory()->for($user)->create(['height_cm' => '172.35']);
    $this->actingAs($user);
    $link = 'href="'.route('fitness.profile').'"';

    $this->get(route('fitness.index'))->assertOk()->assertSeeHtml($link)->assertDontSeeText('172.35');
    $modules = Livewire::test('pages::settings.modules');
    $modules->call('saveVisibility', 'fitness_profile', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertOk()->assertDontSeeHtml($link)->assertDontSeeText('You have saved fitness details.');
    $this->get(route('fitness.profile'))->assertOk()->assertSee('172.35');

    $modules->call('saveVisibility', 'health_fitness', false)->assertReturned(true);
    Livewire::test('pages::settings.modules')->assertSet('visibility.fitness_profile', false)
        ->call('saveVisibility', 'health_fitness', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertOk()->assertDontSeeHtml($link);

    Livewire::test('pages::settings.modules')->call('saveVisibility', 'fitness_profile', true)->assertReturned(true)
        ->call('saveVisibility', 'health_fitness', false)->assertReturned(true);
    $this->get(route('dashboard'))->assertOk()->assertDontSeeHtml($link);
    $this->get(route('fitness.index'))->assertOk()->assertDontSeeHtml($link);
    Livewire::test('pages::settings.modules')->assertSet('visibility.fitness_profile', true)
        ->call('saveVisibility', 'health_fitness', true)->assertReturned(true);

    $this->get(route('fitness.index'))->assertOk()->assertSeeHtml($link);
    $this->get(route('dashboard'))->assertOk()->assertSeeHtml($link);
    $this->assertDatabaseMissing('user_feature_preferences', ['user_id' => $user->id, 'feature_key' => FeatureRegistry::FITNESS_PROFILE]);
    expect($profile->refresh()->height_cm)->toBe('172.35');
});

test('the fitness form uses Khmer copy and localized validation with the saved measurement preference', function () {
    $user = User::factory()->onboarded()->create(['locale' => 'km']);
    UserPreference::factory()->for($user)->create(['measurement_system' => 'imperial']);

    $this->actingAs($user)->get(route('fitness.profile'))->assertOk()
        ->assertSeeHtml('<html lang="km"')
        ->assertSeeText('ប្រវត្តិរូបកាយសម្បទា')
        ->assertSeeText('បញ្ចូលកម្ពស់យោងស្មើនឹង ៥០–៣០០ សង់ទីម៉ែត្រ។')
        ->assertSeeText('ហ្វីត')
        ->assertSeeText('អ៊ីញ')
        ->assertSee(route('appearance.edit'));

    Livewire::test('pages::fitness.profile')->set('heightFeet', '5')->set('heightInches', '12')
        ->call('save')->assertHasErrors(['heightInches'])
        ->assertSeeText('វាល អ៊ីញ ត្រូវតែស្ថិតនៅចន្លោះ 0 និង 11.999។');
});
