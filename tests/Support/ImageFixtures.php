<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;

class ImageFixtures
{
    public static function jpeg(string $name = 'scan.jpg', int $width = 80, int $height = 60, ?int $color = null): UploadedFile
    {
        $path = self::tempPath('jpg');
        self::writeJpeg($path, $width, $height, $color ?? 40);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public static function jpegWithExifDate(string $dateTimeOriginal, string $name = 'dated.jpg', int $seed = 80): UploadedFile
    {
        $path = self::tempPath('jpg');
        self::writeJpeg($path, 48, 32, $seed);
        $jpeg = (string) file_get_contents($path);
        file_put_contents($path, ExifJpeg::injectDateTimeOriginal($jpeg, $dateTimeOriginal));

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public static function jpegWithOrientation(string $name = 'oriented.jpg'): UploadedFile
    {
        $path = self::tempPath('jpg');
        self::writeJpeg($path, 40, 20, 90);
        $jpeg = (string) file_get_contents($path);
        file_put_contents($path, self::injectOrientation($jpeg, 6));

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public static function png(string $name = 'scan.png', int $width = 64, int $height = 48): UploadedFile
    {
        $path = self::tempPath('png');
        $image = imagecreatetruecolor($width, $height);
        $fill = imagecolorallocate($image, 20, 140, 80);
        imagefilledrectangle($image, 0, 0, $width, $height, $fill);
        imagepng($image, $path);
        imagedestroy($image);

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    public static function webp(string $name = 'scan.webp', int $width = 64, int $height = 48): UploadedFile
    {
        $path = self::tempPath('webp');
        $image = imagecreatetruecolor($width, $height);
        $fill = imagecolorallocate($image, 180, 80, 40);
        imagefilledrectangle($image, 0, 0, $width, $height, $fill);
        imagewebp($image, $path, 80);
        imagedestroy($image);

        return new UploadedFile($path, $name, 'image/webp', null, true);
    }

    public static function tiff(string $name = 'scan.tiff'): UploadedFile
    {
        $jpeg = self::jpeg('source.jpg', 48, 32, 70);
        $path = self::tempPath('tiff');
        $imagick = new \Imagick($jpeg->getRealPath());
        $imagick->setImageFormat('tiff');
        $imagick->writeImage($path);
        $imagick->clear();

        return new UploadedFile($path, $name, 'image/tiff', null, true);
    }

    public static function heic(string $name = 'phone.heic'): UploadedFile
    {
        $jpeg = self::jpeg('source.jpg', 48, 32, 71);
        $path = self::tempPath('heic');
        $command = sprintf(
            'heif-enc --uncompressed %s -o %s 2>/dev/null',
            escapeshellarg($jpeg->getRealPath()),
            escapeshellarg($path),
        );
        exec($command, $output, $code);

        if ($code !== 0 || ! is_file($path) || filesize($path) === 0) {
            $command = sprintf(
                'heif-enc %s -o %s 2>/dev/null',
                escapeshellarg($jpeg->getRealPath()),
                escapeshellarg($path),
            );
            exec($command, $output, $code);
        }

        if ($code !== 0 || ! is_file($path) || filesize($path) === 0) {
            throw new \RuntimeException('heif-enc could not create a HEIC fixture.');
        }

        return new UploadedFile($path, $name, 'image/heic', null, true);
    }

    public static function corruptHeic(string $name = 'broken.heic'): UploadedFile
    {
        $path = self::tempPath('heic');
        $header = pack('N', 24).'ftypheic'.pack('N', 0).'heicmif1';
        file_put_contents($path, $header.str_repeat("\0", 64));

        return new UploadedFile($path, $name, 'image/heic', null, true);
    }

    public static function textNamedAsJpeg(string $name = 'not-a-photo.jpg'): UploadedFile
    {
        $path = self::tempPath('jpg');
        file_put_contents($path, 'this is not an image');

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public static function largeJpeg(string $name = 'huge.jpg'): UploadedFile
    {
        return self::jpeg($name, 1200, 900, 12);
    }

    private static function writeJpeg(string $path, int $width, int $height, int $seed): void
    {
        $image = imagecreatetruecolor($width, $height);
        $fill = imagecolorallocate($image, $seed % 255, 90, 160);
        imagefilledrectangle($image, 0, 0, $width, $height, $fill);
        $mark = imagecolorallocate($image, 255, $seed % 255, $seed % 200);
        imagefilledrectangle($image, 0, 0, 3, 3, $mark);
        imagestring($image, 2, 4, 4, (string) $seed, $mark);
        imagejpeg($image, $path, 90);
        imagedestroy($image);
    }

    private static function injectOrientation(string $jpeg, int $orientation): string
    {
        $tiff = 'MM'
            ."\x00\x2A"
            ."\x00\x00\x00\x08"
            ."\x00\x01"
            ."\x01\x12"
            ."\x00\x03"
            ."\x00\x00\x00\x01"
            .pack('n', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";

        $payload = "Exif\x00\x00".$tiff;
        $app1 = "\xFF\xE1".pack('n', strlen($payload) + 2).$payload;

        return substr($jpeg, 0, 2).$app1.substr($jpeg, 2);
    }

    private static function tempPath(string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'anusavary-fix-');
        $target = $path.'.'.$extension;
        rename($path, $target);

        return $target;
    }
}
