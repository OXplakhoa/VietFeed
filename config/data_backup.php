<?php

return [
    'disk' => env('DATA_BACKUP_DISK', 'backups'),
    'max_retained' => max(1, (int) env('DATA_BACKUP_MAX_RETAINED', 10)),
    'lock_ttl_seconds' => max(30, (int) env('DATA_BACKUP_LOCK_TTL', 600)),
];
