<?php

namespace App\Console\Commands;

use App\Services\DatabaseBackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('system:backup-database')]
#[Description('Take an encrypted logical backup of every table (see DatabaseBackupService)')]
class RunDatabaseBackup extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(DatabaseBackupService $backups): int
    {
        $result = $backups->run();
        $this->info("Backed up {$result['table_count']} table(s), {$result['row_count']} row(s) to {$result['path']}.");

        return self::SUCCESS;
    }
}
