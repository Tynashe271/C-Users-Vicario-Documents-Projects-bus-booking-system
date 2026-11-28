<?php

namespace App\Console\Commands;

use App\Services\FileBackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('system:backup-files')]
#[Description('Copy every file on the local storage disks to the backup disk (see FileBackupService)')]
class RunFileBackup extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(FileBackupService $backups): int
    {
        $result = $backups->run();
        $this->info("Backed up {$result['file_count']} file(s) ({$result['size_bytes']} bytes) to {$result['path']}.");

        return self::SUCCESS;
    }
}
