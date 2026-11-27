<?php

namespace App\Console\Commands;

use App\Services\BackupRetentionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('system:prune-backups')]
#[Description('Delete backups past the retention window, never below the configured minimum (see BackupRetentionService)')]
class PruneBackups extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(BackupRetentionService $retention): int
    {
        $pruned = $retention->prune();
        foreach ($pruned as $type => $count) {
            $this->info("Pruned {$count} old {$type} backup(s).");
        }

        return self::SUCCESS;
    }
}
