<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        // Isolated trial connection; does not replace public/local upload disks.
        'idrive_test' => [
            'driver' => 's3',
            'key' => env('IDRIVE_ACCESS_KEY_ID'),
            'secret' => env('IDRIVE_SECRET_ACCESS_KEY'),
            'region' => env('IDRIVE_DEFAULT_REGION', 'ap-southeast-1'),
            'bucket' => env('IDRIVE_BUCKET', 'wis-sis-storage-test'),
            'endpoint' => env('IDRIVE_ENDPOINT', 'https://s3.ap-southeast-1.idrivee2.com'),
            'use_path_style_endpoint' => true,
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
            'http' => ['connect_timeout' => 10, 'timeout' => 60],
        ],

        // Private Student Documents pilot; shares credentials, not the trial-object prefix.
        'idrive_documents' => [
            'driver' => 's3',
            'key' => env('IDRIVE_ACCESS_KEY_ID'),
            'secret' => env('IDRIVE_SECRET_ACCESS_KEY'),
            'region' => env('IDRIVE_DEFAULT_REGION', 'ap-southeast-1'),
            'bucket' => env('IDRIVE_BUCKET', 'wis-sis-storage-test'),
            'endpoint' => env('IDRIVE_ENDPOINT', 'https://s3.ap-southeast-1.idrivee2.com'),
            'visibility' => 'private',
            'use_path_style_endpoint' => true,
            'throw' => true,
            'report' => false,
            'http' => ['connect_timeout' => 5, 'timeout' => 30],
        ],

        // Private Student Documents pilot; shares credentials, not the trial-object prefix.
        'idrive_documents' => [
            'driver' => 's3',
            'key' => env('IDRIVE_ACCESS_KEY_ID'),
            'secret' => env('IDRIVE_SECRET_ACCESS_KEY'),
            'region' => env('IDRIVE_DEFAULT_REGION', 'ap-southeast-1'),
            'bucket' => env('IDRIVE_BUCKET', 'wis-sis-storage-test'),
            'endpoint' => env('IDRIVE_ENDPOINT', 'https://s3.ap-southeast-1.idrivee2.com'),
            'visibility' => 'private',
            'use_path_style_endpoint' => true,
            'throw' => true,
            'report' => false,
            'http' => ['connect_timeout' => 5, 'timeout' => 30],
        ],

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
