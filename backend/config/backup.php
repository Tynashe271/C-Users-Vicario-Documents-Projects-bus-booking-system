<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Backup storage & retention
    |--------------------------------------------------------------------------
    |
    | 'disk' is resolved at runtime (not here) by each backup service, falling back to
    | filesystems.default when unset — a config file can't safely reference another config
    | file's values at load time, since load order between them isn't guaranteed.
    */
    'disk' => env('BACKUP_DISK'),

    // Local storage disks whose uploaded files (documents, photos) get copied into a backup —
    // see FileBackupService. Not 's3': files already stored there rely on S3's own durability.
    'source_disks' => ['local', 'public'],

    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),

    // Never prune below this many backups of a given type, no matter how old — a short outage in
    // the backup schedule itself shouldn't leave zero recoverable backups.
    'keep_minimum' => (int) env('BACKUP_KEEP_MINIMUM', 5),
];
