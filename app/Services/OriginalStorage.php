<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class OriginalStorage
{
    /**
     * Store the untouched upload on the private originals disk.
     * One file is kept per SHA-256; later records reuse the same path.
     *
     * @return array{disk: string, path: string, sha256: string, size: int}
     */
    public function store(UploadedFile $file, string $extension): array
    {
        $diskName = (string) config('anusavary.originals_disk');
        $disk = Storage::disk($diskName);
        $realPath = $file->getRealPath();

        if ($realPath === false) {
            throw new RuntimeException('The uploaded file could not be read.');
        }

        $uploadHash = hash_file('sha256', $realPath);

        if ($uploadHash === false) {
            throw new RuntimeException('The uploaded file could not be hashed.');
        }

        $path = sprintf('originals/%s/%s.%s', substr($uploadHash, 0, 2), $uploadHash, $extension);

        if (! $disk->exists($path)) {
            $stream = fopen($realPath, 'rb');

            if ($stream === false) {
                throw new RuntimeException('The uploaded file could not be opened.');
            }

            $disk->writeStream($path, $stream);

            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $stored = $disk->get($path);

        if ($stored === null) {
            throw new RuntimeException('The original could not be read back after storage.');
        }

        $storedHash = hash('sha256', $stored);

        if (! hash_equals($uploadHash, $storedHash)) {
            throw new RuntimeException('Stored original hash does not match the uploaded file.');
        }

        return [
            'disk' => $diskName,
            'path' => $path,
            'sha256' => $uploadHash,
            'size' => strlen($stored),
        ];
    }
}
