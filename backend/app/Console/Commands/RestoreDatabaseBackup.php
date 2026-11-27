<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The actual disaster-recovery procedure: overwrites every backed-up table's live data with a
 * chosen backup's contents. Deliberately: never scheduled, never exposed over HTTP, and refuses
 * to run without an explicit --force — an operator invokes this by hand during a real incident,
 * having already confirmed (via system:verify-backup or the admin backup listing) which backup
 * they mean to restore.
 */
#[Signature('system:restore-database {path : Storage path of the backup to restore, e.g. backups/database/2026-09-04_020000.enc} {--disk= : Disk the backup lives on, defaults to the configured backup disk} {--force : Required — this overwrites live data}')]
#[Description('Restore the database from a backup, overwriting live data (see DatabaseBackupService::restore)')]
class RestoreDatabaseBackup extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(DatabaseBackupService $backups): int
    {
        if (! $this->option('force')) {
            $this->error('Refusing to restore without --force: this OVERWRITES live data. Re-run with --force once you are certain.');

            return self::FAILURE;
        }
        $result = $backups->restore($this->argument('path'), $this->option('disk'));
        $this->info("Restored {$result['tables_restored']} table(s), {$result['row_count']} row(s).");

        return self::SUCCESS;
    }
}
