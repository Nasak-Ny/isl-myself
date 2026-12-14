<?php

use App\Models\CardioActivity;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('cardio history combines inclusive civil dates, type and exact or missing intensity', function () {
    $owner = User::factory()->onboarded()->create();
    $activities = CardioActivity::factory()->for($owner);
    $activities->create(['activity_date' => '2026-12-01', 'intensity' => 7, 'notes' => 'First day run']);
    $activities->create(['activity_date' => '2026-12-03', 'intensity' => 7, 'notes' => 'Last day run']);
    $activities->create(['activity_date' => '2026-12-02', 'intensity' => null, 'notes' => 'Unrated run']);
    $activities->create(['activity_date' => '2026-12-02', 'activity_type' => 'walking', 'intensity' => 7, 'notes' => 'Midday walk']);
    $activities->create(['activity_date' => '2026-11-30', 'intensity' => 7, 'notes' => 'Earlier run']);
    $activities->create(['activity_date' => '2026-12-04', 'intensity' => 7, 'notes' => 'Later run']);

    Livewire::actingAs($owner)->test('pages::fitness.cardio-history')
        ->set('filterInput.from', '2026-12-01')->assertDontSeeText('Earlier run')->assertSeeText('Later run')
        ->set('filterInput.to', '2026-12-03')->assertDontSeeText('Later run')
        ->set('filterInput.activity_type', 'running')->assertDontSeeText('Midday walk')
        ->set('filterInput.intensity', '7')->assertSeeText(['First day run', 'Last day run', 'Activities found: 2'])
        ->assertDontSeeText('Unrated run')
        ->set('filterInput.intensity', 'missing')->assertSeeText(['Unrated run', 'Activities found: 1'])
        ->assertDontSeeText('First day run')
        ->set('filterInput.to', '2026-11-30')->assertHasErrors('filterInput.to')->assertSeeText('Unrated run')
        ->assertSeeText('Showing results for the last valid filters.')
        ->set('filterInput.to', '2026-12-03')->set('filterInput.activity_type', 'rowing')->assertHasErrors('filterInput.activity_type')
        ->set('filterInput.activity_type', 'cycling')->assertSeeText('No cardio activities match your filters.')
        ->set('filterInput.intensity', '11')->assertHasErrors('filterInput.intensity')
        ->call('resetFilters')->assertHasNoErrors()->assertSeeText(['Earlier run', 'Later run', 'Activities found: 6']);
});

test('cardio history paginates deterministically and reuses correction and removal on filtered records', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 09:00', 'Asia/Phnom_Penh'));
    $owner = User::factory()->onboarded()->create();
    $activities = CardioActivity::factory()->for($owner);
    $first = $activities->create(['activity_date' => '2026-12-12', 'notes' => 'First saved run']);
    $activities->count(12)->create(['activity_date' => '2026-12-12']);
    $last = $activities->create(['activity_date' => '2026-12-12', 'notes' => 'Most recently saved run']);

    Livewire::actingAs($owner)->test('pages::fitness.cardio-history')
        ->set('filterInput.activity_type', 'running')->assertSeeText('Most recently saved run')->assertDontSeeText('First saved run')
        ->call('setPage', 2)->assertSeeText('First saved run')->assertDontSeeText('Most recently saved run')
        ->set('filterInput.intensity', 'missing')->assertSet('paginators.page', 1)
        ->call('setPage', 2)->call('editActivity', $first->id)
        ->set('draft.activity_type', 'walking')->call('saveActivity')->assertHasNoErrors()->assertDontSeeText('First saved run')
        ->call('setPage', 2)->call('confirmRemoval', $last->id)->assertSeeText('Remove Running on 12/12/2026?')
        ->call('removeActivity')->assertHasNoErrors()->assertSet('paginators.page', 1)
        ->set('filterInput.activity_type', 'walking')->assertSeeText('First saved run');

    expect($first->fresh()->activity_type)->toBe('walking');
    $this->assertModelMissing($last);
});

test('cardio history shows preferred units and excludes another account from results and actions', function () {
    $owner = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $owner->preferences()->updateOrCreate([], ['measurement_system' => 'imperial']);
    $foreign = CardioActivity::factory()->for($other)->create(['notes' => 'Private foreign note']);
    CardioActivity::factory()->for($owner)->create(['activity_date' => '2026-12-11', 'distance_metres' => 5000, 'notes' => 'Park run']);

    $this->get(route('fitness.workouts.cardio.history'))->assertRedirect(route('login'));
    $this->actingAs($owner)->get(route('fitness.workouts.cardio.history'))->assertOk()
        ->assertSeeText(['3.107 mi', '9:39 / mi', 'Park run', 'Activities found: 1'])
        ->assertDontSeeText('Private foreign note');
    Livewire::test('pages::fitness.cardio-history')->call('editActivity', $foreign->id)->assertNotFound();
    Livewire::test('pages::fitness.cardio-history')->call('confirmRemoval', $foreign->id)->assertNotFound();
    $this->assertModelExists($foreign);

    $registry = app(FeatureRegistry::class);
    $registry->setVisibility($owner, FeatureRegistry::CARDIO, true);
    $this->get(route('fitness.workouts.cardio.history'))->assertSee('data-workouts-navigation', escape: false);
    $this->get(route('fitness.workouts'))->assertOk()
        ->assertSeeText(['Strength training', 'Start empty workout'])->assertDontSeeText('Cardio history');
});
