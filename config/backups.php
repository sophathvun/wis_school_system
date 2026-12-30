<?php

return [
    'binary' => env('DB_DUMP_BINARY'),
    'timeout' => (int) env('DB_BACKUP_TIMEOUT', 1800),
    // Optional budget for this bucket, not an account-wide provider quota.
    'idrive_storage_limit_bytes' => env('IDRIVE_STORAGE_LIMIT_BYTES'),
    // Independent of the new-upload switch: existing cloud records still need backup.
    'idrive_student_documents_sync' => (bool) env('STORAGE_SYNC_IDRIVE_DOCUMENTS', false),
    'idrive_student_photos_sync' => (bool) env('STORAGE_SYNC_IDRIVE_PHOTOS', false),
    'idrive_student_photos_sync' => (bool) env('STORAGE_SYNC_IDRIVE_PHOTOS', false),
    // Relative to storage/app. Directory matches exclude their entire subtree.
    // Preserve uploaded public/private documents; omit generated reports and local QA tools.
    'storage_sync_exclude' => [
        '.gitignore', 'testing', 'report-pdf-temp', 'private/backup-downloads',
        'private/tmp', 'private/mpdf', 'private/npm-cache',
        'private/*-chrome*', 'private/*-qa*', 'private/*-pdf',
        'private/wmi-seat-check', 'private/wmi-ocr-tmp',
    ],
];
