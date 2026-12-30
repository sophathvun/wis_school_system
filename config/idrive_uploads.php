<?php

return [
    // Compatibility setting only. There is no scheduled upload inventory job.
    // idrive:sync-uploads remains available for an explicit manual archive run.
    'enabled' => false,
    // Relative to storage/app: uploads and retained business files are included.
    // Runtime environments, locks, temporary exports and inspection tools stay local.
    'exclude' => [
        'public/.gitignore', 'private/.gitignore', 'private/tmp', 'private/mpdf',
        'private/backup-downloads', 'private/npm-cache', 'private/idrive-photo-bulk',
        'private/idrive-upload-sync', 'private/student-photo-ai/venv',
        'private/student-photo-ai/numba-cache', 'private/student-photo-ai/tmp',
        'private/backup-restore-check', 'private/wmi-ocr-tmp', 'private/wmi-template-inspection',
    ],
];
