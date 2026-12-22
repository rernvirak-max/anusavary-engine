<?php

namespace Tests\Support;

class ExifJpeg
{
    public static function injectDateTimeOriginal(string $jpeg, string $dateTimeOriginal): string
    {
        $date = $dateTimeOriginal."\0";
        $tiff = self::tiffWithDateTimeOriginal($date);
        $payload = "Exif\x00\x00".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private static function tiffWithDateTimeOriginal(string $date): string
    {
        $header = "II*\x00"."\x08\x00\x00\x00";
        $ifd0 = pack('v', 1)
            .pack('v', 0x8769).pack('v', 4).pack('V', 1).pack('V', 26)
            .pack('V', 0);
        $exifIfdOffset = 26;
        $dateOffset = $exifIfdOffset + 2 + 12 + 4;
        $exifIfd = pack('v', 1)
            .pack('v', 0x9003).pack('v', 2).pack('V', strlen($date)).pack('V', $dateOffset)
            .pack('V', 0);

        return $header.$ifd0.$exifIfd.$date;
    }
}
