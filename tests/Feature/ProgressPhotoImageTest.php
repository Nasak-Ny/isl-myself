<?php

use App\Support\ProgressPhotoImage;
use App\Support\ProgressPhotoOrientation;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

function photoFixturePixels(int $width = 120, int $height = 60): GdImage
{
    $image = imagecreatetruecolor($width, $height);
    $halfWidth = intdiv($width, 2);
    $halfHeight = intdiv($height, 2);
    imagefilledrectangle($image, 0, 0, $halfWidth - 1, $halfHeight - 1, 0xFF0000);
    imagefilledrectangle($image, $halfWidth, 0, $width - 1, $halfHeight - 1, 0x00FF00);
    imagefilledrectangle($image, 0, $halfHeight, $halfWidth - 1, $height - 1, 0x0000FF);
    imagefilledrectangle($image, $halfWidth, $halfHeight, $width - 1, $height - 1, 0xFFFF00);

    return $image;
}

function photoFixtureExif(int $orientation, bool $littleEndian = true): string
{
    return ($littleEndian ? "II\x2a\0" : "MM\0\x2a")
        .pack($littleEndian ? 'VvvvVv' : 'NnnnNn', 8, 1, 0x0112, 3, 1, $orientation)
        ."\0\0\0\0\0\0SYNTHETIC-PRIVATE-METADATA";
}

function photoFixtureChunk(string $type, string $value): string
{
    return pack('N', strlen($value)).$type.$value.hash('crc32b', $type.$value, true);
}

function photoFixturePng(GdImage $image, string $extra = ''): string
{
    ob_start();
    imagepng($image);
    $png = ob_get_clean();

    return substr_replace($png, $extra, 33, 0);
}

function photoFixtureJpeg(int $orientation, int $width = 120, int $height = 60): string
{
    ob_start();
    imagejpeg(photoFixturePixels($width, $height));
    $bytes = ob_get_clean();
    $exif = "Exif\0\0".photoFixtureExif($orientation, littleEndian: $orientation % 2 === 1);

    return substr_replace($bytes, "\xff\xe1".pack('n', strlen($exif) + 2).$exif, 2, 0);
}

/** @return list<int> */
function photoFixtureCorners(string $jpeg): array
{
    $image = imagecreatefromstring($jpeg);
    $right = imagesx($image) - 8;
    $bottom = imagesy($image) - 8;
    $colors = [];
    foreach ([[8, 8], [$right, 8], [8, $bottom], [$right, $bottom]] as [$x, $y]) {
        $color = imagecolorat($image, $x, $y);
        $colors[] = (($color & 0xFF0000) > 0x800000 ? 4 : 0)
            + (($color & 0x00FF00) > 0x008000 ? 2 : 0)
            + (($color & 0x0000FF) > 0x000080 ? 1 : 0);
    }

    return $colors;
}

dataset('photo EXIF orientations', [
    'normal' => [1, [4, 2, 1, 6]],
    'mirror horizontal' => [2, [2, 4, 6, 1]],
    'rotate 180' => [3, [6, 1, 2, 4]],
    'mirror vertical' => [4, [1, 6, 4, 2]],
    'transpose' => [5, [4, 1, 2, 6]],
    'rotate clockwise' => [6, [1, 4, 6, 2]],
    'transverse' => [7, [6, 2, 1, 4]],
    'rotate counterclockwise' => [8, [2, 6, 4, 1]],
]);

test('each EXIF transform preserves the expected pixel orientation without retaining metadata', function (int $orientation, array $expected) {
    $png = photoFixturePng(photoFixturePixels(), photoFixtureChunk('eXIf', photoFixtureExif($orientation)));

    $output = app(ProgressPhotoImage::class)->prepare(UploadedFile::fake()->createWithContent('synthetic.png', $png));

    expect(photoFixtureCorners($output['image']['jpeg']))->toBe($expected)
        ->and(photoFixtureCorners($output['thumbnail']['jpeg']))->toBe($expected)
        ->and($output['image']['width'])->toBe($orientation >= 5 ? 60 : 120)
        ->and($output['image']['height'])->toBe($orientation >= 5 ? 120 : 60)
        ->and($output['image']['jpeg'])->not->toContain('SYNTHETIC-PRIVATE-METADATA', "Exif\0\0");
    expect(ProgressPhotoOrientation::inspect(photoFixtureJpeg($orientation), IMAGETYPE_JPEG)['orientation'])->toBe($orientation);
})->with('photo EXIF orientations');

test('strict JPEG decoding applies each orientation and strips EXIF from both derivatives', function (int $orientation, array $expected) {
    $setting = ini_get('gd.jpeg_ignore_warning');
    if ($setting === false || filter_var($setting, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false) {
        $this->markTestSkipped('Strict JPEG fixtures require gd.jpeg_ignore_warning=0.');
    }
    $upload = UploadedFile::fake()->createWithContent('synthetic.jpg', photoFixtureJpeg($orientation));

    $output = app(ProgressPhotoImage::class)->prepare($upload);

    foreach ($output as $derivative) {
        expect(photoFixtureCorners($derivative['jpeg']))->toBe($expected)
            ->and([$derivative['width'], $derivative['height']])->toBe($orientation >= 5 ? [60, 120] : [120, 60])
            ->and($derivative['jpeg'])->not->toContain('SYNTHETIC-PRIVATE-METADATA', "Exif\0\0");
    }
})->with('photo EXIF orientations');

test('WebP EXIF also controls orientation and transparency is flattened to white', function () {
    $image = photoFixturePixels();
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefilledrectangle($image, 0, 0, 25, 25, 0x7F000000);
    ob_start();
    imagewebp($image, quality: 100);
    $source = ob_get_clean();

    $extended = chr(0x18)."\0\0\0".substr(pack('V', 119), 0, 3).substr(pack('V', 59), 0, 3);
    $imageChunks = substr($source, substr($source, 12, 4) === 'VP8X' ? 30 : 12);
    $exif = photoFixtureExif(6);
    $chunks = 'VP8X'.pack('V', 10).$extended.$imageChunks.'EXIF'.pack('V', strlen($exif)).$exif.(strlen($exif) % 2 === 0 ? '' : "\0");
    $webp = 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;

    $output = app(ProgressPhotoImage::class)->prepare(UploadedFile::fake()->createWithContent('synthetic.webp', $webp));

    expect(photoFixtureCorners($output['image']['jpeg']))->toBe([1, 7, 6, 2])
        ->and($output['image']['width'])->toBe(60)
        ->and($output['image']['jpeg'])->not->toContain('SYNTHETIC-PRIVATE-METADATA');
});

test('large derivatives preserve aspect ratio and thumbnails have their own encoding', function () {
    $upload = UploadedFile::fake()->createWithContent('large.png', photoFixturePng(photoFixturePixels(2400, 1200)));

    $output = app(ProgressPhotoImage::class)->prepare($upload);

    expect([$output['image']['width'], $output['image']['height'], $output['thumbnail']['width'], $output['thumbnail']['height']])
        ->toBe([1920, 960, 480, 240])
        ->and($output['image']['jpeg'])->not->toBe($output['thumbnail']['jpeg'])
        ->and($output['image']['bytes'])->toBe(strlen($output['image']['jpeg']));
});

test('PNG animation, bad CRC, excessive dimensions, unsafe content and oversize uploads are rejected', function () {
    $image = photoFixturePixels();
    $valid = photoFixturePng($image);
    $excessPixels = substr_replace($valid, photoFixtureChunk('IHDR', pack('NN', 5001, 5000).substr($valid, 24, 5)), 8, 25);
    $excessEdge = substr_replace($valid, photoFixtureChunk('IHDR', pack('NN', 8193, 12).substr($valid, 24, 5)), 8, 25);
    $invalidFiles = [
        UploadedFile::fake()->createWithContent('animated.png', photoFixturePng($image, photoFixtureChunk('acTL', pack('NN', 2, 0)))),
        UploadedFile::fake()->createWithContent('bad-crc.png', substr_replace($valid, "\0\0\0\0", -4)),
        UploadedFile::fake()->createWithContent('corrupt.png', substr($valid, 0, -12)),
        UploadedFile::fake()->createWithContent('too-many-pixels.png', $excessPixels),
        UploadedFile::fake()->createWithContent('too-wide.png', $excessEdge),
        UploadedFile::fake()->createWithContent('unsafe.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>invalid</script></svg>'),
        UploadedFile::fake()->image('too-large.png')->size(10241),
    ];

    foreach ($invalidFiles as $file) {
        expect(fn () => app(ProgressPhotoImage::class)->prepare($file))->toThrow(ValidationException::class);
    }
});

test('WebP animation flags and inconsistent container lengths are rejected', function () {
    ob_start();
    imagewebp(photoFixturePixels(), quality: 100);
    $still = ob_get_clean();
    $imageChunks = substr($still, substr($still, 12, 4) === 'VP8X' ? 30 : 12);
    $canvas = "\x02\0\0\0".substr(pack('V', 119), 0, 3).substr(pack('V', 59), 0, 3);
    $chunks = 'VP8X'.pack('V', 10).$canvas.$imageChunks;
    $animated = 'RIFF'.pack('V', strlen($chunks) + 4).'WEBP'.$chunks;

    foreach ([$animated, $still."\0"] as $bytes) {
        expect(fn () => app(ProgressPhotoImage::class)->prepare(UploadedFile::fake()->createWithContent('invalid.webp', $bytes)))
            ->toThrow(ValidationException::class);
    }
});

test('the JPEG source path requires strict warnings and re-encodes a rotated image when available', function () {
    $file = UploadedFile::fake()->createWithContent('portrait.jpg', photoFixtureJpeg(6));
    $setting = ini_get('gd.jpeg_ignore_warning');

    if ($setting === false || filter_var($setting, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false) {
        expect(fn () => app(ProgressPhotoImage::class)->prepare($file))
            ->toThrow(ValidationException::class, 'Strict JPEG decoding is unavailable on this server.');

        return;
    }

    $output = app(ProgressPhotoImage::class)->prepare($file);
    expect(photoFixtureCorners($output['image']['jpeg']))->toBe([1, 4, 6, 2]);

    $jpeg = photoFixtureJpeg(6);
    foreach ([substr($jpeg, 0, -2), substr($jpeg, 0, -40)."\xff\xd9", photoFixtureJpeg(9)] as $malformed) {
        $incomplete = UploadedFile::fake()->createWithContent('bad.jpg', $malformed);
        expect(fn () => app(ProgressPhotoImage::class)->prepare($incomplete))->toThrow(ValidationException::class);
    }

    $large = UploadedFile::fake()->createWithContent('large.jpg', photoFixtureJpeg(7, 2400, 1200));
    $output = app(ProgressPhotoImage::class)->prepare($large);
    expect([$output['image']['width'], $output['image']['height'], $output['thumbnail']['width'], $output['thumbnail']['height']])
        ->toBe([960, 1920, 240, 480]);
});
