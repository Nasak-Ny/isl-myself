<?php

namespace App\Support;

use ErrorException;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/**
 * @phpstan-type Derivative array{jpeg: string, width: int, height: int, bytes: int}
 * @phpstan-type Derivatives array{image: Derivative, thumbnail: Derivative}
 */
final class ProgressPhotoImage
{
    public const MAX_KIB = 10240;

    private const MAX_EDGE = 8192;

    private const MAX_PIXELS = 25_000_000;

    /** @return Derivatives */
    public function prepare(UploadedFile $photo): array
    {
        if (! extension_loaded('gd') || ! function_exists('imagecreatefromjpeg')
            || ! function_exists('imagecreatefrompng') || ! function_exists('imagecreatefromwebp')
            || ! extension_loaded('fileinfo')) {
            throw ValidationException::withMessages(['photo' => __('Photo processing is unavailable on this server.')]);
        }
        if (! $photo->isValid() || $photo->getSize() > self::MAX_KIB * 1024) {
            $this->invalid();
        }

        $path = $photo->getPathname();
        $type = match ((new \finfo(FILEINFO_MIME_TYPE))->file($path)) {
            'image/jpeg' => IMAGETYPE_JPEG,
            'image/png' => IMAGETYPE_PNG,
            'image/webp' => IMAGETYPE_WEBP,
            default => $this->invalid(),
        };
        $jpegWarnings = ini_get('gd.jpeg_ignore_warning');
        if ($type === IMAGETYPE_JPEG && ($jpegWarnings === false || filter_var($jpegWarnings, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false)) {
            throw ValidationException::withMessages(['photo' => __('Strict JPEG decoding is unavailable on this server.')]);
        }

        set_error_handler(static function (int $severity): never {
            throw new ErrorException('Cannot decode or encode the progress photo.', severity: $severity);
        }, E_WARNING | E_NOTICE);

        try {
            $size = getimagesize($path);
            if ($size === false || $size[2] !== $type || min($size[0], $size[1]) < 1
                || max($size[0], $size[1]) > self::MAX_EDGE || $size[0] * $size[1] > self::MAX_PIXELS) {
                $this->invalid();
            }
            $bytes = file_get_contents($path, length: self::MAX_KIB * 1024 + 1);
            if ($bytes === false || strlen($bytes) > self::MAX_KIB * 1024) {
                $this->invalid();
            }
            ['orientation' => $orientation, 'png' => $png] = ProgressPhotoOrientation::inspect($bytes, $type);
            unset($bytes);

            $limit = ini_parse_quantity((string) ini_get('memory_limit'));
            $budget = $size[0] * $size[1] * 5 + 24 * 1024 * 1024;
            if ($limit > 0 && $limit - memory_get_usage(true) < $budget) {
                throw ValidationException::withMessages(['photo' => __('This photo exceeds the server’s processing capacity.')]);
            }
            $image = match ($type) {
                IMAGETYPE_JPEG => imagecreatefromjpeg($path),
                IMAGETYPE_PNG => imagecreatefromstring($png ?? $this->invalid()),
                IMAGETYPE_WEBP => imagecreatefromwebp($path),
            };
            unset($png);
            if ($image === false || imagesx($image) !== $size[0] || imagesy($image) !== $size[1]) {
                $this->invalid();
            }

            // Scale before orientation so a rotated copy never needs a second source-sized pixel buffer.
            $full = $this->scaled($image, 1920);
            unset($image);
            $full = $this->orient($full, $orientation);
            $thumbnail = $this->scaled($full, 480);

            return ['image' => $this->encode($full, 85), 'thumbnail' => $this->encode($thumbnail, 80)];
        } catch (ErrorException|UnexpectedValueException) {
            $this->invalid();
        } finally {
            restore_error_handler();
        }
    }

    private function scaled(GdImage $source, int $edge): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(1, $edge / max($width, $height));
        $outWidth = max(1, (int) round($width * $ratio));
        $outHeight = max(1, (int) round($height * $ratio));
        $output = imagecreatetruecolor($outWidth, $outHeight);
        $white = imagecolorallocate($output, 255, 255, 255);
        if ($white === false) {
            $this->invalid();
        }
        imagefilledrectangle($output, 0, 0, $outWidth - 1, $outHeight - 1, $white);
        imagecopyresampled($output, $source, 0, 0, 0, 0, $outWidth, $outHeight, $width, $height);

        return $output;
    }

    private function orient(GdImage $image, int $orientation): GdImage
    {
        $flip = match ($orientation) {
            2, 5, 7 => IMG_FLIP_HORIZONTAL,
            4 => IMG_FLIP_VERTICAL,
            default => null,
        };
        if ($flip !== null) {
            imageflip($image, $flip);
        }

        $degrees = match ($orientation) {
            3 => 180,
            5, 8 => 90,
            6, 7 => -90,
            default => 0,
        };
        if ($degrees === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $degrees, 0xFFFFFF);
        if ($rotated === false) {
            $this->invalid();
        }

        return $rotated;
    }

    /** @return Derivative */
    private function encode(GdImage $image, int $quality): array
    {
        ob_start();
        try {
            $encoded = imagejpeg($image, quality: $quality);
            $jpeg = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $width = imagesx($image);
        $height = imagesy($image);
        if (! $encoded || ! is_string($jpeg) || ! str_starts_with($jpeg, "\xff\xd8") || ! str_ends_with($jpeg, "\xff\xd9")) {
            $this->invalid();
        }
        $decoded = imagecreatefromstring($jpeg);
        if ($decoded === false || imagesx($decoded) !== $width || imagesy($decoded) !== $height) {
            $this->invalid();
        }

        return ['jpeg' => $jpeg, 'bytes' => strlen($jpeg), 'width' => $width, 'height' => $height];
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['photo' => __('Choose a valid still JPEG, PNG or WebP within the photo limits.')]);
    }
}
