<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class HeicConverter
{
    public function toJpeg(string $sourcePath, string $destinationPath): void
    {
        if ($this->convertWithImagick($sourcePath, $destinationPath)) {
            return;
        }

        if ($this->convertWithHeifConvert($sourcePath, $destinationPath)) {
            return;
        }

        throw new RuntimeException('HEIC conversion failed. Install Imagick with libheif, or heif-convert.');
    }

    private function convertWithImagick(string $sourcePath, string $destinationPath): bool
    {
        if (! extension_loaded('imagick')) {
            return false;
        }

        try {
            $image = new \Imagick($sourcePath);
            $image->setImageFormat('jpeg');
            $image->writeImage($destinationPath);
            $image->clear();

            return is_file($destinationPath) && filesize($destinationPath) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    private function convertWithHeifConvert(string $sourcePath, string $destinationPath): bool
    {
        $binary = trim((string) shell_exec('command -v heif-convert'));

        if ($binary === '') {
            return false;
        }

        $process = new Process([$binary, $sourcePath, $destinationPath]);
        $process->setTimeout(60);
        $process->run();

        return $process->isSuccessful() && is_file($destinationPath) && filesize($destinationPath) > 0;
    }
}
