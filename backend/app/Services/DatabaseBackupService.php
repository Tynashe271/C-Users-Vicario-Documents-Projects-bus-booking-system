<?php

namespace App\Services;

use App\Models\PlatformResource;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use JsonException;
use RuntimeException;
use Throwable;

/**
 * A portable, driver-agnostic logical backup: every table's rows, dumped via the query builder
 * (not a shelled-out pg_dump/mysqldump) so it runs identically regardless of the underlying DB
 * driver — Postgres in production, SQLite in tests — with nothing external to install. Encrypted
 * at rest with the app's own key (Crypt::encryptString), same trust boundary as every
 * encrypted:array column already in this app.
 */
class DatabaseBackupService
{
    /** Operational/regenerable tables that don't belong in a data backup. */
    private const EXCLUDED_TABLES = ['migrations', 'jobs', 'failed_jobs', 'job_batches', 'sessions', 'cache', 'cache_locks', 'password_reset_tokens'];

    /** @return array{path: string, disk: string, table_count: int, row_count: int} */
    public function run(): array
    {
        $tables = $this->backupableTables();
        $dump = [];
        $rowCount = 0;
        foreach ($tables as $table) {
            $rows = DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all();
            $dump[$table] = $rows;
            $rowCount += count($rows);
        }
        $payload = json_encode(['generated_at' => now()->toIso8601String(), 'tables' => $dump], JSON_THROW_ON_ERROR);
        $disk = $this->disk();
        $path = 'backups/database/'.now()->format('Y-m-d_His').'.enc';
        Storage::disk($disk)->put($path, Crypt::encryptString($payload));

        $result = ['path' => $path, 'disk' => $disk, 'table_count' => count($tables), 'row_count' => $rowCount];
        (new PlatformResource)->useModule('backup_runs')->fill([
            'code' => 'db-backup:'.now()->format('YmdHisu'), 'name' => 'Database backup', 'status' => 'completed',
            'data' => ['type' => 'database', ...$result, 'size_bytes' => Storage::disk($disk)->size($path)],
        ])->save();

        return $result;
    }

    /**
     * Non-destructive integrity check: the backup decrypts and parses as valid JSON with the
     * expected shape. This is "restoration testing" without the danger of an actual restore —
     * see restore() for the real (deliberately un-scheduled, CLI-only) thing.
     */
    public function verify(string $path, ?string $disk = null): bool
    {
        $disk ??= $this->disk();
        if (! Storage::disk($disk)->exists($path)) {
            return false;
        }
        try {
            $data = json_decode(Crypt::decryptString(Storage::disk($disk)->get($path)), true, flags: JSON_THROW_ON_ERROR);

            return is_array($data) && isset($data['tables']) && is_array($data['tables']);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Overwrites every backed-up table's live data with the backup's contents. This is the actual
     * disaster-recovery procedure — deliberately never scheduled and never exposed over HTTP;
     * see the system:restore-database command, which requires an explicit --force flag.
     *
     * @return array{tables_restored: int, row_count: int}
     */
    public function restore(string $path, ?string $disk = null): array
    {
        $disk ??= $this->disk();
        if (! Storage::disk($disk)->exists($path)) {
            throw new RuntimeException("Backup not found at '{$path}' on disk '{$disk}'.");
        }
        try {
            $data = json_decode(Crypt::decryptString(Storage::disk($disk)->get($path)), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException("Backup at '{$path}' is corrupt or was not encrypted with the current app key.", previous: $exception);
        }
        // Tables are deleted and reinserted in whatever order Schema::getTables() returned them at
        // backup time — not necessarily FK-dependency order — so constraint checking has to be
        // relaxed for the duration of the restore. SQLite's pragma can't be toggled inside an
        // active transaction, so it wraps the transaction rather than sitting inside it; Postgres's
        // equivalent (DEFERRED) is itself transactional, so it belongs inside.
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF');
        }
        $rowCount = 0;
        try {
            DB::transaction(function () use ($data, $driver, &$rowCount): void {
                if ($driver === 'pgsql') {
                    DB::statement('SET CONSTRAINTS ALL DEFERRED');
                }
                foreach ($data['tables'] as $table => $rows) {
                    if (in_array($table, self::EXCLUDED_TABLES, true) || ! Schema::hasTable($table)) {
                        continue;
                    }
                    DB::table($table)->delete();
                    foreach (array_chunk($rows, 500) as $chunk) {
                        if ($chunk !== []) {
                            DB::table($table)->insert($chunk);
                            $rowCount += count($chunk);
                        }
                    }
                }
            });
        } finally {
            if ($driver === 'sqlite') {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        }

        return ['tables_restored' => count($data['tables']), 'row_count' => $rowCount];
    }

    /** @return list<string> */
    private function backupableTables(): array
    {
        return collect(Schema::getTables())->pluck('name')->reject(fn (string $table): bool => in_array($table, self::EXCLUDED_TABLES, true))->values()->all();
    }

    private function disk(): string
    {
        return config('backup.disk') ?: config('filesystems.default');
    }
}
