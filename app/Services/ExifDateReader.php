<?php

namespace App\Services;

use App\Models\Photo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

class ExifDateReader
{
    public function read(Photo $photo): ?CarbonImmutable
    {
        $path = $this->localCopy($photo);

        try {
            $raw = $this->dateTimeOriginal($path);

            if ($raw === null) {
                return null;
            }

            $date = $this->parse($raw);

            if ($date === null || $date->year < 1850 || $date->isFuture()) {
                return null;
            }

            return $date;
        } finally {
            @unlink($path);
        }
    }

    private function dateTimeOriginal(string $path): ?string
    {
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($path, 'EXIF', true);

            if (is_array($exif)) {
                $value = $exif['EXIF']['DateTimeOriginal'] ?? $exif['DateTimeOriginal'] ?? null;

                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            }
        }

        if (extension_loaded('imagick')) {
            try {
                $image = new \Imagick($path);
                $value = $image->getImageProperty('exif:DateTimeOriginal');
                $image->clear();

                if (is_string($value) && trim($value) !== '') {
                    return trim($value);
                }
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    private function parse(string $value): ?CarbonImmutable
    {
        $normalized = str_replace(':', '-', substr($value, 0, 10)).substr($value, 10);

        try {
            return CarbonImmutable::parse($normalized)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function localCopy(Photo $photo): string
    {
        $bytes = Storage::disk($photo->disk)->get($photo->original_path);
        $tmp = tempnam(sys_get_temp_dir(), 'anusavary-exif-');
        $path = $tmp.'.'.(pathinfo($photo->original_path, PATHINFO_EXTENSION) ?: 'bin');
        rename($tmp, $path);
        file_put_contents($path, $bytes ?? '');

        return $path;
    }
}
