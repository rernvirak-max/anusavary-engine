<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

class ImageTypeDetector
{
    /**
     * @return array{mime: string, extension: string}|null
     */
    public function detect(UploadedFile $file): ?array
    {
        $path = $file->getRealPath();

        if ($path === false) {
            return null;
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        $header = fread($handle, 32) ?: '';
        fclose($handle);

        if ($this->isHeic($header)) {
            return ['mime' => 'image/heic', 'extension' => 'heic'];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path) ?: '';

        return match ($mime) {
            'image/jpeg' => ['mime' => 'image/jpeg', 'extension' => 'jpg'],
            'image/png' => ['mime' => 'image/png', 'extension' => 'png'],
            'image/webp' => ['mime' => 'image/webp', 'extension' => 'webp'],
            'image/tiff', 'image/tif' => ['mime' => 'image/tiff', 'extension' => 'tiff'],
            'image/heic', 'image/heif', 'image/x-heic' => ['mime' => 'image/heic', 'extension' => 'heic'],
            default => null,
        };
    }

    private function isHeic(string $header): bool
    {
        if (strlen($header) < 12 || substr($header, 4, 4) !== 'ftyp') {
            return false;
        }

        $brand = strtolower(substr($header, 8, 4));

        return in_array($brand, ['heic', 'heif', 'mif1', 'mif2', 'msf1', 'miaf', 'heix', 'hevc', 'hevx'], true);
    }
}
