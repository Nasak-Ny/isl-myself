<?php

namespace App\Support;

use App\Models\ProgressPhoto;
use Illuminate\Database\Connection;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * @phpstan-import-type Derivatives from ProgressPhotoImage
 */
final class ProgressPhotoFiles
{
    public const DISK = 'progress-photos';

    public const VARIANTS = ['image', 'thumbnail'];

    public const TASKS = 'progress_photo_file_tasks';

    public static function validKey(string $key): bool
    {
        return preg_match('/\A[a-f0-9]{32}\z/', $key) === 1;
    }

    public function disk(): FilesystemAdapter
    {
        return Storage::disk(self::DISK);
    }

    public function path(string $key, string $variant, bool $staging = false): string
    {
        if (! self::validKey($key) || ! in_array($variant, self::VARIANTS, true)) {
            throw new RuntimeException('Invalid progress photo storage reference.');
        }

        return ($staging ? 'staging/' : 'committed/').$variant.'/'.$key.'.jpg';
    }

    /** @return resource|null */
    public function lockOwner(int $ownerId): mixed
    {
        return $this->lock('owner-'.hash('sha256', (string) $ownerId));
    }

    /** @return resource|null */
    public function lockGeneration(string $key): mixed
    {
        if (! self::validKey($key)) {
            throw new RuntimeException('Invalid progress photo storage reference.');
        }

        return $this->lock('generation-'.substr($key, 0, 4));
    }

    /** @return resource|null */
    private function lock(string $name): mixed
    {
        $disk = $this->disk();
        if (! $disk->makeDirectory('locks')) {
            throw new RuntimeException('The progress photo lock directory is unavailable.');
        }
        $handle = @fopen($disk->path('locks/'.$name.'.lock'), 'c+b');
        if ($handle === false) {
            throw new RuntimeException('The progress photo lock could not be opened.');
        }
        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return null;
        }

        return $handle;
    }

    /** @param Derivatives $derivatives */
    public function stage(string $key, array $derivatives): void
    {
        $disk = $this->disk();
        foreach ($derivatives as $variant => $derivative) {
            $path = $this->path($key, $variant, staging: true);
            if ($disk->fileExists($path) || ! $disk->put($path, $derivative['jpeg']) || $disk->size($path) !== $derivative['bytes']) {
                throw new RuntimeException('The progress photo derivative could not be staged.');
            }
        }
    }

    public function promote(string $key): void
    {
        $disk = $this->disk();
        foreach (self::VARIANTS as $variant) {
            $destination = $this->path($key, $variant);
            if ($disk->fileExists($destination) || ! $disk->move($this->path($key, $variant, staging: true), $destination)) {
                throw new RuntimeException('The progress photo derivative could not be published.');
            }
        }
    }

    public function purge(string $key, bool $stagingOnly = false): void
    {
        $disk = $this->disk();
        foreach (self::VARIANTS as $variant) {
            if (! $disk->delete($this->path($key, $variant, staging: true))
                || (! $stagingOnly && ! $disk->delete($this->path($key, $variant)))) {
                throw new RuntimeException('The progress photo derivative could not be removed.');
            }
        }
    }

    /** @param list<string> $keys */
    public function queuePurge(Connection $db, array $keys): void
    {
        $availableAt = now();
        $tasks = array_map(static function (string $key) use ($availableAt): array {
            if (! self::validKey($key)) {
                throw new RuntimeException('Invalid progress photo storage reference.');
            }

            return ['storage_key' => $key, 'kind' => 'purge', 'available_at' => $availableAt];
        }, $keys);
        foreach (array_chunk($tasks, 200) as $chunk) {
            $db->table(self::TASKS)->upsert($chunk, ['storage_key'], ['kind', 'available_at']);
        }
    }

    /** @return array{cleaned: int, deferred: int} */
    public function cleanDue(bool $purgeOnly = false): array
    {
        $result = ['cleaned' => 0, 'deferred' => 0];
        $tasks = DB::table(self::TASKS)->useWritePdo()->where('available_at', '<=', now())
            ->when($purgeOnly, fn ($query) => $query->where('kind', 'purge'))
            ->orderBy('available_at')->orderBy('id')->limit(100)->get();

        foreach ($tasks as $task) {
            $lock = null;
            try {
                $lock = $this->lockGeneration($task->storage_key);
                if ($lock === null) {
                    continue;
                }
                $current = DB::table(self::TASKS)->useWritePdo()->where('id', $task->id)->where('available_at', '<=', now())->first();
                if ($current === null) {
                    continue;
                }
                $referenced = ProgressPhoto::query()->useWritePdo()->where('storage_key', $current->storage_key)->exists();
                if ($referenced && $current->kind === 'purge') {
                    throw new RuntimeException('The progress photo still references this generation.');
                }
                $this->purge($current->storage_key, stagingOnly: $referenced);
                DB::table(self::TASKS)->where('id', $current->id)->delete();
                $result['cleaned']++;
            } catch (Throwable) {
                DB::table(self::TASKS)->where('id', $task->id)->update([
                    'attempts' => DB::raw('attempts + 1'),
                    'available_at' => now()->addMinutes(15),
                ]);
                $result['deferred']++;
            } finally {
                if (is_resource($lock)) {
                    fclose($lock);
                }
            }
        }

        return $result;
    }
}
