<?php

use App\Actions\DeleteProgressPhoto;
use App\Models\AdminPermission;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\FeatureRegistry;
use App\Support\ProgressPhotoFiles;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

function progressPhotoSubmission(?string $token = null): array
{
    return [
        'photo' => UploadedFile::fake()->image('original-name.png', 640, 320),
        'photo_date' => '2026-12-10',
        'angle' => 'front',
        'notes' => 'Synthetic notes',
        'submission_token' => $token ?? (string) Str::uuid(),
    ];
}

beforeEach(function () {
    Storage::fake(ProgressPhotoFiles::DISK);
    $this->travelTo(now()->setDate(2026, 12, 16)->startOfDay()->addHours(10));
});

test('photo writes require opt-in in tests and remain blocked in production', function () {
    $owner = User::factory()->onboarded()->create();
    $this->actingAs($owner)->post(route('fitness.body-progress.photos.store'), progressPhotoSubmission(), ['Accept' => 'application/json'])->assertNotFound();

    config(['progress-photos.uploads_enabled' => true]);
    $environment = $this->app->environment();
    try {
        $this->app->instance('env', 'production');
        expect($owner->can('create', ProgressPhoto::class))->toBeFalse();
    } finally {
        $this->app->instance('env', $environment);
    }

    $this->assertDatabaseEmpty('progress_photos');
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
});

test('derivatives require owner fitness access and are delivered privately even after hiding Body Progress', function () {
    [$owner, $administrator] = User::factory()->onboarded()->count(2)->create();
    AdminPermission::factory()->for($administrator, 'user')->create(['capability' => 'manage_users']);
    $incomplete = User::factory()->create();
    $unverified = User::factory()->onboarded()->unverified()->create();
    $photo = ProgressPhoto::factory()->for($owner)->create();
    $files = app(ProgressPhotoFiles::class);
    $fixture = UploadedFile::fake()->image('image.jpg');
    $image = file_get_contents($fixture->getPathname());
    foreach (ProgressPhotoFiles::VARIANTS as $variant) {
        $files->disk()->put($files->path($photo->storage_key, $variant), $image);
    }

    $url = fn (string $variant): string => route('fitness.body-progress.photos.show', [$photo->id, $variant]);
    $this->get($url('thumbnail'))->assertRedirect(route('login'));
    $this->actingAs($incomplete)->get($url('image'))->assertRedirect(route('onboarding.index'));
    $this->actingAs($unverified)->get($url('thumbnail'))->assertRedirect(route('verification.notice'));
    $this->actingAs($administrator)->get($url('image'))->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get($url('thumbnail'))->assertNotFound();

    app(FeatureRegistry::class)->setVisibility($owner, FeatureRegistry::BODY_PROGRESS, false);
    foreach (ProgressPhotoFiles::VARIANTS as $variant) {
        $response = $this->actingAs($owner)->get($url($variant))->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
        expect($response->headers->get('Cache-Control'))->toContain('private', 'no-store');
        expect($response->streamedContent())->toBe($image);
    }
    $files->disk()->delete($files->path($photo->storage_key, 'thumbnail'));
    $this->get($url('thumbnail'))->assertNotFound();
    $this->get($url('original'))->assertNotFound();
});

test('photo publication is owner-scoped, allows matching dates and angles, and is retry safe', function () {
    config(['progress-photos.uploads_enabled' => true]);
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $data = progressPhotoSubmission();
    $url = route('fitness.body-progress.photos.store');
    $post = fn (array $input) => $this->actingAs($owner)->post($url, $input, ['Accept' => 'application/json']);

    $new = $post($data + ['user_id' => $other->id, 'storage_key' => 'forged'])->assertCreated();
    $id = $new->json('id');
    $post($data)->assertOk()->assertJson(['id' => $id]);
    $post(array_replace($data, ['notes' => 'Different input']))->assertUnprocessable()->assertJsonValidationErrors('submission_token');
    $post(progressPhotoSubmission())->assertCreated();

    $photo = $owner->progressPhotos()->findOrFail($id);
    expect($photo->photo_date->toDateString())->toBe('2026-12-10')
        ->and($photo->angle)->toBe('front')
        ->and($photo->notes)->toBe('Synthetic notes')
        ->and($photo->storage_key)->toMatch('/^[a-f0-9]{32}$/')
        ->and($photo->image_width)->toBe(640)
        ->and($photo->thumbnail_width)->toBe(480);
    expect($other->progressPhotos()->count())->toBe(0);
    $new->assertJsonMissingPath('storage_key')->assertJsonMissingPath('submission_hash');
    $this->assertDatabaseCount('progress_photos', 2);
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
    $files = app(ProgressPhotoFiles::class);
    expect($files->disk()->allFiles('staging'))->toBeEmpty();
    expect($files->disk()->allFiles('committed'))->toHaveCount(4);
});

test('photo count, total bytes including thumbnails, and concurrent owner admission are enforced', function () {
    config(['progress-photos.uploads_enabled' => true, 'progress-photos.max_photos' => 1]);
    $owner = User::factory()->onboarded()->create();
    $files = app(ProgressPhotoFiles::class);
    $post = fn () => $this->actingAs($owner)->post(route('fitness.body-progress.photos.store'), progressPhotoSubmission(), ['Accept' => 'application/json']);

    $lock = $files->lockOwner($owner->id);
    try {
        $post()->assertConflict();
        $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
    } finally {
        fclose($lock);
    }

    $post()->assertCreated();
    $post()->assertUnprocessable()->assertJsonValidationErrors('photo');
    $saved = $owner->progressPhotos()->sole();
    config(['progress-photos.max_photos' => 300, 'progress-photos.max_bytes' => $saved->image_bytes + $saved->thumbnail_bytes * 2 + $saved->image_bytes - 1]);
    $post()->assertUnprocessable()->assertJsonValidationErrors('photo');
    $this->assertDatabaseCount('progress_photos', 1);
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
});

test('a partial promotion rolls back and a failed cleanup is retried from the durable staging record', function () {
    config(['progress-photos.uploads_enabled' => true]);
    $owner = User::factory()->onboarded()->create();
    $disk = Storage::disk(ProgressPhotoFiles::DISK);
    $failing = Mockery::mock(FilesystemAdapter::class);
    foreach (['makeDirectory', 'path', 'fileExists', 'put', 'size'] as $method) {
        $failing->shouldReceive($method)->andReturnUsing($disk->{$method}(...));
    }
    $failing->shouldReceive('move')->withArgs(fn (string $source): bool => str_starts_with($source, 'staging/image/'))->once()->andReturnUsing($disk->move(...));
    $failing->shouldReceive('move')->withArgs(fn (string $source): bool => str_starts_with($source, 'staging/thumbnail/'))->once()->andThrow(new RuntimeException('Synthetic promotion failure.'));
    $failing->shouldReceive('delete')->once()->andThrow(new RuntimeException('Synthetic cleanup failure.'));
    Storage::set(ProgressPhotoFiles::DISK, $failing);

    $this->actingAs($owner)->post(route('fitness.body-progress.photos.store'), progressPhotoSubmission(), ['Accept' => 'application/json'])
        ->assertServiceUnavailable();

    $this->assertDatabaseEmpty('progress_photos');
    $task = DB::table(ProgressPhotoFiles::TASKS)->sole();
    expect($task->kind)->toBe('staging');
    Storage::set(ProgressPhotoFiles::DISK, $disk);
    $files = app(ProgressPhotoFiles::class);
    $disk->assertExists($files->path($task->storage_key, 'image'));
    $disk->assertExists($files->path($task->storage_key, 'thumbnail', staging: true));
    expect($files->cleanDue()['cleaned'])->toBe(0);

    $this->travel(24)->hours();
    expect($files->cleanDue()['cleaned'])->toBe(1);
    $disk->assertMissing($files->path($task->storage_key, 'image'));
    $disk->assertMissing($files->path($task->storage_key, 'thumbnail', staging: true));
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
});

test('an exception after commit reconciles against the saved row without removing derivatives', function () {
    config(['progress-photos.uploads_enabled' => true]);
    $owner = User::factory()->onboarded()->create();
    Event::listen('eloquent.created: '.ProgressPhoto::class, function (): void {
        DB::afterCommit(static function (): never {
            throw new RuntimeException('Synthetic lost commit acknowledgement.');
        });
    });

    $this->actingAs($owner)->post(route('fitness.body-progress.photos.store'), progressPhotoSubmission(), ['Accept' => 'application/json'])->assertOk();

    $photo = $owner->progressPhotos()->sole();
    $files = app(ProgressPhotoFiles::class);
    expect($files->disk()->allFiles('committed'))->toHaveCount(2);
    $files->disk()->assertExists($files->path($photo->storage_key, 'image'));
    $this->assertDatabaseEmpty(ProgressPhotoFiles::TASKS);
});

test('cleanup protects active generations and committed files and durably purges deleted photos', function () {
    [$owner, $other] = User::factory()->onboarded()->count(2)->create();
    $photo = ProgressPhoto::factory()->for($owner)->create();
    $files = app(ProgressPhotoFiles::class);
    $key = $photo->storage_key;
    $files->disk()->put($files->path($key, 'image'), 'stored-image');
    $files->disk()->put($files->path($key, 'thumbnail'), 'stored-thumbnail');
    $files->disk()->put($files->path($key, 'thumbnail', staging: true), 'abandoned-thumbnail');
    DB::table(ProgressPhotoFiles::TASKS)->insert(['storage_key' => $key, 'kind' => 'staging', 'available_at' => now()]);

    $active = $files->lockGeneration($key);
    try {
        expect($files->cleanDue()['cleaned'])->toBe(0);
    } finally {
        fclose($active);
    }
    expect($files->cleanDue()['cleaned'])->toBe(1);
    $files->disk()->assertMissing($files->path($key, 'thumbnail', staging: true));
    $files->disk()->assertExists($files->path($key, 'image'));

    $delete = app(DeleteProgressPhoto::class);
    expect(fn () => $delete->delete($owner, $photo->id, 1))->toThrow(ValidationException::class);
    expect(fn () => $delete->delete($other, $photo->id, 0))->toThrow(ModelNotFoundException::class);
    $this->assertDatabaseHas('progress_photos', ['id' => $photo->id]);
    $delete->delete($owner, $photo->id, 0);
    $this->assertDatabaseMissing('progress_photos', ['id' => $photo->id]);
    $this->assertDatabaseHas(ProgressPhotoFiles::TASKS, ['storage_key' => $key, 'kind' => 'purge']);

    $this->artisan('photos:cleanup')->assertSuccessful();
    $files->disk()->assertMissing([$files->path($key, 'image'), $files->path($key, 'thumbnail')]);
    expect($files->cleanDue()['cleaned'])->toBe(0);
});
