<?php

namespace App\Console\Commands;

use App\Actions\DeleteAccount;
use App\Models\ProgressPhoto;
use App\Support\AccountDeletionLedger;
use App\Support\ProgressPhotoFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ReconcileAccountDeletions extends Command
{
    protected $signature = 'privacy:reconcile-deletions
        {file : Protected manifest from the authoritative deletion ledger}
        {--through= : Required deletion coverage as a UTC instant YYYY-MM-DDTHH:MM:SSZ}
        {--apply : Confirm that this database and private disk are isolated restore targets}';

    protected $description = 'Replay committed account and photo deletions on an isolated restore';

    public function handle(AccountDeletionLedger $ledger, DeleteAccount $accounts, ProgressPhotoFiles $files): int
    {
        if (! app()->environment('restore') || $this->option('apply') !== true) {
            $this->error('Deletion replay requires APP_ENV=restore and --apply on an isolated database and disk.');

            return self::INVALID;
        }

        try {
            $entries = $ledger->import((string) $this->argument('file'), (string) $this->option('through'));
        } catch (Throwable) {
            $this->error('The deletion ledger is unreadable, invalid, or does not cover the required recovery instant.');

            return self::FAILURE;
        }

        try {
            foreach ($entries as $entry) {
                DB::transaction(function () use ($entry, $ledger, $accounts, $files): void {
                    $db = DB::connection();
                    $ledger->record($db, $entry);
                    if ($entry['account_id'] !== null) {
                        $accounts->deleteRestoredAccount($entry['account_id'], $entry['reference']);

                        return;
                    }

                    ProgressPhoto::query()->where('storage_key', $entry['reference'])->delete();
                    $files->queuePurge($db, [$entry['reference']]);
                }, attempts: 3);
            }

            while (DB::table(ProgressPhotoFiles::TASKS)->useWritePdo()->where('kind', 'purge')->exists()) {
                $result = $files->cleanDue(purgeOnly: true);
                if ($result['cleaned'] === 0 || $result['deferred'] > 0) {
                    $this->error('Private file purges are still pending. Resolve storage issues and retry before reopening.');

                    return self::FAILURE;
                }
            }
        } catch (Throwable) {
            $this->error('Deletion replay stopped. Keep the restored installation isolated and retry after resolving the failure.');

            return self::FAILURE;
        }

        $this->info(sprintf('Reconciled %d deletion reference(s).', count($entries)));

        return self::SUCCESS;
    }
}
