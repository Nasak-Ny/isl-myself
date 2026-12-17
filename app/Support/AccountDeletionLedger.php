<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * @phpstan-type Deletion array{kind: 'account'|'progress_photo', account_id: int|null, reference: string, deleted_at: string}
 */
final class AccountDeletionLedger
{
    public const TABLE = 'account_data_deletions';

    public const UTC_FORMAT = 'Y-m-d\TH:i:s\Z';

    public static function accountReference(User $user): string
    {
        // Pre-existing accounts keep the same identity when an older backup is migrated again.
        return hash('sha256', $user->deletion_identity ?? 'legacy:'.$user->id.':'.$user->getRawOriginal('created_at'));
    }

    public function recordAccount(Connection $db, User $user): void
    {
        $this->record($db, [
            'kind' => 'account', 'account_id' => $user->id, 'reference' => self::accountReference($user),
            'deleted_at' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    /** @param list<string> $keys */
    public function recordPhotos(Connection $db, array $keys): void
    {
        $deletedAt = now()->format('Y-m-d H:i:s');
        $entries = array_map(static fn (string $key): array => [
            'kind' => 'progress_photo', 'account_id' => null, 'reference' => $key, 'deleted_at' => $deletedAt,
        ], $keys);
        foreach (array_chunk($entries, 200) as $chunk) {
            $db->table(self::TABLE)->upsert($chunk, ['kind', 'reference'], ['reference']);
        }
    }

    /** @param Deletion $entry */
    public function record(Connection $db, array $entry): void
    {
        $db->table(self::TABLE)->upsert([$entry], ['kind', 'reference'], ['reference']);
    }

    public function export(string $path): string
    {
        $capturedAt = now()->utc()->format(self::UTC_FORMAT);
        $entries = DB::table(self::TABLE)->useWritePdo()->orderBy('id')
            ->get(['kind', 'account_id', 'reference', 'deleted_at'])->all();
        $payload = Crypt::encryptString(json_encode([
            'format' => 'isl-myself-deletions-v1', 'captured_at' => $capturedAt, 'entries' => $entries,
        ], JSON_THROW_ON_ERROR));

        $stream = @fopen($path, 'xb');
        if ($stream === false) {
            throw new RuntimeException('The deletion ledger destination could not be created.');
        }
        try {
            if (fwrite($stream, $payload) !== strlen($payload) || ! fsync($stream)) {
                throw new RuntimeException('The deletion ledger export could not be completed.');
            }
        } finally {
            fclose($stream);
        }

        return $capturedAt;
    }

    /** @return list<Deletion> */
    public function import(string $path, string $requiredThrough): array
    {
        $payload = is_file($path) ? @file_get_contents($path) : false;
        if ($payload === false) {
            throw new RuntimeException('The protected deletion ledger could not be read.');
        }
        $manifest = json_decode(Crypt::decryptString($payload), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new RuntimeException('The deletion ledger format is invalid.');
        }

        $data = Validator::make(array_replace($manifest, ['required_through' => $requiredThrough]), [
            'format' => ['required', Rule::in(['isl-myself-deletions-v1'])],
            'captured_at' => ['required', 'date_format:'.self::UTC_FORMAT, 'after_or_equal:required_through'],
            'required_through' => ['required', 'date_format:'.self::UTC_FORMAT],
            'entries' => ['present', 'array', 'list'],
            'entries.*' => ['required', 'array:kind,account_id,reference,deleted_at'],
            'entries.*.kind' => ['required', Rule::in(['account', 'progress_photo'])],
            'entries.*.account_id' => ['present', 'nullable', 'integer', 'min:1', 'required_if:entries.*.kind,account'],
            'entries.*.reference' => ['required', 'string', 'regex:/\A(?:[a-f0-9]{32}|[a-f0-9]{64})\z/'],
            'entries.*.deleted_at' => ['required', 'date_format:Y-m-d H:i:s'],
        ])->validate();

        $entries = [];
        foreach ($data['entries'] as $entry) {
            $photo = $entry['kind'] === 'progress_photo';
            $reference = $entry['reference'];
            $deletedAt = $entry['deleted_at'];
            if (! is_string($reference) || ! is_string($deletedAt)
                || ($photo ? ($entry['account_id'] !== null || ! ProgressPhotoFiles::validKey($reference)) : strlen($reference) !== 64)) {
                throw new RuntimeException('A deletion ledger reference is invalid.');
            }

            $entries[] = [
                'kind' => $photo ? 'progress_photo' : 'account',
                'account_id' => $photo ? null : (int) $entry['account_id'],
                'reference' => $reference, 'deleted_at' => $deletedAt,
            ];
        }

        return $entries;
    }
}
