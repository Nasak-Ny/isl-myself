<?php

use App\Actions\DeleteAccount;
use App\Actions\DeleteProgressPhoto;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\AccountDeletionLedger;
use App\Support\ProgressPhotoFiles;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

test('verified local users can add a photo and download its normalized JPEG privately', function () {
    Storage::fake(ProgressPhotoFiles::DISK);
    config(['progress-photos.uploads_enabled' => true]);
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $unverified = User::factory()->onboarded()->unverified()->create();
    $gallery = route('fitness.body-progress.photos.index');
    $submit = route('fitness.body-progress.photos.store');
    $data = [
        '_token' => 'local-upload-csrf', 'photo_date' => '2026-12-01', 'angle' => 'front',
        'photo' => UploadedFile::fake()->image('original.png', 640, 320), 'submission_token' => (string) Str::uuid(),
    ];
    $headers = ['Accept' => 'application/json'];
    $this->travelTo(now()->setDate(2026, 12, 17));
    app()->instance('env', 'local');
    try {
        $this->actingAs($unverified)->withSession(['_token' => 'local-upload-csrf']);
        $this->get($gallery)->assertOk()->assertSeeText('Verify your email before adding progress photos.')
            ->assertSee(route('verification.notice'))->assertDontSee('progressPhotoUpload');
        $this->post($submit, $data, $headers)->assertForbidden();
        $this->actingAs($owner)->get($gallery)->assertOk()->assertSeeText('Add photo')->assertSee('progressPhotoUpload');
        $this->post($submit, $data, $headers)->assertCreated();
    } finally {
        app()->instance('env', 'testing');
    }

    $photo = $owner->progressPhotos()->sole();
    $image = route('fitness.body-progress.photos.show', [$photo->id, 'image']);
    $download = route('fitness.body-progress.photos.download', $photo->id);
    $shown = $this->get($image)->assertOk()->assertHeader('Content-Disposition', 'inline')->streamedContent();
    $response = $this->get($download)->assertOk()->assertDownload('progress-photo-2026-12-01-'.$photo->id.'.jpg')
        ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store')
        ->and($response->streamedContent())->toBe($shown)
        ->and(substr($shown, 0, 2))->toBe("\xff\xd8");
    Livewire::actingAs($owner)->test('pages::fitness.progress-photos')->call('showPhoto', $photo->id)
        ->assertSeeText('Download JPEG')->assertSee($download)->assertDontSee($photo->storage_key);
    $this->actingAs($other)->get($download)->assertNotFound();
    app(DeleteProgressPhoto::class)->delete($owner, $photo->id, $photo->revision);
    $this->actingAs($owner)->get($download)->assertNotFound();
});

test('account export includes allowlisted photo metadata for the owner without private storage or credential references', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $photo = ProgressPhoto::factory()->for($owner)->create([
        'photo_date' => '2026-12-06', 'angle' => 'side', 'notes' => 'My metadata only',
    ]);
    $foreign = ProgressPhoto::factory()->for($other)->create(['notes' => 'Foreign private notes']);
    $url = route('account-data.export');
    $response = $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post($url)->assertDownload();

    $json = $response->streamedContent();
    $photos = json_decode($json, true, flags: JSON_THROW_ON_ERROR)['sections']['goals_and_body_progress']['progress_photos'];
    expect($photos)->toBe([[
        'id' => $photo->id, 'photo_date' => '2026-12-06', 'angle' => 'side', 'notes' => 'My metadata only',
        'image_width' => $photo->image_width, 'image_height' => $photo->image_height, 'image_bytes' => $photo->image_bytes,
        'thumbnail_width' => $photo->thumbnail_width, 'thumbnail_height' => $photo->thumbnail_height,
        'thumbnail_bytes' => $photo->thumbnail_bytes,
        'created_at' => $photo->created_at->copy()->utc()->format(AccountDeletionLedger::UTC_FORMAT),
        'updated_at' => $photo->updated_at->copy()->utc()->format(AccountDeletionLedger::UTC_FORMAT),
    ]])->and($json)->not->toContain($photo->storage_key, $photo->submission_token, $photo->submission_hash, $foreign->notes, $owner->deletion_identity);
});

test('account deletion revokes access and durably retries failed file cleanup', function () {
    $disk = Storage::fake(ProgressPhotoFiles::DISK);
    $files = app(ProgressPhotoFiles::class);
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $photo = ProgressPhoto::factory()->for($owner)->create();
    $kept = ProgressPhoto::factory()->for($other)->create();
    foreach ([$photo, $kept] as $record) {
        foreach (ProgressPhotoFiles::VARIANTS as $variant) {
            $disk->put($files->path($record->storage_key, $variant), 'synthetic derivative');
        }
    }
    $download = route('fitness.body-progress.photos.download', $photo->id);

    $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => now()->timestamp])
        ->post(route('account-data.delete'), ['password' => 'password', 'acknowledge' => '1'])
        ->assertRedirect(route('home'));
    $this->assertModelMissing($owner);
    $this->assertModelMissing($photo);
    $this->assertModelExists($kept);
    $this->actingAs($other)->get($download)->assertNotFound();
    $this->assertDatabaseHas('account_data_deletions', ['kind' => 'account', 'reference' => AccountDeletionLedger::accountReference($owner)]);
    $this->assertDatabaseHas('account_data_deletions', ['kind' => 'progress_photo', 'reference' => $photo->storage_key, 'account_id' => null]);
    $this->assertDatabaseHas(ProgressPhotoFiles::TASKS, ['kind' => 'purge', 'storage_key' => $photo->storage_key, 'attempts' => 0]);

    $failing = Mockery::mock(FilesystemAdapter::class);
    $failing->shouldReceive('makeDirectory')->once()->with('locks')->andReturnUsing(fn (string $path) => $disk->makeDirectory($path));
    $failing->shouldReceive('path')->once()->andReturnUsing(fn (string $path) => $disk->path($path));
    $failing->shouldReceive('delete')->once()->andReturn(false);
    Storage::set(ProgressPhotoFiles::DISK, $failing);
    $this->artisan('photos:cleanup')->assertFailed();
    Storage::set(ProgressPhotoFiles::DISK, $disk);
    $this->assertDatabaseHas(ProgressPhotoFiles::TASKS, ['storage_key' => $photo->storage_key, 'attempts' => 1]);
    $disk->assertExists($files->path($photo->storage_key, 'image'));
    expect($files->cleanDue()['cleaned'])->toBe(0);
    $this->travel(16)->minutes();
    $this->artisan('photos:cleanup')->assertSuccessful();
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
    $disk->assertMissing([$files->path($photo->storage_key, 'image'), $files->path($photo->storage_key, 'thumbnail')])
        ->assertExists([$files->path($kept->storage_key, 'image'), $files->path($kept->storage_key, 'thumbnail')]);
});

test('rolled back photo and account deletion leave both the durable ledger and cleanup queue untouched', function () {
    $owner = User::factory()->onboarded()->create();
    $photo = ProgressPhoto::factory()->for($owner)->create();
    foreach ([ProgressPhoto::class, User::class] as $model) {
        Event::listen('eloquent.deleted: '.$model, function (): never {
            throw new RuntimeException('Synthetic rollback after row removal.');
        });
    }
    expect(fn () => app(DeleteProgressPhoto::class)->delete($owner, $photo->id, $photo->revision))->toThrow(RuntimeException::class)
        ->and(fn () => app(DeleteAccount::class)->delete($owner->id, $owner->auth_version, 'password'))->toThrow(RuntimeException::class);
    $this->assertModelExists($owner);
    $this->assertModelExists($photo);
    $this->assertDatabaseEmpty('account_data_deletions');
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
});

test('a protected deletion ledger replays photo and account deletions without deleting a reused account ID', function () {
    $disk = Storage::fake(ProgressPhotoFiles::DISK);
    $manifest = Storage::fake('local')->path('deletions.enc');
    $files = app(ProgressPhotoFiles::class);
    [$owner, $other, $reused] = User::factory()->onboarded()->count(3)->create();
    $owner->forceFill(['deletion_identity' => null])->save();
    $individual = ProgressPhoto::factory()->for($other)->create();
    $cascaded = ProgressPhoto::factory()->for($owner)->create();
    $kept = ProgressPhoto::factory()->for($other)->create();
    $through = now()->utc()->format(AccountDeletionLedger::UTC_FORMAT);

    app(DeleteProgressPhoto::class)->delete($other, $individual->id, $individual->revision);
    foreach ([$owner, $reused] as $account) {
        app(DeleteAccount::class)->delete($account->id, $account->auth_version, 'password');
    }
    $this->artisan('privacy:export-deletion-ledger', ['file' => $manifest])->assertSuccessful();
    $this->artisan('privacy:export-deletion-ledger', ['file' => $manifest])->assertFailed();

    // Restore older rows and files, including an orphan thumbnail whose row no longer exists.
    DB::table('account_data_deletions')->delete();
    DB::table(ProgressPhotoFiles::TASKS)->delete();
    DB::table('users')->insert($owner->getAttributes());
    DB::table('users')->insert(array_replace($reused->getAttributes(), ['deletion_identity' => (string) Str::uuid()]));
    DB::table('progress_photos')->insert($individual->getAttributes());
    $olderOwnerPhoto = ProgressPhoto::factory()->for($owner)->create();
    foreach ([$individual, $cascaded, $olderOwnerPhoto, $kept] as $photo) {
        $disk->put($files->path($photo->storage_key, 'thumbnail'), 'restored derivative');
    }

    $options = ['file' => $manifest, '--through' => $through, '--apply' => true];
    $this->artisan('privacy:reconcile-deletions', $options)->assertExitCode(2);
    app()->instance('env', 'restore');
    try {
        $this->artisan('privacy:reconcile-deletions', array_replace($options, ['--through' => '2099-01-01T00:00:00Z']))->assertFailed();
        $tampered = Storage::disk('local')->path('tampered.enc');
        file_put_contents($tampered, substr((string) file_get_contents($manifest), 10));
        $this->artisan('privacy:reconcile-deletions', array_replace($options, ['file' => $tampered]))->assertFailed();
        $this->assertModelExists($owner);
        $this->assertModelExists($individual);
        $this->artisan('privacy:reconcile-deletions', $options)->assertSuccessful();
        $this->artisan('privacy:reconcile-deletions', $options)->assertSuccessful();
    } finally {
        app()->instance('env', 'testing');
    }

    $this->assertModelMissing($owner);
    $this->assertModelMissing($individual);
    $this->assertModelMissing($olderOwnerPhoto);
    $this->assertModelExists($reused);
    $this->assertModelExists($other);
    $this->assertModelExists($kept);
    $disk->assertMissing([
        $files->path($individual->storage_key, 'thumbnail'), $files->path($cascaded->storage_key, 'thumbnail'),
        $files->path($olderOwnerPhoto->storage_key, 'thumbnail'),
    ])->assertExists($files->path($kept->storage_key, 'thumbnail'));
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
    $this->assertDatabaseCount('account_data_deletions', 5);
});
