<?php

return [
    // Copy changed WIS student portraits to IDrive; local delivery remains intact.
    'cloud_copy' => (bool) env('STUDENT_PHOTO_CLOUD_COPY', false),
    'cloud_serve' => (bool) env('STUDENT_PHOTO_CLOUD_SERVE', false),
    'cloud_serve' => (bool) env('STUDENT_PHOTO_CLOUD_SERVE', false),
    // Copy changed WIS student portraits to IDrive; local delivery remains intact.
    'cloud_copy' => (bool) env('STUDENT_PHOTO_CLOUD_COPY', false),
    // Install once with: python scripts/student-photo-ai/setup.py
    'python' => env('STUDENT_PHOTO_PYTHON') ?: storage_path('app/private/student-photo-ai/venv/'.(PHP_OS_FAMILY === 'Windows' ? 'Scripts/python.exe' : 'bin/python')),
    'model' => storage_path('app/private/student-photo-ai/modnet.onnx'),
];
