<?php

use App\Actions\DeleteProgressPhoto;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\ProgressPhotoFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('Body Progress links to the gallery and comparison with the existing fitness gates', function () {
    $comparison = route('fitness.body-progress.photos.compare');
    $gallery = route('fitness.body-progress.photos.index');
    $this->get($comparison)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get($comparison)->assertRedirect(route('onboarding.index'));
    $this->actingAs(User::factory()->onboarded()->unverified()->create())->get($comparison)->assertRedirect(route('verification.notice'));

    $this->actingAs(User::factory()->onboarded()->create())->get(route('fitness.body-progress'))->assertOk()
        ->assertSee($gallery)->assertSeeText('Progress Photos')
        ->assertSee(route('fitness.body-progress.history'))->assertSee(route('fitness.body-progress.analytics'));
    $this->get($gallery)->assertOk()->assertSee($comparison)->assertSeeText('Compare photos')->assertDontSee('progressPhotoUpload');

    $response = $this->get($comparison)->assertOk()
        ->assertSee($gallery)->assertSeeText(['Compare photos', 'Choose two photos to compare.', 'First photo', 'Second photo']);
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');

    $this->actingAs(User::factory()->onboarded()->create(['locale' => 'km']))->get($comparison)->assertOk()
        ->assertSeeText(['ប្រៀបធៀបរូបថត', 'ជ្រើសរើសរូបថតពីរសន្លឹកដើម្បីប្រៀបធៀប។']);
});

test('owners can select distinct photos on the same date, swap them and change either selection', function () {
    $owner = User::factory()->onboarded()->create();
    $owner->preferences()->create(['timezone' => 'America/New_York']);
    $photos = ProgressPhoto::factory()->for($owner);
    $front = $photos->create(['photo_date' => '2024-02-29', 'angle' => 'front']);
    $side = $photos->create(['photo_date' => '2024-02-29', 'angle' => 'side']);
    $back = $photos->create(['photo_date' => '2024-03-11', 'angle' => 'back']);
    $other = $photos->create(['photo_date' => '2024-03-10', 'angle' => 'other']);
    $image = fn (ProgressPhoto $photo): string => route('fitness.body-progress.photos.show', [$photo->id, 'image'], false);
    $thumbnail = fn (ProgressPhoto $photo): string => route('fitness.body-progress.photos.show', [$photo->id, 'thumbnail'], false);

    Livewire::actingAs($owner)->test('pages::fitness.progress-photo-comparison')
        ->call('openPicker', 'first')->assertSee($thumbnail($front))->assertDontSee($image($front))
        ->call('selectPhoto', $front->id)->assertSee($image($front))->assertSeeText('Choose two photos to compare.')
        ->call('openPicker', 'second')->assertDontSee($thumbnail($front))
        ->call('selectPhoto', $front->id)->assertHasErrors('selection')->assertSeeText('Choose a different photo for each side.')
        ->call('selectPhoto', $side->id)->assertHasNoErrors()->assertDontSeeText('Choose a different photo for each side.')
        ->assertSeeText(['29/02/2024', 'Front view', 'Side view', '0 calendar days apart'])
        ->assertSeeHtmlInOrder([$image($front), $image($side)])
        ->call('swapPhotos')->assertSeeHtmlInOrder([$image($side), $image($front)])->assertSeeText('0 calendar days apart')
        ->call('openPicker', 'first')->call('selectPhoto', $back->id)
        ->assertSeeHtmlInOrder([$image($back), $image($front)])->assertDontSee($image($side))
        ->assertSeeText(['11/03/2024', 'Back view', '11 calendar days apart'])
        ->call('openPicker', 'second')->call('selectPhoto', $other->id)
        ->assertSeeHtmlInOrder([$image($back), $image($other)])->assertDontSee($image($front))
        ->assertSeeText(['10/03/2024', 'Other angle', '1 calendar day apart']);
});

test('the owner can select older thumbnails from a later picker page and start a fresh picker for the other side', function () {
    $owner = User::factory()->onboarded()->create();
    $older = ProgressPhoto::factory()->for($owner)->create(['photo_date' => '2026-12-01']);
    $newer = ProgressPhoto::factory()->for($owner)->count(12)->create(['photo_date' => '2026-12-02']);
    $thumbnail = fn (ProgressPhoto $photo): string => route('fitness.body-progress.photos.show', [$photo->id, 'thumbnail'], false);

    Livewire::actingAs($owner)->test('pages::fitness.progress-photo-comparison')
        ->call('openPicker', 'first')->assertDontSee($thumbnail($older))
        ->assertSeeHtmlInOrder([$thumbnail($newer->last()), $thumbnail($newer->first())])
        ->call('setPage', 2, 'comparisonPhotoPage')->assertSee($thumbnail($older))->assertDontSee($thumbnail($newer->last()))
        ->call('selectPhoto', $older->id)->assertSeeText('01/12/2026')
        ->call('openPicker', 'second')->assertSee($thumbnail($newer->last()))->assertDontSee($thumbnail($older));
});

test('missing files fall back independently and deleted selections can be replaced safely', function () {
    Storage::fake(ProgressPhotoFiles::DISK);
    $owner = User::factory()->onboarded()->create();
    [$available, $missing, $replacement] = ProgressPhoto::factory()->for($owner)->count(3)->create();
    $files = app(ProgressPhotoFiles::class);
    $syntheticImage = UploadedFile::fake()->image('available.jpg')->get();
    $files->disk()->put($files->path($available->storage_key, 'image'), $syntheticImage);
    $image = fn (ProgressPhoto $photo): string => route('fitness.body-progress.photos.show', [$photo->id, 'image'], false);

    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-photo-comparison')
        ->call('openPicker', 'first')->call('selectPhoto', $available->id)
        ->call('openPicker', 'second')->call('selectPhoto', $missing->id)
        ->assertSeeHtmlInOrder([$image($available), $image($missing)])->assertSeeText('Photo file unavailable.');

    $this->actingAs($owner)->get($image($available))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get($image($missing))->assertNotFound();
    app(DeleteProgressPhoto::class)->delete($owner, $missing->id, $missing->revision);

    $page->call('$refresh')->assertDontSee($image($missing))->assertSee($image($available))
        ->assertSeeText('This photo is no longer available.')->assertDontSeeText('0 calendar days apart')
        ->call('openPicker', 'second')->call('selectPhoto', $missing->id)->assertHasErrors('selection')
        ->call('selectPhoto', $replacement->id)->assertHasNoErrors()
        ->assertSeeHtmlInOrder([$image($available), $image($replacement)]);
});

test('comparison never exposes other accounts photos and a stale account cannot change selection', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $own = ProgressPhoto::factory()->for($owner)->create();
    $foreign = ProgressPhoto::factory()->for($other)->create(['notes' => 'Private photo note']);
    $variant = fn (string $type): string => route('fitness.body-progress.photos.show', [$foreign->id, $type], false);

    $page = Livewire::actingAs($owner)->test('pages::fitness.progress-photo-comparison')
        ->call('openPicker', 'first')->assertDontSee($variant('thumbnail'))
        ->call('selectPhoto', $foreign->id)->assertHasErrors('selection')->assertSeeText('This photo is no longer available.')
        ->assertDontSee($variant('image'))->assertDontSee($foreign->storage_key)->assertDontSeeText($foreign->notes)
        ->call('selectPhoto', $own->id)->assertHasNoErrors()
        ->call('openPicker', 'second');

    $this->actingAs($owner)->get($variant('thumbnail'))->assertNotFound();
    $this->get($variant('image'))->assertNotFound();
    Livewire::actingAs($other);
    $page->call('selectPhoto', $foreign->id)->assertForbidden();
});

test('hiding Body Progress leaves the comparison accessible by direct route and exposes no photos on dashboards', function () {
    $owner = User::factory()->onboarded()->create();
    $photo = ProgressPhoto::factory()->for($owner)->create();
    $bodyProgress = route('fitness.body-progress');
    $gallery = route('fitness.body-progress.photos.index');
    $comparison = route('fitness.body-progress.photos.compare');
    $thumbnail = route('fitness.body-progress.photos.show', [$photo->id, 'thumbnail'], false);
    $this->actingAs($owner);

    foreach (['dashboard', 'fitness.index'] as $dashboard) {
        $this->get(route($dashboard))->assertOk()->assertDontSee([$gallery, $comparison, $thumbnail]);
    }

    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::BODY_PROGRESS, false);
    foreach (['dashboard', 'fitness.index'] as $dashboard) {
        $this->get(route($dashboard))->assertOk()->assertDontSeeHtml('href="'.$bodyProgress.'"')
            ->assertDontSee([$gallery, $comparison, $thumbnail]);
    }
    $this->get($bodyProgress)->assertOk()->assertSee($gallery);
    $this->get($gallery)->assertOk()->assertSee($comparison)->assertSee($thumbnail);
    $this->get($comparison)->assertOk();
    Livewire::actingAs($owner)->test('pages::fitness.progress-photo-comparison')
        ->call('openPicker', 'first')->assertSee($thumbnail)->call('selectPhoto', $photo->id)->assertHasNoErrors();
});
