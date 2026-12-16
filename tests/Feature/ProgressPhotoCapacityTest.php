<?php

namespace Tests\Feature;

use App\Support\ProgressPhotoImage;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

// PHPUnit's isolated runner needs the Composer path when bootstrapped through Pest.
if (! defined('PHPUNIT_COMPOSER_INSTALL')) {
    define('PHPUNIT_COMPOSER_INSTALL', dirname(__DIR__, 2).'/vendor/autoload.php');
}

final class ProgressPhotoCapacityTest extends TestCase
{
    #[RunInSeparateProcess]
    #[DataProvider('sourceFormats')]
    public function test_an_input_at_the_25_megapixel_limit_produces_bounded_jpeg_derivatives(string $format): void
    {
        $setting = ini_get('gd.jpeg_ignore_warning');
        if ($format === 'jpg' && ($setting === false || filter_var($setting, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false)) {
            $this->markTestSkipped('Strict JPEG fixtures require gd.jpeg_ignore_warning=0.');
        }

        $source = imagecreatetruecolor(5000, 5000);
        ob_start();
        match ($format) {
            'jpg' => imagejpeg($source, quality: 85),
            'png' => imagepng($source),
        };
        $bytes = ob_get_clean();
        unset($source);
        $upload = UploadedFile::fake()->createWithContent('maximum.'.$format, $bytes);

        $output = app(ProgressPhotoImage::class)->prepare($upload);

        $this->assertSame([1920, 1920], [$output['image']['width'], $output['image']['height']]);
        $this->assertSame([480, 480], [$output['thumbnail']['width'], $output['thumbnail']['height']]);
    }

    /** @return array<string, array{string}> */
    public static function sourceFormats(): array
    {
        return ['PNG' => ['png'], 'strict JPEG' => ['jpg']];
    }
}
