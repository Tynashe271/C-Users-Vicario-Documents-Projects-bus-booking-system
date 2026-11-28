<?php

namespace App\Console\Commands;

use App\Models\PlatformResource;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * "Restoration testing" without the danger of a real restore: confirms the most recent database
 * backup actually decrypts and parses, so a corrupt or misconfigured backup is caught the day it
 * happens rather than the day someone needs it. Safe to schedule — see DatabaseBackupService for
 * the real (deliberately un-scheduled, CLI-only) restore.
 */
#[Signature('system:verify-backup')]
#[Description('Confirm the most recent database backup decrypts and parses cleanly')]
class VerifyLatestBackup extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(DatabaseBackupService $backups): int
    {
        $latest = (new PlatformResource)->useModule('backup_runs')->newQuery()
            ->where('status', 'completed')
            ->get()->filter(fn (PlatformResource $run): bool => data_get($run->data, 'type') === 'database')
            ->sortByDesc('created_at')->first();

        if (! $latest) {
            $this->warn('No database backup has been taken yet.');

            return self::FAILURE;
        }

        $ok = $backups->verify(data_get($latest->data, 'path'), data_get($latest->data, 'disk'));
        $latest->update(['data' => [...$latest->data, 'verified_at' => now()->toIso8601String(), 'verified_ok' => $ok]]);

        if (! $ok) {
            $this->error("Backup {$latest->code} failed verification.");

            return self::FAILURE;
        }
        $this->info("Backup {$latest->code} verified successfully.");

        return self::SUCCESS;
    }
}
