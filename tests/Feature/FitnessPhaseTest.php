<?php

use App\Actions\ManageFitnessPhase;
use App\Actions\SaveFitnessGoal;
use App\Models\FitnessGoalTarget;
use App\Models\FitnessPhase;
use App\Models\Goal;
use App\Models\User;
use App\Models\UserPreference;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Livewire;

test('existing accounts can open phases without creating records and create or edit an active phase', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $this->actingAs($user)->get(route('fitness.phases'))->assertOk()->assertSeeText('No active phase');
    $this->assertDatabaseEmpty('fitness_phases');

    $page = Livewire::test('pages::fitness.phases')
        ->call('newPhase')->assertSet('startDate', '2026-06-01')
        ->set('title', '  Consistent training  ')->set('type', 'strength')->call('savePhase')
        ->assertHasNoErrors()->assertDispatched('toast-show', slots: ['text' => 'Fitness phase saved.']);
    $phase = $user->fitnessPhases()->sole();
    expect($phase->title)->toBe('Consistent training')
        ->and($phase->type)->toBe('strength')
        ->and($phase->notes)->toBeNull()
        ->and($phase->end_date)->toBeNull()
        ->and($phase->ended_at)->toBeNull();
    $this->assertDatabaseHas('fitness_phases', ['id' => $phase->id, 'start_date' => '2026-06-01']);

    $page->call('editPhase', $phase->id)->assertSet('startDate', '2026-06-01')
        ->set('title', 'Maintenance block')->set('type', 'maintenance')
        ->set('notes', ' <b>Private notes</b> ')->set('startDate', '2026-04-01')->call('savePhase')->assertHasNoErrors()
        ->assertSeeText(['Maintenance block', '01/06/2026'])->assertSeeHtml('&lt;b&gt;Private notes&lt;/b&gt;')
        ->assertDontSeeHtml('<b>Private notes</b>');
    expect($phase->refresh()->start_date->toDateString())->toBe('2026-06-01')
        ->and($phase->type)->toBe('maintenance')
        ->and($phase->notes)->toBe('<b>Private notes</b>');
    $page->call('editPhase', $phase->id)->set('notes', '')->call('savePhase')->assertHasNoErrors();
    expect($phase->refresh()->notes)->toBeNull();
    $this->assertDatabaseEmpty('goals');
});

test('every supported phase type can be selected without creating goals', function (string $type, string $label) {
    $user = User::factory()->onboarded()->create();
    Livewire::actingAs($user)->test('pages::fitness.phases')
        ->set('title', 'My fitness focus')->set('type', $type)->call('savePhase')->assertHasNoErrors()
        ->assertSeeText($label);

    expect($user->fitnessPhases()->sole()->type)->toBe($type);
    $this->assertDatabaseEmpty('goals');
})->with([
    ['muscle_gain', 'Muscle gain (Bulking)'],
    ['fat_loss', 'Fat loss (Cutting)'],
    ['recomposition', 'Body recomposition'],
    ['maintenance', 'Maintenance'],
    ['strength', 'Strength development'],
    ['general_fitness', 'General fitness'],
    ['custom', 'Custom'],
]);

test('invalid phase form fields do not create records', function (string $field, mixed $value, string $rule) {
    $user = User::factory()->onboarded()->create();
    Livewire::actingAs($user)->test('pages::fitness.phases')->set('title', 'Training block')
        ->set($field, $value)->call('savePhase')->assertHasErrors([$field => $rule]);
    $this->assertDatabaseEmpty('fitness_phases');
})->with([
    ['title', ' ', 'required'],
    ['title', str_repeat('a', 121), 'max'],
    ['notes', str_repeat('a', 2001), 'max'],
    ['type', 'nutrition', 'in'],
    ['startDate', '0999-12-31', 'after_or_equal'],
    ['startDate', '2026-02-31', 'date_format'],
]);

test('phase date defaults and bounds use the owners local day and civil dates keep their values after a timezone change', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01T00:30:00+07:00'));
    $user = User::factory()->onboarded()->create();
    $preferences = UserPreference::factory()->for($user)->create(['timezone' => 'America/Los_Angeles']);

    $page = Livewire::actingAs($user)->test('pages::fitness.phases')
        ->assertSet('startDate', '2026-05-31')->set('title', 'Local phase')
        ->set('startDate', '2026-06-01')->call('savePhase')->assertHasErrors(['startDate'])
        ->assertSeeText('The start date cannot be in the future.');
    $page->set('startDate', '2026-05-29')->call('savePhase')->assertHasNoErrors();
    $phase = $user->fitnessPhases()->sole();
    $page->call('confirmEnd', $phase->id)->assertSet('endDate', '2026-05-31')
        ->assertSeeText('End this phase?')
        ->set('endDate', '2026-05-28')->call('endPhase')->assertHasErrors(['endDate'])
        ->set('endDate', '2026-06-01')->call('endPhase')->assertHasErrors(['endDate'])
        ->set('endDate', '2026-05-31')->call('endPhase')->assertHasNoErrors();
    $this->assertDatabaseHas('fitness_phases', ['id' => $phase->id, 'start_date' => '2026-05-29', 'end_date' => '2026-05-31']);
    expect($phase->refresh()->toArray()['ended_at'])->toBe('2026-05-31T17:30:00.000000Z');

    $preferences->update(['timezone' => 'Asia/Tokyo']);
    $user->unsetRelation('preferences');
    Livewire::test('pages::fitness.phases')->assertSet('startDate', '2026-06-01')
        ->call('selectView', 'history')->assertSeeText(['Local phase', '29/05/2026', '31/05/2026']);
    expect($phase->refresh()->calendarDays('2026-06-01'))->toBe(2);
});

test('a backdated active phase cannot intersect a historical phase and may begin on its exclusive end date', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
    $user = User::factory()->onboarded()->create();
    FitnessPhase::factory()->for($user)->ended('2026-05-15')->create(['start_date' => '2026-05-10']);
    FitnessPhase::factory()->for($user)->ended('2026-05-19')->create(['start_date' => '2026-05-19']);
    $page = Livewire::actingAs($user)->test('pages::fitness.phases')->set('title', 'New block');

    $page->set('startDate', '2026-05-09')->call('savePhase')->assertHasErrors(['startDate']);
    $page->set('startDate', '2026-05-14')->call('savePhase')->assertHasErrors(['startDate'])
        ->assertSeeText('The start date overlaps a previous fitness phase.');
    $page->set('startDate', '2026-05-15')->call('savePhase')->assertHasNoErrors();
    expect($user->fitnessPhases()->active()->sole()->start_date->toDateString())->toBe('2026-05-15');
});

test('two open start forms cannot create multiple active phases for an account', function () {
    $user = User::factory()->onboarded()->create();
    $first = Livewire::actingAs($user)->test('pages::fitness.phases')->call('newPhase')->set('title', 'First phase');
    $second = Livewire::test('pages::fitness.phases')->call('newPhase')->set('title', 'Second phase');

    $first->call('savePhase')->assertHasNoErrors();
    $second->call('savePhase')->assertHasErrors(['phase'])->assertSeeText('End your current phase before starting another.');
    expect($user->fitnessPhases()->sole()->title)->toBe('First phase')
        ->and($user->fitnessPhases()->sole()->isActive())->toBeTrue();
});

test('same-day ending leaves zero calendar days and repeated requests preserve the original ending', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($user)->create(['title' => 'Short phase', 'start_date' => '2026-06-01']);
    $page = Livewire::actingAs($user)->test('pages::fitness.phases');
    $page->call('confirmEnd', $phase->id)->assertSet('endDate', '2026-06-01')
        ->set('endDate', 'tomorrow')->call('endPhase')->assertHasErrors(['endDate' => 'date_format'])
        ->set('endDate', '2026-06-01')->call('endPhase')->assertHasNoErrors();
    expect($phase->refresh()->calendarDays('2026-06-01'))->toBe(0);
    $this->assertDatabaseHas('fitness_phases', ['id' => $phase->id, 'end_date' => '2026-06-01', 'ended_at' => '2026-06-01 12:00:00']);

    $page->call('newPhase')->set('title', 'Next phase')->call('savePhase')->assertHasNoErrors();
    expect($user->fitnessPhases()->active()->sole()->start_date->toDateString())->toBe('2026-06-01');
    $this->travel(1)->day();
    $page->set('endDate', '2026-06-02')->call('endPhase')->assertHasNoErrors();
    $this->assertDatabaseHas('fitness_phases', ['id' => $phase->id, 'end_date' => '2026-06-01', 'ended_at' => '2026-06-01 12:00:00']);
    expect($user->fitnessPhases()->active()->sole()->title)->toBe('Next phase');
});

test('start and end operations roll back if persistence fails after the phase write', function () {
    $user = User::factory()->onboarded()->create();
    $other = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($user)->create();
    $action = app(ManageFitnessPhase::class);
    $today = $user->preferences->localDate()->toDateString();

    FitnessPhase::created(function (): never {
        throw new RuntimeException('Start failed after write.');
    });
    expect(fn () => $action->start($other, $today, ['type' => 'custom', 'title' => 'Failed phase', 'notes' => null]))
        ->toThrow(RuntimeException::class, 'Start failed after write.');
    $this->assertDatabaseMissing('fitness_phases', ['user_id' => $other->id]);

    FitnessPhase::updated(function (): never {
        throw new RuntimeException('End failed after write.');
    });
    expect(fn () => $action->end($user, $phase->id, $today))->toThrow(RuntimeException::class, 'End failed after write.');
    expect($phase->refresh()->end_date)->toBeNull()->and($phase->ended_at)->toBeNull();
});

test('ended phases reject edits and stale association requests and retain read-only details', function () {
    $user = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($user)->create(['title' => 'Preserved details', 'notes' => 'Private notes']);
    $goal = Goal::factory()->for($user)->create();
    $edit = Livewire::actingAs($user)->test('pages::fitness.phases')->call('editPhase', $phase->id)->set('title', 'Late edit');
    $manager = Livewire::test('pages::fitness.phases')->call('manageGoals', $phase->id);
    $current = Livewire::test('pages::fitness.phases')->call('confirmEnd', $phase->id)->call('endPhase')->assertHasNoErrors();

    $edit->call('savePhase')->assertForbidden();
    $manager->call('linkGoal', $goal->id)->assertForbidden();
    Livewire::test('pages::fitness.phases')->call('editPhase', $phase->id)->assertForbidden();
    Livewire::test('pages::fitness.phases')->call('manageGoals', $phase->id)->assertForbidden();
    $current->call('selectView', 'history')->call('showPhase', $phase->id)
        ->assertSeeText(['Preserved details', 'Private notes', 'Goal statuses reflect their current state.'])
        ->assertDontSeeHtml('wire:click="editPhase('.$phase->id.')"');
    $this->assertDatabaseEmpty('fitness_phase_goal');
    expect($phase->refresh()->title)->toBe('Preserved details');
});

test('phase history is paginated and keeps consecutive periods in date order', function () {
    $user = User::factory()->onboarded()->create();
    $first = FitnessPhase::factory()->for($user)->ended('2026-05-02')->create(['title' => 'First historical phase', 'start_date' => '2026-05-01']);
    foreach (range(2, 9) as $day) {
        FitnessPhase::factory()->for($user)->ended(sprintf('2026-05-%02d', $day + 1))
            ->create(['start_date' => sprintf('2026-05-%02d', $day)]);
    }

    Livewire::actingAs($user)->test('pages::fitness.phases')->call('selectView', 'history')
        ->assertSeeHtml('data-pagination="phaseHistoryPage"')->assertSeeText('Showing 1–8')
        ->assertDontSeeText($first->title)->call('nextPage', 'phaseHistoryPage')
        ->assertSet('paginators.phaseHistoryPage', 2)->assertSeeText('Showing 9–9')
        ->assertSeeText(['First historical phase', '01/05/2026', '02/05/2026']);
});

test('the current phase allows linking multiple eligible goals and removing a link without changing either record', function () {
    $user = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($user)->create();
    $active = Goal::factory()->for($user)->create(['title' => 'Active goal']);
    $paused = Goal::factory()->for($user)->create(['title' => 'Paused goal', 'status' => 'paused']);
    $independent = Goal::factory()->for($user)->create(['title' => 'Independent goal']);
    $page = Livewire::actingAs($user)->test('pages::fitness.phases')->call('manageGoals', $phase->id)
        ->assertSeeText(['Available goals', 'Active goal', 'Paused goal']);

    $page->call('linkGoal', $active->id)->assertHasNoErrors()
        ->call('linkGoal', $active->id)->assertHasNoErrors()
        ->call('linkGoal', $paused->id)->assertHasNoErrors();
    $this->assertDatabaseCount('fitness_phase_goal', 2);
    expect($phase->goals()->pluck('goals.id')->all())->toEqualCanonicalizing([$active->id, $paused->id]);
    expect($paused->refresh()->status)->toBe('paused');
    expect($independent->fitnessPhases()->exists())->toBeFalse();
    expect(fn () => $phase->goals()->attach($active->id))->toThrow(UniqueConstraintViolationException::class);

    app(SaveFitnessGoal::class)->transition($user, $paused->id, 'archived');
    $this->assertDatabaseHas('fitness_phase_goal', ['fitness_phase_id' => $phase->id, 'goal_id' => $paused->id]);
    $page->call('unlinkGoal', $paused->id)->assertHasNoErrors();
    $this->assertDatabaseMissing('fitness_phase_goal', ['fitness_phase_id' => $phase->id, 'goal_id' => $paused->id]);
    $this->assertModelExists($paused);
    expect($paused->refresh()->status)->toBe('archived')->and($phase->refresh()->isActive())->toBeTrue();
});

test('a goal can stay linked to multiple ended phases without changing its lifecycle or target history', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00'));
    $user = User::factory()->onboarded()->create();
    $phase = FitnessPhase::factory()->for($user)->create(['title' => 'First block', 'start_date' => '2026-05-20']);
    $goal = Goal::factory()->for($user)->create(['title' => 'Weight goal', 'kind' => 'body_weight', 'start_date' => '2026-05-20']);
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-05-20']);
    FitnessGoalTarget::factory()->for($goal)->create(['effective_from' => '2026-05-25', 'target_value' => '70.00']);
    $targets = $goal->targets()->oldest('id')->get()->toArray();
    $page = Livewire::actingAs($user)->test('pages::fitness.phases')
        ->call('manageGoals', $phase->id)->call('linkGoal', $goal->id)->assertHasNoErrors()
        ->call('confirmEnd', $phase->id)->call('endPhase')->assertHasNoErrors();
    expect($goal->refresh()->status)->toBe('active')
        ->and($goal->completed_at)->toBeNull()->and($goal->archived_at)->toBeNull();

    $page->call('newPhase')->set('title', 'Second block')->call('savePhase')->assertHasNoErrors();
    $second = $user->fitnessPhases()->active()->sole();
    $page->call('manageGoals', $second->id)->call('linkGoal', $goal->id)->assertHasNoErrors();
    app(SaveFitnessGoal::class)->transition($user, $goal->id, 'completed');
    $completed = $goal->refresh()->completed_at;
    $this->travel(1)->day();
    app(SaveFitnessGoal::class)->transition($user, $goal->id, 'archived');
    $archived = $goal->refresh()->archived_at;
    $page->call('confirmEnd', $second->id)->call('endPhase')->assertHasNoErrors()
        ->call('selectView', 'history')->call('showPhase', $phase->id)
        ->assertSeeText(['Weight goal', 'Archived', 'Goal statuses reflect their current state.']);

    expect($goal->fitnessPhases()->count())->toBe(2)
        ->and($goal->refresh()->status)->toBe('archived')
        ->and($goal->completed_at->equalTo($completed))->toBeTrue()
        ->and($goal->archived_at->equalTo($archived))->toBeTrue()
        ->and($goal->targets()->oldest('id')->get()->toArray())->toBe($targets);
});

test('phase associations reject foreign goals, other domains, and non-eligible statuses', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $phase = FitnessPhase::factory()->for($owner)->create();
    $foreign = Goal::factory()->for($other)->create(['title' => 'Foreign goal']);
    $outOfDomain = Goal::factory()->for($owner)->create(['title' => 'Out of domain', 'domain_key' => 'personal_life']);
    $completed = Goal::factory()->for($owner)->create(['title' => 'Completed earlier', 'status' => 'completed']);
    $archived = Goal::factory()->for($owner)->create(['title' => 'Archived earlier', 'status' => 'archived']);
    Livewire::actingAs($owner)->test('pages::fitness.phases')->call('manageGoals', $phase->id)
        ->assertDontSeeText([$foreign->title, $outOfDomain->title, $completed->title, $archived->title])
        ->call('linkGoal', $completed->id)->assertHasErrors(['goalAssociation'])
        ->call('linkGoal', $archived->id)->assertHasErrors(['goalAssociation']);
    foreach ([$foreign, $outOfDomain] as $rejected) {
        Livewire::test('pages::fitness.phases')->call('manageGoals', $phase->id)->call('linkGoal', $rejected->id)->assertNotFound();
        Livewire::test('pages::fitness.phases')->call('manageGoals', $phase->id)->call('unlinkGoal', $rejected->id)->assertNotFound();
    }
    $this->assertDatabaseEmpty('fitness_phase_goal');
});

test('phase reads scope linked goals to the signed-in account and fitness domain', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $phase = FitnessPhase::factory()->for($owner)->create();
    $outside = Goal::factory()->for($other)->create(['title' => 'Foreign details']);
    $otherDomain = Goal::factory()->for($owner)->create(['title' => 'Wrong-domain details', 'domain_key' => 'personal_life']);
    $phase->goals()->attach([$outside->id, $otherDomain->id]);

    $this->actingAs($owner)->get(route('fitness.phases'))->assertOk()
        ->assertDontSeeText([$outside->title, $otherDomain->title]);
    Livewire::test('pages::fitness.phases')->call('manageGoals', $phase->id)
        ->assertDontSeeText([$outside->title, $otherDomain->title]);
});

test('guests and accounts with incomplete onboarding cannot access the phase page', function () {
    $this->get(route('fitness.phases'))->assertRedirect(route('login'));
    Livewire::test('pages::fitness.phases')->assertForbidden();

    $this->actingAs(User::factory()->create())->get(route('fitness.phases'))->assertRedirect(route('onboarding.index'));
    Livewire::test('pages::fitness.phases')->assertForbidden();
});

test('phase writes use the local verification bypass only', function (string $environment) {
    $user = User::factory()->onboarded()->unverified()->create();
    $this->actingAs($user);
    app()->detectEnvironment(fn (): string => $environment);

    if ($environment === 'local') {
        $this->get(route('fitness.phases'))->assertOk();
        Livewire::test('pages::fitness.phases')->set('title', 'Local block')->call('savePhase')->assertHasNoErrors();
        expect($user->refresh()->email_verified_at)->toBeNull();
        $this->assertDatabaseHas('fitness_phases', ['user_id' => $user->id, 'title' => 'Local block']);
    } else {
        $this->get(route('fitness.phases'))->assertRedirect(route('verification.notice'));
        Livewire::test('pages::fitness.phases')->assertForbidden();
        $this->assertDatabaseEmpty('fitness_phases');
    }
})->with(['local', 'production', 'staging']);

test('accounts cannot read or manage another accounts phases', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $foreignActive = FitnessPhase::factory()->for($other)->create(['title' => 'Foreign current phase']);
    $foreignEnded = FitnessPhase::factory()->for($other)->ended('2026-05-30')
        ->create(['title' => 'Foreign historical phase', 'start_date' => '2026-05-20']);
    $this->actingAs($owner)->get(route('fitness.phases'))->assertOk()
        ->assertSeeText('No active phase')->assertDontSeeText($foreignActive->title);
    Livewire::test('pages::fitness.phases')->call('selectView', 'history')->assertDontSeeText($foreignEnded->title);

    foreach (['editPhase', 'confirmEnd', 'manageGoals'] as $action) {
        Livewire::test('pages::fitness.phases')->call($action, $foreignActive->id)->assertNotFound();
    }
    Livewire::test('pages::fitness.phases')->call('showPhase', $foreignEnded->id)->assertNotFound();
    expect($foreignActive->refresh()->isActive())->toBeTrue();
});

test('stale open phase modals cannot write after an account switch', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $phase = FitnessPhase::factory()->for($owner)->create();
    $goal = Goal::factory()->for($owner)->create();
    $end = Livewire::actingAs($owner)->test('pages::fitness.phases')->call('confirmEnd', $phase->id);
    $links = Livewire::test('pages::fitness.phases')->call('manageGoals', $phase->id);
    Livewire::actingAs($other);

    $end->call('endPhase')->assertForbidden();
    $links->call('linkGoal', $goal->id)->assertForbidden();
    expect($phase->refresh()->isActive())->toBeTrue();
    $this->assertDatabaseEmpty('fitness_phase_goal');
});

test('account deletion cascades to phases and their links while preserving other accounts', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $phase = FitnessPhase::factory()->for($owner)->create();
    $goal = Goal::factory()->for($owner)->create();
    $phase->goals()->attach($goal);
    $otherPhase = FitnessPhase::factory()->for($other)->create();
    $otherGoal = Goal::factory()->for($other)->create();
    $otherPhase->goals()->attach($otherGoal);

    $owner->delete();
    $this->assertModelMissing($phase);
    $this->assertModelMissing($goal);
    $this->assertModelExists($otherPhase);
    $this->assertDatabaseCount('fitness_phase_goal', 1);
    $otherGoal->delete();
    $this->assertDatabaseEmpty('fitness_phase_goal');
    $this->assertModelExists($otherPhase);
});

test('workspace shows only the current phase and visibility settings preserve direct access and links', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    FitnessPhase::factory()->for($other)->create(['title' => 'Other phase']);
    $link = 'href="'.route('fitness.phases').'"';
    $this->actingAs($owner)->get(route('fitness.index'))->assertOk()->assertSeeHtml($link)
        ->assertSeeText('No active phase')->assertDontSeeText('Other phase');
    $phase = FitnessPhase::factory()->for($owner)->create(['title' => 'Visible phase']);
    $goal = Goal::factory()->for($owner)->create();
    $phase->goals()->attach($goal);
    $this->get(route('fitness.index'))->assertSeeText('Visible phase');

    $settings = Livewire::test('pages::settings.modules')->assertSet('visibility.fitness_phases', true)
        ->call('saveVisibility', 'fitness_phases', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertDontSeeHtml($link)->assertDontSeeText('Visible phase');
    $this->get(route('fitness.phases'))->assertOk()->assertSeeText('Visible phase');

    $settings->call('saveVisibility', 'fitness_phases', true)->assertReturned(true)
        ->call('saveVisibility', 'health_fitness', false)->assertReturned(true);
    $this->get(route('fitness.index'))->assertDontSeeHtml($link);
    $this->get(route('dashboard'))->assertDontSeeHtml($link);
    Livewire::test('pages::settings.modules')->assertSet('visibility.fitness_phases', true)
        ->call('saveVisibility', 'health_fitness', true)->assertReturned(true);
    $this->get(route('fitness.index'))->assertSeeHtml($link)->assertSeeText('Visible phase');
    $this->get(route('dashboard'))->assertSeeHtml($link);
    $this->assertDatabaseHas('fitness_phase_goal', ['fitness_phase_id' => $phase->id, 'goal_id' => $goal->id]);
});

test('Khmer phase screens translate form labels and dates without translating personal text', function () {
    $user = User::factory()->onboarded()->create(['locale' => 'km']);
    FitnessPhase::factory()->for($user)->create(['title' => 'Personal block', 'start_date' => '2026-05-20']);
    $this->actingAs($user)->get(route('fitness.phases'))->assertOk()
        ->assertSeeHtml('<html lang="km"')
        ->assertSeeText(['ដំណាក់កាលកាយសម្បទា', 'ដំណាក់កាលបច្ចុប្បន្ន', 'ចំណងជើងដំណាក់កាល', 'Personal block', '20/05/2026']);
});
