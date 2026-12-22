<?php

namespace App\Support;

class UploadLimits
{
    /**
     * @return list<string>
     */
    public static function allowedExtensions(): array
    {
        return ['jpg', 'jpeg', 'png', 'heic', 'heif', 'tif', 'tiff', 'webp'];
    }

    /**
     * @return list<string>
     */
    public static function allowedMimeTypes(): array
    {
        return config('anusavary.allowed_mime_types', []);
    }

    public static function maxKilobytes(): int
    {
        return (int) config('anusavary.upload_max_kilobytes', 51200);
    }

    public static function maxBytes(): int
    {
        return self::maxKilobytes() * 1024;
    }

    public static function rejectionMessage(): string
    {
        $kilobytes = self::maxKilobytes();

        if ($kilobytes >= 1024 && $kilobytes % 1024 === 0) {
            $size = ($kilobytes / 1024).' MB';
        } elseif ($kilobytes >= 1024) {
            $size = rtrim(rtrim(number_format($kilobytes / 1024, 2, '.', ''), '0'), '.').' MB';
        } else {
            $size = $kilobytes.' KB';
        }

        return 'Allowed types: JPEG, PNG, HEIC, TIFF, WebP. Maximum size: '.$size.' per file.';
    }
}
