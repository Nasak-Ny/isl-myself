<?php

namespace Tests\Feature;

use App\Support\ProgressPhotoImage;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\TestCase;

// PHPUnit's isolated runner needs the Composer path when bootstrapped through Pest.
if (! defined('PHPUNIT_COMPOSER_INSTALL')) {
    define('PHPUNIT_COMPOSER_INSTALL', dirname(__DIR__, 2).'/vendor/autoload.php');
}

final class ProgressPhotoCapacityTest extends TestCase
{
    #[RunInSeparateProcess]
    public function test_an_input_at_the_25_megapixel_limit_produces_a_bounded_jpeg(): void
    {
        $source = imagecreatetruecolor(5000, 5000);
        ob_start();
        imagepng($source);
        $bytes = ob_get_clean();
        unset($source);
        $upload = UploadedFile::fake()->createWithContent('maximum.png', $bytes);

        $output = app(ProgressPhotoImage::class)->prepare($upload);

        $this->assertSame([1920, 1920], [$output['image']['width'], $output['image']['height']]);
    }
}
