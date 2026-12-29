<?php

return [
    // Only new uploads through StudentDocumentController use this pilot switch.
    'upload_disk' => env('STUDENT_DOCUMENT_STORAGE', 'public'),
    'cloud_layout' => env('STUDENT_DOCUMENT_CLOUD_LAYOUT', 'legacy'),
    'cloud_layout' => env('STUDENT_DOCUMENT_CLOUD_LAYOUT', 'legacy'),
];
