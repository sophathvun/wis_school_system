<?php

return [
    'binary' => env('DB_DUMP_BINARY'),
    'timeout' => (int) env('DB_BACKUP_TIMEOUT', 1800),
];
