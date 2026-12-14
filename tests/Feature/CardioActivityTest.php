<?php

use App\Actions\ManageCardioActivity;
use App\Models\CardioActivity;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\FeatureRegistry;
use App\Support\WorkspaceNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Str;
use Livewire\Livewire;

function cardioDraft(User $owner, array $values = []): array
{
    return array_replace([
        'activity_type' => 'running', 'activity_date' => $owner->preferences->localDate()->toDateString(),
        'minutes' => 30, 'seconds' => 0,
    ], $values);
}

test('cardio logs are editable and deletion requires an owned confirmation', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $this->actingAs($owner)->get(route('fitness.workouts.cardio'))->assertOk()->assertSeeText('No cardio activities yet.');

    $page = Livewire::test('pages::fitness.cardio')->call('newActivity')
        ->assertSet('draft.activity_date', '2026-12-12')
        ->set('draft.activity_type', 'running')->set('draft.minutes', 30)
        ->set('draft.distance', '6')->set('draft.intensity', '7')->set('draft.notes', 'Morning route')
        ->call('saveActivity')->assertHasNoErrors()
        ->assertSeeText(['6 km', '5:00 / km', '7/10', 'Morning route', '12/12/2026']);
    $activity = $owner->cardioActivities()->sole();
    expect($activity->distance_metres)->toBe(6000)->and($activity->duration_seconds)->toBe(1800)
        ->and($activity->activity_count)->toBeNull()->and($activity->intensity)->toBe(7);

    $page->call('editActivity', $activity->id)->set('draft.activity_type', 'boxing')
        ->assertSet('draft.distance', null)->assertSeeText('Round count')
        ->set('draft.activity_count', '3')->set('draft.intensity', '')->set('draft.activity_date', '2026-12-11')
        ->call('saveActivity')->assertHasNoErrors()->assertSeeText(['Boxing', '11/12/2026'])
        ->assertDontSeeText(['6 km', '5:00 / km', '7/10']);
    expect($activity->fresh()->activity_count)->toBe(3)->and($activity->fresh()->intensity)->toBeNull()
        ->and($activity->fresh()->distance_metres)->toBeNull()->and($activity->fresh()->revision)->toBe(1);

    $page->call('confirmRemoval', $activity->id)->assertSeeText('Remove Boxing on 11/12/2026?')
        ->call('cancelRemoval')->assertSet('pendingRemoval', null);
    $this->assertModelExists($activity);
    $page->call('confirmRemoval', $activity->id)->call('removeActivity')->assertHasNoErrors()->assertSeeText('No cardio activities yet.');
    $this->assertModelMissing($activity);
    expect($owner->workoutSessions()->count())->toBe(0);
});

test('cardio enforces its activity date and metric rules and keeps omitted values null', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12T01:00:00+00:00'));
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['timezone' => 'America/Los_Angeles']);
    $page = Livewire::actingAs($owner)->test('pages::fitness.cardio')->call('newActivity')
        ->assertSet('draft.activity_date', '2026-12-11')
        ->set('draft.activity_type', 'skipping_rope')->set('draft.activity_date', '2026-12-12')
        ->set('draft.distance', '15')->set('draft.activity_count', '0')->set('draft.intensity', 11)
        ->call('saveActivity')->assertHasErrors(['draft.activity_date', 'draft.distance', 'draft.activity_count', 'draft.intensity'])
        ->set('draft.activity_date', '2026-12-11')->set('draft.distance', '')->set('draft.activity_count', '448')->set('draft.intensity', '')
        ->call('saveActivity')->assertHasErrors('draft.minutes')
        ->set('draft.minutes', '1440')->set('draft.seconds', '1')
        ->call('saveActivity')->assertHasErrors('draft.minutes')
        ->set('draft.minutes', '14')->set('draft.seconds', '5')
        ->call('saveActivity')->assertHasNoErrors()->assertSeeText('448');
    $rope = $owner->cardioActivities()->sole();
    expect($rope->activity_date->toDateString())->toBe('2026-12-11')->and($rope->duration_seconds)->toBe(845)
        ->and($rope->distance_metres)->toBeNull()->and($rope->intensity)->toBeNull()->and($rope->notes)->toBeNull();
    $page->call('newActivity')->set('draft.activity_type', 'unsupported')->set('draft.minutes', '10')
        ->call('saveActivity')->assertHasErrors('draft.activity_type');
    expect($owner->cardioActivities()->count())->toBe(1);
});

test('walking and cycling use canonical metres and switching display units preserves the stored measurement', function () {
    $owner = User::factory()->onboarded()->create();
    $action = app(ManageCardioActivity::class);
    $walk = $action->save($owner, cardioDraft($owner, ['activity_type' => 'walking', 'distance' => '1.610']), 'metric', (string) Str::uuid());
    expect($walk->distance_metres)->toBe(1610);
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);

    $page = Livewire::actingAs($owner->fresh())->test('pages::fitness.cardio')->assertSeeText('1 mi')
        ->call('editActivity', $walk->id)->assertSet('draft.distance', '1')
        ->set('draft.notes', 'Same distance')->call('saveActivity')->assertHasNoErrors()
        ->call('newActivity')->set('draft.activity_type', 'cycling')->set('draft.minutes', 30)->set('draft.distance', '12.5')
        ->call('saveActivity')->assertHasNoErrors()->assertSeeText(['12.5 mi', '25.0 mph']);
    expect($walk->fresh()->distance_metres)->toBe(1610)
        ->and($owner->cardioActivities()->where('activity_type', 'cycling')->sole()->distance_metres)->toBe(20117);

    $page->call('editActivity', $walk->id)->set('draft.distance', '2');
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'metric']);
    $page->call('saveActivity')->assertHasErrors('activity');
    expect($walk->fresh()->distance_metres)->toBe(1610);
});

test('cardio rejects excessive distances, unsupported metrics and unauthorized attributes', function () {
    $owner = User::factory()->onboarded()->create();
    $page = Livewire::actingAs($owner)->test('pages::fitness.cardio')->call('newActivity')
        ->set('draft.activity_type', 'other')->set('draft.minutes', '1')->set('draft.distance', '0.0001')
        ->set('draft.activity_count', '2')->call('saveActivity')->assertHasErrors(['draft.distance', 'draft.activity_count'])
        ->set('draft.activity_count', null)->set('draft.distance', '4.250')
        ->set('draft.user_id', $owner->id)->call('saveActivity')->assertHasErrors('draft')
        ->set('draft', cardioDraft($owner, ['activity_type' => 'other', 'distance' => '4.250']))
        ->call('saveActivity')->assertHasNoErrors()->assertSeeText('4.25 km')->assertDontSeeText(['Pace', 'Speed']);
    expect($owner->cardioActivities()->sole()->distance_metres)->toBe(4250);

    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    Livewire::actingAs($owner->fresh())->test('pages::fitness.cardio')
        ->call('newActivity')->set('draft.activity_type', 'cycling')->set('draft.minutes', 60)
        ->set('draft.distance', '622')->call('saveActivity')->assertHasErrors('draft.distance');
    expect($owner->cardioActivities()->count())->toBe(1);
});

test('retry protection is owner scoped and edits and confirmations reject stale revisions', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $action = app(ManageCardioActivity::class);
    $token = (string) Str::uuid();
    $activity = $action->save($owner, cardioDraft($owner), 'metric', $token);
    expect($action->save($owner, [], 'metric', $token)->id)->toBe($activity->id)
        ->and($action->save($other, cardioDraft($other), 'metric', $token)->id)->not->toBe($activity->id);

    $editor = Livewire::actingAs($owner)->test('pages::fitness.cardio')->call('editActivity', $activity->id)
        ->set('draft.notes', 'Stale note');
    $removal = Livewire::test('pages::fitness.cardio')->call('confirmRemoval', $activity->id);
    $action->save($owner, cardioDraft($owner, ['notes' => 'Newer note']), 'metric', null, $activity->id, $activity->revision);
    $editor->call('saveActivity')->assertHasErrors('activity')->assertSet('draft.notes', 'Stale note');
    $removal->call('removeActivity')->assertHasErrors('activity');
    expect($activity->fresh()->notes)->toBe('Newer note')->and($owner->cardioActivities()->count())->toBe(1);
});

test('cardio routes and logged activities are private and an open form cannot switch accounts', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $activity = CardioActivity::factory()->for($owner)->create(['notes' => 'Owner-only note']);
    $this->get(route('fitness.workouts.cardio'))->assertRedirect(route('login'));
    $this->actingAs($other)->get(route('fitness.workouts.cardio'))->assertOk()->assertDontSeeText('Owner-only note');
    Livewire::test('pages::fitness.cardio')->call('editActivity', $activity->id)->assertNotFound();
    Livewire::test('pages::fitness.cardio')->call('confirmRemoval', $activity->id)->assertNotFound();
    expect(fn () => app(ManageCardioActivity::class)->remove($other, $activity->id, 0))->toThrow(ModelNotFoundException::class);

    $page = Livewire::actingAs($owner)->test('pages::fitness.cardio')->call('editActivity', $activity->id);
    Livewire::actingAs($other);
    $page->call('saveActivity')->assertForbidden();
    expect($activity->fresh()->notes)->toBe('Owner-only note');
});

test('the cardio preference is opt-in and Workouts navigation handles all visibility combinations', function () {
    $owner = User::factory()->onboarded()->create();
    $registry = app(FeatureRegistry::class);
    $navigation = app(WorkspaceNavigation::class);
    $this->actingAs($owner)->get(route('fitness.workouts'))->assertOk()
        ->assertSeeText('Start empty workout')->assertDontSee(route('fitness.workouts.cardio'));
    expect($registry->visibleTo($owner))->not->toHaveKey(FeatureRegistry::CARDIO);
    Livewire::test('pages::settings.modules')->assertSet('visibility.cardio', false)
        ->call('saveVisibility', 'cardio', true)->assertReturned(true)
        ->call('saveVisibility', 'workouts', false)->assertReturned(true);

    $links = fn () => array_column($navigation->domainsFor($owner)[FeatureRegistry::HEALTH_FITNESS]['modules'], 'route');
    expect($links())->toContain('fitness.workouts.cardio')->not->toContain('fitness.workouts');
    $this->get(route('fitness.workouts.cardio'))->assertOk()->assertSeeHtml('data-workouts-navigation')
        ->assertDontSeeText('Strength training');

    $registry->setVisibility($owner, FeatureRegistry::WORKOUTS, true);
    expect($links())->toContain('fitness.workouts', 'fitness.workouts.cardio');
    $this->get(route('fitness.workouts'))->assertOk()->assertSeeText(['Strength training', 'Cardio', 'Start empty workout']);
    $registry->setVisibility($owner, FeatureRegistry::WORKOUTS, false);
    $registry->setVisibility($owner, FeatureRegistry::CARDIO, false);
    $this->get(route('fitness.workouts.cardio'))->assertOk()->assertDontSeeHtml('data-workouts-navigation');

    $registry->setVisibility($owner, FeatureRegistry::CARDIO, true);
    $registry->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, false);
    expect($registry->selectedFor($owner))->toHaveKey(FeatureRegistry::CARDIO)
        ->and($registry->visibleTo($owner))->not->toHaveKey(FeatureRegistry::CARDIO);
});

test('the cardio list paginates in civil date order and renders its labels in Khmer', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    CardioActivity::factory()->for($owner)->create(['activity_date' => '2026-12-01', 'notes' => 'Oldest entry']);
    CardioActivity::factory()->for($owner)->count(12)->create(['activity_type' => 'cycling', 'activity_date' => '2026-12-02']);
    $this->actingAs($owner)->get(route('fitness.workouts.cardio'))->assertOk()->assertSeeText(['លំហាត់បេះដូង', 'ជិះកង់'])
        ->assertDontSeeText('Oldest entry');
    Livewire::test('pages::fitness.cardio')->call('setPage', 2)->assertSeeText('Oldest entry');
});

test('account export and deletion include owned cardio separately from strength sessions', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $activity = CardioActivity::factory()->for($owner)->create([
        'activity_type' => 'other', 'activity_date' => '2026-12-11', 'distance_metres' => 6200,
        'notes' => 'Owned cardio notes',
    ]);
    $foreign = CardioActivity::factory()->for($other)->create(['notes' => 'Foreign cardio notes']);
    $strength = WorkoutSession::factory()->for($owner)->completed()->create();
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $download = $this->post(route('account-data.export'))->assertDownload()->streamedContent();
    $workouts = json_decode($download, true, flags: JSON_THROW_ON_ERROR)['sections']['workouts'];
    expect(array_column($workouts['cardio_activities'], 'id'))->toBe([$activity->id])
        ->and(array_column($workouts['sessions'], 'id'))->toBe([$strength->id])
        ->and($workouts['cardio_activities'][0])->toMatchArray([
            'activity_date' => '2026-12-11', 'distance_metres' => 6200, 'activity_count' => null, 'intensity' => null,
        ])->not->toHaveKeys(['creation_token', 'revision'])
        ->and($download)->not->toContain('Foreign cardio notes');

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])->assertStatus(303);
    $this->assertModelMissing($activity);
    $this->assertModelExists($foreign);
});
