<?php

namespace App\Services;

use App\Models\PlatformResource;
use Illuminate\Support\Facades\Storage;

/**
 * Copies every file on the app's local storage disks ('local', 'public' — see
 * config('backup.source_disks')) into a timestamped prefix on the backup disk. Files already on
 * 's3' aren't included here: they already rely on S3's own durability, which is a separate,
 * infrastructure-level guarantee this app doesn't need to duplicate.
 */
class FileBackupService
{
    /** @return array{path: string, disk: string, file_count: int, size_bytes: int} */
    public function run(): array
    {
        $backupDisk = config('backup.disk') ?: config('filesystems.default');
        $timestamp = now()->format('Y-m-d_His');
        $destinationPrefix = "backups/files/{$timestamp}";
        $fileCount = 0;
        $totalBytes = 0;

        foreach (config('backup.source_disks', []) as $sourceDisk) {
            foreach (Storage::disk($sourceDisk)->allFiles() as $file) {
                if (str_starts_with($file, 'backups/')) {
                    continue; // never back up a disk's own previous backups onto itself
                }
                $size = Storage::disk($sourceDisk)->size($file);
                Storage::disk($backupDisk)->put("{$destinationPrefix}/{$sourceDisk}/{$file}", Storage::disk($sourceDisk)->get($file));
                $fileCount++;
                $totalBytes += $size;
            }
        }

        $result = ['path' => $destinationPrefix, 'disk' => $backupDisk, 'file_count' => $fileCount, 'size_bytes' => $totalBytes];
        (new PlatformResource)->useModule('backup_runs')->fill([
            'code' => 'file-backup:'.now()->format('YmdHisu'), 'name' => 'File backup', 'status' => 'completed',
            'data' => ['type' => 'files', ...$result],
        ])->save();

        return $result;
    }
}
