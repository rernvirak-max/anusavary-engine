<?php

namespace App\Services;

use App\Models\Photo;
use Illuminate\Support\Facades\Image;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class VariantProcessor
{
    public function __construct(private HeicConverter $heicConverter) {}

    /**
     * @return array{thumb_path: string, web_path: string, width: int, height: int}
     */
    public function process(Photo $photo): array
    {
        $source = $this->localCopy($photo);
        $working = $source;
        $converted = null;

        try {
            if ($this->needsHeicConversion($photo)) {
                $converted = $source.'.jpg';
                $this->heicConverter->toJpeg($source, $converted);
                $working = $converted;
            }

            $image = $this->read($working)->orient();
            $width = $image->width();
            $height = $image->height();

            $thumbPath = sprintf('variants/%s/thumb.webp', $photo->uuid);
            $webPath = sprintf('variants/%s/web.webp', $photo->uuid);

            $this->writeVariant($working, $thumbPath, (int) config('anusavary.thumb_max_edge', 400));
            $this->writeVariant($working, $webPath, (int) config('anusavary.web_max_edge', 2048));

            return [
                'thumb_path' => $thumbPath,
                'web_path' => $webPath,
                'width' => $width,
                'height' => $height,
            ];
        } finally {
            @unlink($source);

            if ($converted !== null) {
                @unlink($converted);
            }
        }
    }

    public function placeholder(): string
    {
        $image = imagecreatetruecolor(400, 400);
        $background = imagecolorallocate($image, 210, 210, 210);
        $ink = imagecolorallocate($image, 90, 90, 90);
        imagefilledrectangle($image, 0, 0, 400, 400, $background);
        imagestring($image, 5, 148, 190, 'No preview', $ink);

        ob_start();
        imagewebp($image, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function writeVariant(string $sourcePath, string $destination, int $maxEdge): void
    {
        $image = $this->read($sourcePath)->orient();
        $width = $image->width();
        $height = $image->height();

        if (max($width, $height) > $maxEdge) {
            $image = $width >= $height
                ? $image->scale(width: $maxEdge)
                : $image->scale(height: $maxEdge);
        }

        $bytes = $image->toWebp()->quality(82)->toBytes();
        $disk = Storage::disk((string) config('anusavary.variants_disk'));

        if (! $disk->put($destination, $bytes) || ! $disk->exists($destination)) {
            throw new RuntimeException('The '.$destination.' variant could not be stored.');
        }
    }

    private function read(string $path): \Illuminate\Image\Image
    {
        $image = Image::fromPath($path);

        if (extension_loaded('imagick')) {
            return $image->usingImagick();
        }

        return $image->usingGd();
    }

    private function localCopy(Photo $photo): string
    {
        $bytes = Storage::disk($photo->disk)->get($photo->original_path);

        if ($bytes === null) {
            throw new RuntimeException('The original file is missing.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'anusavary-orig-');

        if ($tmp === false) {
            throw new RuntimeException('Could not create a temporary file for processing.');
        }

        $extension = pathinfo($photo->original_path, PATHINFO_EXTENSION) ?: 'bin';
        $path = $tmp.'.'.$extension;
        rename($tmp, $path);
        file_put_contents($path, $bytes);

        return $path;
    }

    private function needsHeicConversion(Photo $photo): bool
    {
        return in_array($photo->mime_type, ['image/heic', 'image/heif'], true);
    }
}
