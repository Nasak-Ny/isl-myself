<?php

namespace App\Support;

use App\Models\Exercise;

final class ExerciseDemonstration
{
    private const FORMATS = [
        'gif' => 'image/gif', 'webp' => 'image/webp',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];

    /** @return array{src: ?string, mime: string, poster: ?string}|null */
    public static function forExercise(Exercise $exercise): ?array
    {
        $file = $exercise->demonstration_file;
        if (! $exercise->isShared() || $exercise->demonstration_reviewed_at === null || ! is_string($file)) {
            return null;
        }

        $extension = self::extension($file);
        if ($extension === null || ! isset(self::FORMATS[$extension])) {
            return null;
        }

        $poster = $exercise->demonstration_poster;
        $posterUrl = is_string($poster) && in_array(self::extension($poster), ['png', 'jpg', 'jpeg'], true) ? self::localUrl($poster) : null;

        return ['src' => self::localUrl($file), 'mime' => self::FORMATS[$extension], 'poster' => $posterUrl];
    }

    private static function extension(string $name): ?string
    {
        return preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,119}\.([A-Za-z0-9]{2,4})\z/', $name, $parts) === 1
            ? strtolower($parts[1])
            : null;
    }

    private static function localUrl(string $name): ?string
    {
        $public = realpath(public_path());
        $root = realpath(public_path('exercise-media'));
        if ($public === false || $root === false || ! str_starts_with($root, $public.DIRECTORY_SEPARATOR)) {
            return null;
        }

        $file = realpath($root.DIRECTORY_SEPARATOR.$name);

        return $file !== false && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file)
            ? asset('exercise-media/'.$name)
            : null;
    }
}
