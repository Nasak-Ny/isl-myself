<?php

namespace App\Console\Commands;

use App\Support\AccountDeletionLedger;
use Illuminate\Console\Command;
use Throwable;

final class ExportDeletionLedger extends Command
{
    protected $signature = 'privacy:export-deletion-ledger {file : New protected destination for the encrypted manifest}';

    protected $description = 'Export committed deletion references for backup recovery';

    public function handle(AccountDeletionLedger $ledger): int
    {
        try {
            $capturedAt = $ledger->export((string) $this->argument('file'));
        } catch (Throwable) {
            $this->error('The deletion ledger export failed. Verify the source database and use a new protected destination.');

            return self::FAILURE;
        }

        $this->info('Deletion ledger captured at '.$capturedAt.'.');

        return self::SUCCESS;
    }
}
