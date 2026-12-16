<?php

namespace App\Support;

use UnexpectedValueException;

final class ProgressPhotoOrientation
{
    /** @return array{orientation: int, png: ?string} */
    public static function inspect(string $bytes, int $type): array
    {
        [$exif, $png] = match ($type) {
            IMAGETYPE_JPEG => [self::jpegExif($bytes), null],
            IMAGETYPE_PNG => self::pngExif($bytes),
            IMAGETYPE_WEBP => [self::webpExif($bytes), null],
            default => self::invalid(),
        };

        return [
            'orientation' => $exif === null ? 1 : self::orientation(str_starts_with($exif, "Exif\0\0") ? substr($exif, 6) : $exif),
            'png' => $png,
        ];
    }

    private static function jpegExif(string $bytes): ?string
    {
        $size = strlen($bytes);
        if (! str_starts_with($bytes, "\xff\xd8") || ! str_ends_with($bytes, "\xff\xd9")) {
            self::invalid();
        }

        $exif = null;
        for ($offset = 2; $offset < $size - 2;) {
            if ($bytes[$offset++] !== "\xff") {
                self::invalid();
            }
            while ($offset < $size && $bytes[$offset] === "\xff") {
                $offset++;
            }
            if ($offset + 3 > $size) {
                self::invalid();
            }
            $marker = ord($bytes[$offset++]);
            $length = self::number('n', $bytes, $offset);
            if ($length < 2 || $length > $size - $offset - 2) {
                self::invalid();
            }
            if ($marker === 0xDA) {
                return $exif;
            }
            if ($marker === 0xE1 && substr($bytes, $offset + 2, 6) === "Exif\0\0") {
                if ($exif !== null || $length < 8) {
                    self::invalid();
                }
                $exif = substr($bytes, $offset + 2, $length - 2);
            }
            $offset += $length;
        }

        self::invalid();
    }

    /** @return array{?string, string} */
    private static function pngExif(string $bytes): array
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            self::invalid();
        }

        $exif = null;
        $png = substr($bytes, 0, 8);
        $imageData = false;
        $imageDataEnded = false;
        $size = strlen($bytes);
        for ($offset = 8; $offset <= $size - 12; $offset += $length + 12) {
            $length = self::number('N', $bytes, $offset);
            if ($length > $size - $offset - 12) {
                self::invalid();
            }
            $type = substr($bytes, $offset + 4, 4);
            if (($offset === 8 && ($type !== 'IHDR' || $length !== 13)) || ($offset !== 8 && $type === 'IHDR')
                || in_array($type, ['acTL', 'fcTL', 'fdAT'], true)
                || hash('crc32b', substr($bytes, $offset + 4, $length + 4), true) !== substr($bytes, $offset + 8 + $length, 4)) {
                self::invalid();
            }
            if ($type === 'eXIf') {
                if ($exif !== null) {
                    self::invalid();
                }
                $exif = substr($bytes, $offset + 8, $length);
            }
            if ($type === 'IDAT') {
                if ($imageDataEnded) {
                    self::invalid();
                }
                $imageData = true;
            } elseif ($imageData) {
                $imageDataEnded = true;
            }
            // Suppress ancillary metadata before libpng can expand compressed text or profiles.
            if (in_array($type, ['IHDR', 'PLTE', 'tRNS', 'IDAT', 'IEND'], true)) {
                $png .= substr($bytes, $offset, $length + 12);
            } elseif (ctype_upper($type[0])) {
                self::invalid();
            }
            if ($type === 'IEND') {
                if (! $imageData || $length !== 0 || $offset + 12 !== $size) {
                    self::invalid();
                }

                return [$exif, $png];
            }
        }

        self::invalid();
    }

    private static function webpExif(string $bytes): ?string
    {
        $size = strlen($bytes);
        if ($size < 20 || ! str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP'
            || self::number('V', $bytes, 4) !== $size - 8) {
            self::invalid();
        }

        $exif = null;
        $imageChunk = false;
        $offset = 12;
        while ($offset <= $size - 8) {
            $type = substr($bytes, $offset, 4);
            $length = self::number('V', $bytes, $offset + 4);
            $padding = $length % 2;
            if ($length + $padding > $size - $offset - 8 || in_array($type, ['ANIM', 'ANMF'], true)
                || ($padding === 1 && $bytes[$offset + 8 + $length] !== "\0")) {
                self::invalid();
            }
            if ($type === 'VP8X' && ($offset !== 12 || $length !== 10 || (ord($bytes[$offset + 8]) & 0x02) !== 0)) {
                self::invalid();
            }
            if ($type === 'VP8 ' || $type === 'VP8L') {
                if ($imageChunk) {
                    self::invalid();
                }
                $imageChunk = true;
            }
            if ($type === 'EXIF') {
                if ($exif !== null) {
                    self::invalid();
                }
                $exif = substr($bytes, $offset + 8, $length);
            }
            $offset += 8 + $length + $padding;
        }
        if ($offset !== $size || ! $imageChunk) {
            self::invalid();
        }

        return $exif;
    }

    private static function orientation(string $tiff): int
    {
        $little = match (substr($tiff, 0, 4)) {
            "II\x2a\0" => true,
            "MM\0\x2a" => false,
            default => self::invalid(),
        };
        $size = strlen($tiff);
        if ($size < 8) {
            self::invalid();
        }

        $short = $little ? 'v' : 'n';
        $long = $little ? 'V' : 'N';
        $offset = self::number($long, $tiff, 4);
        if ($offset < 8 || $offset > $size - 6) {
            self::invalid();
        }
        $count = self::number($short, $tiff, $offset);
        $entry = $offset + 2;
        if ($count > intdiv($size - $entry - 4, 12)) {
            self::invalid();
        }

        $orientation = null;
        for ($index = 0; $index < $count; $index++, $entry += 12) {
            if (self::number($short, $tiff, $entry) !== 0x0112) {
                continue;
            }
            if ($orientation !== null || self::number($short, $tiff, $entry + 2) !== 3 || self::number($long, $tiff, $entry + 4) !== 1) {
                self::invalid();
            }
            $orientation = self::number($short, $tiff, $entry + 8);
            if ($orientation < 1 || $orientation > 8) {
                self::invalid();
            }
        }

        return $orientation ?? 1;
    }

    private static function number(string $format, string $bytes, int $offset): int
    {
        return (int) (unpack($format, $bytes, $offset)[1] ?? self::invalid());
    }

    private static function invalid(): never
    {
        throw new UnexpectedValueException('Invalid or unsupported progress photo container.');
    }
}
