<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SharedFoodIllustration
{
    public const MAX_KIB = 2048;

    public const MAX_DIMENSION = 1024;

    public static function prepare(?UploadedFile $upload): string
    {
        Validator::make(['illustration' => $upload], [
            'illustration' => ['required', 'file', 'max:'.self::MAX_KIB],
        ], [], ['illustration' => __('Food illustration')])->validate();

        if (! extension_loaded('gd') || ! function_exists('imagepng')) {
            throw ValidationException::withMessages(['illustration' => __('PNG processing is unavailable on this server.')]);
        }

        $bytes = $upload?->get();
        $size = is_string($bytes) ? @getimagesizefromstring($bytes) : false;
        if ($size === false || $size[2] !== IMAGETYPE_PNG || ! self::validChunks($bytes)) {
            throw ValidationException::withMessages(['illustration' => __('Choose a valid PNG image.')]);
        }
        if ($size[0] < 1 || $size[1] < 1 || max($size[0], $size[1]) > self::MAX_DIMENSION) {
            throw ValidationException::withMessages(['illustration' => __('The PNG may be up to :size pixels on each side.', ['size' => self::MAX_DIMENSION])]);
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw ValidationException::withMessages(['illustration' => __('Choose a valid PNG image.')]);
        }
        imagesavealpha($image, true);

        ob_start();
        try {
            $encoded = @imagepng($image);
            $png = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $encoded || ! is_string($png) || $png === '') {
            throw ValidationException::withMessages(['illustration' => __('The illustration could not be prepared.')]);
        }

        return $png;
    }

    private static function validChunks(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            return false;
        }

        $size = strlen($bytes);
        for ($offset = 8; $offset <= $size - 12; $offset += $length + 12) {
            $length = unpack('Nsize', substr($bytes, $offset, 4))['size'] ?? null;
            if ($length === null || $length > $size - $offset - 12) {
                return false;
            }

            $chunk = substr($bytes, $offset + 4, $length + 4);
            if (hash('crc32b', $chunk, true) !== substr($bytes, $offset + 8 + $length, 4)) {
                return false;
            }
            if (str_starts_with($chunk, 'IEND')) {
                return $length === 0 && $offset + 12 === $size;
            }
        }

        return false;
    }
}
