<?php

use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\ProgressPhotoFiles;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 16)->startOfDay()->addHours(10));
    Storage::fake(ProgressPhotoFiles::DISK);
    config(['progress-photos.max_photos' => 300]);
});

test('the private gallery follows fitness access, localizes its empty state and keeps uploads gated', function () {
    $url = route('fitness.body-progress.photos.index');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($url)->assertRedirect(route('onboarding.index'));
    $this->actingAs(User::factory()->onboarded()->unverified()->create())->get($url)->assertRedirect(route('verification.notice'));
    $owner = User::factory()->onboarded()->create();
    $response = $this->actingAs($owner)->get($url)->assertOk()
        ->assertSeeText(['Progress Photos', 'You have no progress photos yet.', 'Photo uploads are currently unavailable.'])
        ->assertDontSee('progressPhotoUpload');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');

    $this->actingAs(User::factory()->onboarded()->create(['locale' => 'km']))->get($url)->assertOk()
        ->assertSeeText('រូបថតវឌ្ឍនភាព');
});

test('photos are grouped by date, paginated deterministically and filtered without widening owner scope', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $front = ProgressPhoto::factory()->for($owner)->create(['photo_date' => '2026-12-10', 'angle' => 'front']);
    $side = ProgressPhoto::factory()->for($owner)->create(['photo_date' => '2026-12-10', 'angle' => 'side']);
    $recent = ProgressPhoto::factory()->for($owner)->count(12)->create(['photo_date' => '2026-12-11']);
    $foreign = ProgressPhoto::factory()->for($other)->create(['photo_date' => '2026-12-10', 'angle' => 'side']);
    $thumb = fn (ProgressPhoto $photo) => route('fitness.body-progress.photos.show', [$photo->id, 'thumbnail'], false);

    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')
        ->assertSeeText('14 of 300 photos')->assertSeeText('14 photos')
        ->assertSeeHtmlInOrder([$thumb($recent->last()), $thumb($recent->first())])
        ->assertDontSee($thumb($front))->assertDontSee($thumb($foreign))
        ->call('setPage', 2, 'photoPage')
        ->assertSeeText('10/12/2026')->assertSeeHtmlInOrder([$thumb($side), $thumb($front)])
        ->assertDontSee($thumb($recent->first()))->assertDontSee($front->storage_key)
        ->set('filterStart', '2026-12-10')->assertSet('paginators.photoPage', 1)
        ->set('filterEnd', '2026-12-10')->assertSee($thumb($front))
        ->set('filterAngle', 'side')->assertSee($thumb($side))
        ->assertDontSee($thumb($front))->assertDontSee($thumb($foreign))
        ->set('filterStart', '2026-12-11')->assertHasErrors('filterEnd')
        ->assertSeeText('Showing results for the last valid filters.')->assertSee($thumb($side))
        ->set('filterAngle', 'tampered')->assertHasErrors('filterAngle')
        ->call('resetFilters')->assertHasNoErrors()->assertSeeText('14 photos')
        ->set('filterEnd', '2026-12-09')->assertSeeText('No photos match these filters.');
});

test('the gallery form posts multipart with CSRF and a replay refreshes the gallery once', function () {
    config(['progress-photos.uploads_enabled' => true]);
    $owner = User::factory()->onboarded()->create();
    $this->app->instance(PreventRequestForgery::class, new class($this->app, app('encrypter')) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });
    $url = route('fitness.body-progress.photos.store');
    $this->actingAs($owner)->withSession(['_token' => 'gallery-csrf'])
        ->get(route('fitness.body-progress.photos.index'))->assertOk()
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="_token"', false)->assertSee('gallery-csrf')->assertSee('progressPhotoUpload')
        ->assertSeeText(['Drag and drop a photo', 'Browse files', 'Replace photo', 'Remove photo', 'JPEG, PNG or WebP, up to 10 MiB.'])
        ->assertDontSee('wire:model="photo"', false);

    $payload = [
        'photo' => UploadedFile::fake()->image('disposable.png', 640, 480),
        'photo_date' => '2026-12-16', 'angle' => 'front',
        'submission_token' => (string) Str::uuid(),
    ];
    $accept = ['Accept' => 'application/json'];
    $this->post($url, $payload, $accept)->assertStatus(419);
    $this->post($url, $payload + ['_token' => 'wrong'], $accept)->assertStatus(419);
    $this->post($url, array_replace($payload, ['angle' => 'not-an-angle', '_token' => 'gallery-csrf']), $accept)
        ->assertUnprocessable()->assertJsonValidationErrors('angle');
    $id = $this->post($url, $payload + ['_token' => 'gallery-csrf'], $accept)->assertCreated()->json('id');
    $this->post($url, $payload + ['_token' => 'gallery-csrf'], $accept)->assertOk()->assertExactJson(['id' => $id]);

    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')->call('uploadFinished', $id)
        ->assertSee(route('fitness.body-progress.photos.show', [$id, 'thumbnail'], false))
        ->assertSeeText('1 of 300 photos');
    $this->assertDatabaseCount('progress_photos', 1);
});

test('the upload controls are localized in Khmer', function () {
    config(['progress-photos.uploads_enabled' => true]);
    $owner = User::factory()->onboarded()->create(['locale' => 'km']);

    $this->actingAs($owner)->get(route('fitness.body-progress.photos.index'))->assertOk()
        ->assertSeeText(['អូស និងទម្លាក់រូបថត', 'រកមើលឯកសារ', 'ប្ដូររូបថត', 'ដករូបថតចេញ']);
});

test('details render private variants and escaped notes with a missing-file fallback', function () {
    $owner = User::factory()->onboarded()->create();
    $photo = ProgressPhoto::factory()->for($owner)->create(['notes' => '<script>private note</script>']);
    $image = route('fitness.body-progress.photos.show', [$photo->id, 'image'], false);
    $thumb = route('fitness.body-progress.photos.show', [$photo->id, 'thumbnail'], false);

    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')->assertDontSee($image)
        ->call('showPhoto', $photo->id)->assertSee($image)->assertSee('Photo file unavailable.')
        ->assertSeeHtml('&lt;script&gt;private note&lt;/script&gt;')->assertDontSeeHtml($photo->notes)
        ->assertDontSee($photo->storage_key)->assertDontSee($photo->submission_token);

    $this->actingAs($owner)->get($image)->assertNotFound();
    $this->get($thumb)->assertNotFound();
});

test('metadata editing validates the date and notes, prevents stale updates and preserves file identity', function () {
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/Los_Angeles']);
    $photo = ProgressPhoto::factory()->for($owner)->create(['photo_date' => '2026-12-10']);
    $openEditor = fn () => Livewire::actingAs($owner)->test('pages::fitness.progress-photos')
        ->call('showPhoto', $photo->id)->call('editPhoto');
    $stale = $openEditor();
    $openEditor()->set('photo_date', '2026-12-16')->set('angle', 'invalid')->set('notes', str_repeat('x', 2001))
        ->call('savePhoto')->assertHasErrors(['photo_date', 'angle', 'notes'])->assertSet('dialogMode', 'edit')
        ->set('photo_date', '2026-12-15')->set('angle', 'side')->set('notes', 'After the walk')
        ->call('savePhoto')->assertHasNoErrors()->assertSet('editorBaseline', null)->assertSeeText('After the walk');
    $stale->set('notes', 'Stale')->call('savePhoto')->assertHasErrors('photo');
    $openEditor()->call('savePhoto')->assertHasNoErrors();

    $saved = $photo->fresh();
    expect($saved->revision)->toBe(1)
        ->and($saved->photo_date->toDateString())->toBe('2026-12-15')
        ->and($saved->angle)->toBe('side')->and($saved->notes)->toBe('After the walk')
        ->and($saved->storage_key)->toBe($photo->storage_key)
        ->and($saved->submission_token)->toBe($photo->submission_token);
});

test('deletion requires confirmation, rejects a stale revision and queues durable cleanup', function () {
    $owner = User::factory()->onboarded()->create();
    $photo = ProgressPhoto::factory()->for($owner)->create();
    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')
        ->call('showPhoto', $photo->id)->call('deletePhoto')->assertNotFound();
    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-photos')
        ->call('showPhoto', $photo->id)->call('confirmDeletion')->assertSeeText('Delete this photo?');
    $photo->forceFill(['revision' => 1])->save();
    $page->call('deletePhoto')->assertHasErrors('photo');
    $this->assertModelExists($photo);
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);

    $page->call('returnToDetails')->call('confirmDeletion')->call('deletePhoto')
        ->assertHasNoErrors()->assertSet('photoId', null)->assertSeeText('You have no progress photos yet.');
    $this->assertModelMissing($photo);
    $this->assertDatabaseHas(ProgressPhotoFiles::TASKS, ['storage_key' => $photo->storage_key, 'kind' => 'purge']);
});

test('cross-account lookups and stale account snapshots cannot reveal or mutate photos', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $private = ProgressPhoto::factory()->for($other)->create();
    $owned = ProgressPhoto::factory()->for($owner)->create();

    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')->call('showPhoto', $private->id)->assertNotFound();
    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')->call('uploadFinished', $private->id)->assertNotFound();
    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-photos')
        ->call('showPhoto', $owned->id)->call('editPhoto');
    Livewire::actingAs($other);
    $page->call('savePhoto')->assertForbidden();
    $this->assertModelExists($private);
    expect($owned->fresh()->revision)->toBe(0);
});
