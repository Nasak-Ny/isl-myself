<?php

use App\Models\Exercise;
use App\Support\ExerciseDemonstration;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $files = Storage::fake('local');
    $files->makeDirectory('public/exercise-media');
    app()->usePublicPath($files->path('public'));
});

test('reviewed local media renders with user-initiated animation or accessible native playback', function (string $extension, string $mime) {
    $files = Storage::disk('local');
    $files->put('public/exercise-media/demo.'.$extension, 'Disposable media fixture');
    $files->put('public/exercise-media/poster.png', 'Disposable poster fixture');
    $exercise = Exercise::factory()->shared()->create([
        'demonstration_file' => 'demo.'.$extension,
        'demonstration_poster' => 'poster.png',
        'demonstration_reviewed_at' => now(),
    ]);

    expect(ExerciseDemonstration::forExercise($exercise))->toBe([
        'src' => asset('exercise-media/demo.'.$extension),
        'mime' => $mime,
        'poster' => asset('exercise-media/poster.png'),
    ]);
    $view = Blade::render('<x-exercise-details :exercise="$exercise" />', compact('exercise'));
    expect($view)->toContain('Exercise demonstration', 'poster.png')->not->toContain(' autoplay', '<iframe');
    if (str_starts_with($mime, 'video/')) {
        expect($view)->toContain('<video controls playsinline preload="none"', 'type="'.$mime.'"', 'Demonstration for');
    } else {
        expect($view)->toContain('<template x-if="playing">', 'Play animation', 'aria-pressed');
    }
})->with([['gif', 'image/gif'], ['webp', 'image/webp'], ['mp4', 'video/mp4'], ['webm', 'video/webm']]);

test('a missing approved asset falls back to text and keeps the instructions visible', function () {
    $exercise = Exercise::factory()->shared()->create([
        'demonstration_file' => 'missing.mp4', 'demonstration_poster' => 'missing.png',
        'demonstration_reviewed_at' => now(), 'instructions' => 'Move slowly.',
    ]);

    expect(ExerciseDemonstration::forExercise($exercise))->toBe(['src' => null, 'mime' => 'video/mp4', 'poster' => null]);
    expect(Blade::render('<x-exercise-details :exercise="$exercise" />', compact('exercise')))
        ->toContain('The demonstration is temporarily unavailable.', 'Move slowly.')
        ->not->toContain('<video', 'missing.mp4');
});

test('unsafe or unsupported file names cannot publish media', function (string $file) {
    $exercise = Exercise::factory()->shared()->create(['demonstration_file' => $file, 'demonstration_reviewed_at' => now()]);
    expect(ExerciseDemonstration::forExercise($exercise))->toBeNull();
})->with(['../demo.gif', 'nested/demo.webp', 'C:\\demo.mp4', 'https://example.test/demo.webm', '%2e%2e.gif', 'demo.svg', 'demo.gif?test', '.hidden.gif']);

test('only reviewed shared media is shown and instructions are escaped as text', function () {
    Storage::disk('local')->put('public/exercise-media/demo.gif', 'Disposable media fixture');
    $private = Exercise::factory()->create(['demonstration_file' => 'demo.gif', 'demonstration_reviewed_at' => now()]);
    $exercise = Exercise::factory()->shared()->create(['demonstration_file' => 'demo.gif', 'instructions' => '<iframe>text</iframe>']);
    expect(ExerciseDemonstration::forExercise($private))->toBeNull();
    expect(ExerciseDemonstration::forExercise($exercise))->toBeNull();
    expect(Blade::render('<x-exercise-details :exercise="$exercise" />', compact('exercise')))
        ->toContain('&lt;iframe&gt;text&lt;/iframe&gt;')
        ->not->toContain('Exercise demonstration', '<iframe>');
});
