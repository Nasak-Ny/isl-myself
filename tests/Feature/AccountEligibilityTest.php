<?php

use App\Models\JournalEntry;
use App\Models\User;
use App\Support\AccountEligibility;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

function eligibilityConfirmation(array $overrides = []): array
{
    return array_replace(['adult_confirmed' => '1', 'terms_accepted' => '1', 'policy_version' => AccountEligibility::POLICY_VERSION], $overrides);
}

test('the public landing and settings pages link to both policies and the drafts render in both languages', function () {
    $links = [route('policy.privacy'), route('policy.terms')];
    $this->get(route('home'))->assertOk()->assertSee($links);
    $this->get(route('policy.privacy'))->assertOk()->assertSee('Privacy Policy')->assertSee('Draft for local development');
    $this->get(route('policy.terms'))->assertOk()->assertSee('Terms of Use')->assertSee('at least 18 years old');

    $this->withSession(['locale' => 'km']);
    $this->get(route('policy.privacy'))->assertOk()->assertSee('គោលការណ៍ឯកជនភាព')->assertSee('lang="km"', false);
    $this->get(route('policy.terms'))->assertOk()->assertSee('លក្ខខណ្ឌប្រើប្រាស់')->assertSee('lang="km"', false);
    $this->actingAs(User::factory()->withoutEligibilityAcknowledgement()->create())->get(route('profile.edit'))
        ->assertOk()->assertSee($links);
});

test('an existing account must confirm before using the workspace and cannot confirm on behalf of another account', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(9, 24, 10));
    $owner = User::factory()->onboarded()->withoutEligibilityAcknowledgement()->create();
    $other = User::factory()->withoutEligibilityAcknowledgement()->create();

    $this->get(route('eligibility.show'))->assertRedirect(route('login'));
    $this->post(route('eligibility.store'), eligibilityConfirmation())->assertRedirect(route('login'));

    $this->actingAs($owner);
    foreach (['dashboard', 'onboarding.index', 'fitness.goals', 'journal.index', 'personal-profile.edit', 'modules.edit'] as $route) {
        $this->get(route($route))->assertRedirect(route('eligibility.show'));
    }

    $this->get(route('eligibility.show'))->assertOk()->assertSee('Confirm your eligibility')->assertSee(route('account-data.edit'));

    $this->from(route('eligibility.show'))->post(route('eligibility.store'), [
        'adult_confirmed' => '0',
        'policy_version' => 'older',
    ])->assertRedirect(route('eligibility.show'))->assertSessionHasErrors(['adult_confirmed', 'terms_accepted', 'policy_version']);
    expect($owner->fresh()->eligibility_acknowledged_at)->toBeNull();

    $this->post(route('eligibility.store'), [
        ...eligibilityConfirmation(),
        'user_id' => $other->id,
        'eligibility_acknowledged_at' => '1999-01-01 00:00:00',
    ])->assertStatus(303)->assertRedirect(route('dashboard'));

    $owner->refresh();
    expect($owner->eligibility_acknowledged_at->toDateTimeString())->toBe('2026-12-08 09:24:10');
    expect($owner->eligibility_policy_version)->toBe(AccountEligibility::POLICY_VERSION);
    expect($other->fresh()->eligibility_acknowledged_at)->toBeNull();

    Auth::setUser($owner);
    $this->get(route('dashboard'))->assertOk();

    $this->travel(1)->day();
    $this->post(route('eligibility.store'), eligibilityConfirmation())->assertRedirect(route('dashboard'));
    expect($owner->fresh()->eligibility_acknowledged_at->toDateTimeString())->toBe('2026-12-08 09:24:10');

    $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    $response = $this->post(route('account-data.export'))->assertDownload();
    $account = json_decode($response->streamedContent(), true)['sections']['platform']['account'];
    expect($account['eligibility_acknowledged_at'])->toBe('2026-12-08T02:24:10Z');
    expect($account['eligibility_policy_version'])->toBe(AccountEligibility::POLICY_VERSION);
});

test('a stale eligibility version blocks subsequent Livewire requests before the action can run', function () {
    $owner = User::factory()->onboarded()->create();
    $page = $this->actingAs($owner)->get(route('journal.index'))->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
    $snapshot = html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    $owner->forceFill(['eligibility_policy_version' => 'older'])->save();

    $this->postJson(Livewire::getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
    ], ['X-Livewire' => 'true'])->assertForbidden();

    $this->post(route('eligibility.store'), eligibilityConfirmation())->assertRedirect(route('dashboard'));
    expect($owner->fresh()->eligibility_policy_version)->toBe(AccountEligibility::POLICY_VERSION);
});

test('an account that has never accepted the policy can still export and delete its records', function () {
    $owner = User::factory()->onboarded()->withoutEligibilityAcknowledgement()->create();
    $entry = JournalEntry::factory()->for($owner)->create();
    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp]);

    $this->get(route('account-data.edit'))->assertOk();
    $response = $this->post(route('account-data.export'))->assertDownload();
    $sections = json_decode($response->streamedContent(), true)['sections'];
    expect($sections['platform']['account']['eligibility_acknowledged_at'])->toBeNull();
    expect($sections['platform']['account']['eligibility_policy_version'])->toBeNull();
    expect($sections['journal']['entries'][0]['id'])->toBe($entry->id);

    $this->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])
        ->assertRedirect(route('home'));
    $this->assertModelMissing($owner);
    $this->assertModelMissing($entry);
});
