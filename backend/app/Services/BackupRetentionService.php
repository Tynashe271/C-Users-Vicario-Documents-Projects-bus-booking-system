<?php

namespace App\Services;

use App\Models\PlatformResource;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes backup files past config('backup.retention_days'), per type (database/files) — but
 * never below config('backup.keep_minimum'), regardless of age, so a gap in the backup schedule
 * itself can never leave zero recoverable backups.
 */
class BackupRetentionService
{
    /** @return array<string, int> number of backups pruned, keyed by type */
    public function prune(): array
    {
        $retentionCutoff = now()->subDays(config('backup.retention_days'));
        $keepMinimum = config('backup.keep_minimum');
        $pruned = [];

        foreach (['database', 'files'] as $type) {
            $runs = (new PlatformResource)->useModule('backup_runs')->newQuery()->where('status', 'completed')
                ->get()->filter(fn (PlatformResource $run): bool => data_get($run->data, 'type') === $type)->sortByDesc('created_at')->values();
            $candidates = $runs->slice($keepMinimum)->filter(fn (PlatformResource $run): bool => $run->created_at->lt($retentionCutoff));
            foreach ($candidates as $run) {
                $path = data_get($run->data, 'path');
                $disk = data_get($run->data, 'disk');
                if ($path && $disk) {
                    $type === 'files' ? Storage::disk($disk)->deleteDirectory($path) : Storage::disk($disk)->delete($path);
                }
                $run->update(['status' => 'pruned']);
            }
            $pruned[$type] = $candidates->count();
        }

        return $pruned;
    }
}
