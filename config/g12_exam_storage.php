<?php

return [
    // Enable only after the general upload sync has verified the existing files.
    'cloud_serve' => (bool) env('G12_EXAM_DOCUMENT_CLOUD_SERVE', false),
];
