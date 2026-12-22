<?php

$originalsDriver = env('ORIGINALS_DRIVER', 'local');
$variantsDriver = env('VARIANTS_DRIVER', 'local');
$exportsDriver = env('EXPORTS_DRIVER', 'local');
$backupDriver = env('BACKUP_DRIVER', 'local');

$s3 = static function (string $prefix): array {
    return [
        'driver' => 's3',
        'key' => env($prefix.'_ACCESS_KEY_ID', env('AWS_ACCESS_KEY_ID')),
        'secret' => env($prefix.'_SECRET_ACCESS_KEY', env('AWS_SECRET_ACCESS_KEY')),
        'region' => env($prefix.'_DEFAULT_REGION', env('AWS_DEFAULT_REGION', 'us-east-1')),
        'bucket' => env($prefix.'_BUCKET', env('AWS_BUCKET')),
        'url' => env($prefix.'_URL', env('AWS_URL')),
        'endpoint' => env($prefix.'_ENDPOINT', env('AWS_ENDPOINT')),
        'use_path_style_endpoint' => env($prefix.'_USE_PATH_STYLE_ENDPOINT', env('AWS_USE_PATH_STYLE_ENDPOINT', false)),
        'visibility' => 'private',
        'throw' => false,
        'report' => false,
    ];
};

$privateLocal = static function (string $root): array {
    return [
        'driver' => 'local',
        'root' => $root,
        'serve' => false,
        'visibility' => 'private',
        'throw' => false,
        'report' => false,
    ];
};

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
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

        'originals' => $originalsDriver === 's3'
            ? $s3('ORIGINALS')
            : $privateLocal(env('ORIGINALS_ROOT', storage_path('app/private/originals'))),

        'variants' => $variantsDriver === 's3'
            ? $s3('VARIANTS')
            : $privateLocal(env('VARIANTS_ROOT', storage_path('app/private/variants'))),

        'exports' => $exportsDriver === 's3'
            ? $s3('EXPORTS')
            : $privateLocal(env('EXPORTS_ROOT', storage_path('app/private/exports'))),

        'backup' => $backupDriver === 's3'
            ? $s3('BACKUP')
            : $privateLocal(env('BACKUP_ROOT', storage_path('app/private/backup'))),

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
