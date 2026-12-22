<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Archive disks
    |--------------------------------------------------------------------------
    |
    | Originals stay on a private disk. Switch ORIGINALS_DRIVER to s3 to use
    | MinIO or another S3-compatible store. Variants and exports stay private.
    |
    */

    'originals_disk' => env('ORIGINALS_DISK', 'originals'),
    'variants_disk' => env('VARIANTS_DISK', 'variants'),
    'exports_disk' => env('EXPORTS_DISK', 'exports'),
    'backup_disk' => env('BACKUP_DISK', 'backup'),

    /*
    |--------------------------------------------------------------------------
    | Access
    |--------------------------------------------------------------------------
    |
    | Viewers can view thumb/web. Original downloads are off unless
    | VIEWERS_CAN_DOWNLOAD_ORIGINALS=true.
    |
    */

    'viewers_can_download_originals' => env('VIEWERS_CAN_DOWNLOAD_ORIGINALS', false),

    'trash_retention_days' => (int) env('TRASH_RETENTION_DAYS', 30),

    'upload_max_kilobytes' => (int) env('UPLOAD_MAX_KILOBYTES', 51200),

    'thumb_max_edge' => (int) env('THUMB_MAX_EDGE', 400),

    'web_max_edge' => (int) env('WEB_MAX_EDGE', 2048),

    'allowed_mime_types' => [
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/tiff',
        'image/tif',
        'image/heic',
        'image/heif',
        'image/x-heic',
    ],

];
