<?php

use App\Models\Supplement;
use App\Models\SupplementIntake;
use App\Models\SupplementScheduleWindow;
use App\Models\User;
use App\Support\FeatureRegistry;
use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

test('overview shows compact read-only progress for each supplement’s local today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::SUPPLEMENTS, true);
    $west = Supplement::factory()->for($owner)->create(['name' => 'West supplement', 'unit' => 'g', 'timezone' => 'America/Los_Angeles']);
    $morning = SupplementScheduleWindow::factory()->for($west)->create([
        'label' => 'West morning', 'amount' => '0.500', 'starts_on' => '2026-12-10', 'ends_on' => '2026-12-16',
    ]);
    SupplementScheduleWindow::factory()->for($west)->create([
        'slot_key' => $morning->slot_key, 'starts_on' => '2026-12-16', 'label' => 'West tomorrow',
    ]);
    SupplementIntake::factory()->planned($morning)->create(['local_date' => '2026-12-15', 'amount' => '0.750']);
    SupplementIntake::factory()->planned($morning)->create(['local_date' => '2026-12-14', 'amount' => '100.125']);

    $local = Supplement::factory()->for($owner)->create(['name' => 'Z Local supplement', 'unit' => 'scoop']);
    SupplementScheduleWindow::factory()->for($local)->create(['label' => 'Lunch', 'amount' => '0.250', 'starts_on' => '2026-12-16']);
    SupplementScheduleWindow::factory()->for($local)->create(['label' => 'After lunch', 'amount' => '0.500', 'starts_on' => '2026-12-16']);
    SupplementIntake::factory()->for($local)->create(['local_date' => '2026-12-16', 'amount' => '0.125']);

    $archived = Supplement::factory()->for($owner)->create(['name' => 'Archived supplement', 'archived_at' => '2026-12-16 07:30:00']);
    $saved = SupplementScheduleWindow::factory()->for($archived)->create([
        'starts_on' => '2026-12-10', 'ends_on' => '2026-12-16', 'label' => 'Archive-day saved',
    ]);
    SupplementScheduleWindow::factory()->for($archived)->create([
        'starts_on' => '2026-12-10', 'ends_on' => '2026-12-16', 'label' => 'Archive-day unchecked',
    ]);
    SupplementIntake::factory()->planned($saved)->create(['local_date' => '2026-12-16', 'amount' => '1.500']);
    $foreign = Supplement::factory()->for($other)->create(['name' => 'Foreign supplement']);
    SupplementScheduleWindow::factory()->for($foreign)->create(['starts_on' => '2026-12-16']);

    $response = $this->actingAs($owner)->get(route('dashboard'))->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $card = $document->querySelector('[data-fitness-module="supplements"]');
    expect($card->textContent)->toContain("Today's supplements", '2 of 4 recorded', 'Showing 1–3 of 4', 'Archive-day saved', 'Planned 0.25 scoop', 'Recorded 0.75 g', '1 unplanned intake')
        ->not->toContain('West tomorrow', 'Archive-day unchecked', '100.125', 'Foreign supplement', 'Asia/Phnom_Penh', 'America/Los_Angeles');
    expect($card->querySelector('a')->getAttribute('href'))->toBe(route('fitness.supplements'))
        ->and($card->querySelector('ui-progress')->getAttribute('aria-valuetext'))->toBe('2 of 4 recorded')
        ->and($card->querySelector('time')->getAttribute('datetime'))->toBe('2026-12-15')
        ->and($card->querySelector('form, input, button'))->toBeNull();
});

test('fitness plots pooled closed-date consistency with a gap and a true zero', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::SUPPLEMENTS, true);
    $local = Supplement::factory()->for($owner)->create();
    $old = SupplementScheduleWindow::factory()->for($local)->create(['starts_on' => '2026-12-09', 'ends_on' => '2026-12-12']);
    $new = SupplementScheduleWindow::factory()->for($local)->create(['starts_on' => '2026-12-13', 'slot_key' => $old->slot_key]);
    foreach (['2026-12-09', '2026-12-10'] as $date) {
        SupplementIntake::factory()->planned($old)->create(['local_date' => $date]);
    }
    foreach (['2026-12-14', '2026-12-16'] as $date) {
        SupplementIntake::factory()->planned($new)->create(['local_date' => $date]);
    }
    $west = Supplement::factory()->for($owner)->create(['timezone' => 'America/Los_Angeles']);
    SupplementScheduleWindow::factory()->for($west)->count(2)->create(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-11']);
    $open = SupplementScheduleWindow::factory()->for($west)->create(['starts_on' => '2026-12-15']);
    SupplementIntake::factory()->planned($open)->create(['local_date' => '2026-12-15']);
    $foreign = Supplement::factory()->for($other)->create();
    $foreignSlot = SupplementScheduleWindow::factory()->for($foreign)->create(['starts_on' => '2026-12-10']);
    SupplementIntake::factory()->planned($foreignSlot)->create(['local_date' => '2026-12-11']);

    $response = $this->actingAs($owner)->get(route('fitness.index'))->assertOk();

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $card = $document->querySelector('[data-fitness-module="supplements"]');
    expect($card->textContent)->toContain('Last 7 days', '29%', '2 of 7 eligible slots recorded', 'View daily values', '33%', '1 of 3 eligible slots recorded', '0 of 1 eligible slots recorded')
        ->not->toContain('America/Los_Angeles', 'Asia/Phnom_Penh');
    $chart = $card->querySelector('svg[role="img"]');
    $points = [];
    foreach ($chart->querySelectorAll('circle') as $point) {
        $points[$point->getAttribute('wire:key')] = $point->getAttribute('cy');
    }
    expect($points)->toBe([
        'fitness-supplement-consistency-reading-2026-12-10' => '159.3',
        'fitness-supplement-consistency-reading-2026-12-11' => '222',
        'fitness-supplement-consistency-reading-2026-12-13' => '222',
        'fitness-supplement-consistency-reading-2026-12-14' => '32',
        'fitness-supplement-consistency-reading-2026-12-15' => '222',
    ]);
    expect($chart->querySelectorAll('polyline')->length)->toBe(2)
        ->and($card->querySelector('a')->getAttribute('href'))->toBe(route('fitness.supplements.analytics'));
    expect($response['fitness']['supplements']['days'])->toHaveCount(7);
});

test('journal shows snapshots and both intake types on the selected date without a journal entry', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16T01:00:00Z'));
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::SUPPLEMENTS, true);
    $product = Supplement::factory()->for($owner)->create(['name' => 'Current product', 'timezone' => 'America/Los_Angeles', 'unit' => 'scoop']);
    $old = SupplementScheduleWindow::factory()->for($product)->create([
        'starts_on' => '2026-12-14', 'ends_on' => '2026-12-15', 'label' => 'Saved morning', 'supplement_name' => 'Original product', 'amount' => '0.500',
    ]);
    SupplementScheduleWindow::factory()->for($product)->create(['starts_on' => '2026-12-14', 'ends_on' => '2026-12-15', 'label' => 'Unchecked evening']);
    SupplementScheduleWindow::factory()->for($product)->create(['starts_on' => '2026-12-15', 'slot_key' => $old->slot_key, 'label' => 'New morning']);
    SupplementIntake::factory()->planned($old)->create(['local_date' => '2026-12-14', 'amount' => '0.750']);
    SupplementIntake::factory()->for($product)->create([
        'local_date' => '2026-12-14', 'supplement_name' => 'Unplanned snapshot', 'amount' => '0.125',
    ]);
    $archived = Supplement::factory()->for($owner)->create(['archived_at' => '2026-12-14 11:00:00']);
    $last = SupplementScheduleWindow::factory()->for($archived)->create([
        'starts_on' => '2026-12-08', 'ends_on' => '2026-12-14', 'label' => 'Archived recorded',
    ]);
    SupplementScheduleWindow::factory()->for($archived)->create([
        'starts_on' => '2026-12-08', 'ends_on' => '2026-12-14', 'label' => 'Archived unchecked',
    ]);
    SupplementIntake::factory()->planned($last)->create(['local_date' => '2026-12-14']);
    $foreign = Supplement::factory()->for($other)->create();
    SupplementIntake::factory()->for($foreign)->create(['local_date' => '2026-12-14', 'supplement_name' => 'Private snapshot']);

    $response = $this->actingAs($owner)->get(route('journal.index', ['date' => '2026-12-14']))->assertOk()
        ->assertSeeText('No journal entry for this date.');

    $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
    $card = $document->querySelector('[data-daily-activity="supplements"]');
    expect($card->textContent)->toContain('Planned intakes', 'Unplanned intakes', '2 of 3 recorded', 'Original product', 'Saved morning',
        'Planned 0.5 scoop', 'Recorded 0.75 scoop', 'Unplanned snapshot', 'Recorded 0.125 scoop', 'Unchecked evening', 'Not recorded', 'Archived recorded')
        ->not->toContain('New morning', 'Private snapshot', 'Archived unchecked', 'America/Los_Angeles');
    expect($card->querySelector('form, input, button'))->toBeNull()
        ->and($card->querySelector('a')->getAttribute('href'))->toBe(route('fitness.supplements.history'));
    $this->get(route('journal.index', ['date' => '2026-12-15']))->assertOk()->assertSeeText('New morning')
        ->assertDontSeeText(['Saved morning', 'Unplanned snapshot', 'Archived recorded']);
    $this->get(route('journal.index', ['date' => '2026-12-16']))->assertOk()->assertSeeText('No supplement activity on this date.')
        ->assertDontSeeText('New morning');
    $this->assertDatabaseEmpty('journal_entries');
});

test('supplements alone render useful Khmer empty states without an empty fitness overview', function () {
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);
    $registry = app(FeatureRegistry::class);
    foreach (array_keys(config('workspace.features')) as $module) {
        if (config('workspace.features.'.$module.'.parent') === FeatureRegistry::HEALTH_FITNESS) {
            $registry->setVisibility($owner, $module, $module === FeatureRegistry::SUPPLEMENTS);
        }
    }

    foreach (['dashboard' => 'អាហារបំប៉នថ្ងៃនេះ', 'fitness.index' => 'មិនមានវគ្គដែលអាចកត់ត្រានៅថ្ងៃដែលបានកន្លងផុតទេ។'] as $route => $message) {
        $response = $this->actingAs($owner)->get(route($route))->assertOk()->assertSeeText($message)
            ->assertDontSeeHtml('id="fitness-supplement-consistency-title"');
        $document = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR, 'UTF-8');
        $cards = $document->querySelectorAll('[data-fitness-module]');
        expect($cards->length)->toBe(1)
            ->and($cards->item(0)->getAttribute('data-fitness-module'))->toBe('supplements');
    }
    $this->get(route('journal.index'))->assertOk()->assertSeeText('មិនមានសកម្មភាពអាហារបំប៉ននៅថ្ងៃនេះទេ។');
});

test('all three summaries skip supplement queries when the module is hidden or read access is denied', function (string $restriction) {
    $owner = User::factory()->onboarded()->create();
    $product = Supplement::factory()->for($owner)->create();
    SupplementScheduleWindow::factory()->for($product)->create();
    SupplementIntake::factory()->for($product)->create();
    $registry = app(FeatureRegistry::class);
    if ($restriction !== 'default hidden') {
        $registry->setVisibility($owner, FeatureRegistry::SUPPLEMENTS, true);
    }
    if ($restriction === 'parent hidden') {
        $registry->setVisibility($owner, FeatureRegistry::HEALTH_FITNESS, false);
    }
    if ($restriction === 'read denied') {
        Gate::before(fn (User $user, string $ability, array $arguments): ?bool => $ability === 'viewAny' && $arguments === [Supplement::class] ? false : null);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        foreach (['dashboard', 'fitness.index', 'journal.index'] as $route) {
            $this->actingAs($owner)->get(route($route))->assertOk()
                ->assertDontSeeHtml(['data-fitness-module="supplements"', 'data-daily-activity="supplements"']);
        }
        $queries = collect(DB::getQueryLog())->pluck('query')->implode(' ');
    } finally {
        DB::disableQueryLog();
    }

    expect($queries)->not->toContain('"supplements"', 'supplement_schedule_windows', 'supplement_intakes');
})->with(['default hidden', 'parent hidden', 'read denied']);
