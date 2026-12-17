<?php

namespace App\Http\Controllers;

use App\Actions\StoreProgressPhoto;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Support\ProgressPhotoFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use League\Flysystem\UnableToReadFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProgressPhotoController extends Controller
{
    private const PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'X-Content-Type-Options' => 'nosniff',
        'Cross-Origin-Resource-Policy' => 'same-origin',
    ];

    public function show(Request $request, string $photo, string $variant, ProgressPhotoFiles $files): Response|StreamedResponse
    {
        return $this->deliver($request, $photo, $variant, $files);
    }

    public function download(Request $request, string $photo, ProgressPhotoFiles $files): Response|StreamedResponse
    {
        return $this->deliver($request, $photo, 'image', $files, download: true);
    }

    private function deliver(Request $request, string $photo, string $variant, ProgressPhotoFiles $files, bool $download = false): Response|StreamedResponse
    {
        $owner = $request->user();
        abort_unless($owner instanceof User && $owner->can('viewAny', ProgressPhoto::class), 403);
        $record = $owner->progressPhotos()->useWritePdo()->find($photo);
        if ($record === null || $owner->cannot('view', $record) || ! ProgressPhotoFiles::validKey($record->storage_key)) {
            return response('', 404, self::PRIVATE_HEADERS);
        }

        try {
            $stream = $files->disk()->readStream($files->path($record->storage_key, $variant));
        } catch (UnableToReadFile) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        if (! is_resource($stream)) {
            return response('', 404, self::PRIVATE_HEADERS);
        }

        $send = static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        };
        $headers = self::PRIVATE_HEADERS + ['Content-Type' => 'image/jpeg'];
        if ($download) {
            $filename = 'progress-photo-'.$record->photo_date->toDateString().'-'.$record->id.'.jpg';

            return response()->streamDownload($send, $filename, $headers);
        }

        return response()->stream($send, 200, $headers + ['Content-Disposition' => 'inline']);
    }

    public function store(Request $request, StoreProgressPhoto $store): JsonResponse
    {
        $owner = $request->user();
        abort_unless($owner instanceof User, 403);
        Gate::forUser($owner)->authorize('create', ProgressPhoto::class);
        $photo = $store->store($owner, $request->only(['photo', 'photo_date', 'angle', 'notes', 'submission_token']));

        return response()->json(['id' => $photo->id], $photo->wasRecentlyCreated ? 201 : 200, self::PRIVATE_HEADERS);
    }
}
