<?php

namespace App\Console\Commands;

use App\Support\ProgressPhotoFiles;
use Illuminate\Console\Command;

final class CleanupProgressPhotos extends Command
{
    protected $signature = 'photos:cleanup';

    protected $description = 'Process due private progress photo file cleanup tasks';

    public function handle(ProgressPhotoFiles $files): int
    {
        $result = $files->cleanDue();
        $this->info(sprintf('Cleaned %d task(s). Deferred %d task(s) for retry.', $result['cleaned'], $result['deferred']));

        return $result['deferred'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
