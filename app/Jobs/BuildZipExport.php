<?php

namespace App\Jobs;

use App\Models\DownloadExport;
use App\Models\Photo;
use App\Support\PhotoVisibility;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BuildZipExport implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $exportId) {}

    public function handle(): void
    {
        $export = DownloadExport::query()->with('user')->find($this->exportId);

        if ($export === null || $export->user === null) {
            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'anusavary-zip-');
        $zipPath = $tmp.'.zip';
        @unlink($tmp);

        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $export->forceFill(['status' => 'failed', 'error' => 'Could not create ZIP.'])->save();

            return;
        }

        $included = 0;
        $skipped = 0;
        $usedNames = [];

        foreach ($export->photo_ids as $uuid) {
            try {
                $photo = PhotoVisibility::findVisibleOrFail($export->user, (string) $uuid);
            } catch (\Throwable) {
                $skipped++;

                continue;
            }

            if (! $export->user->can('download', $photo)) {
                $skipped++;

                continue;
            }

            $bytes = Storage::disk($photo->disk)->get($photo->original_path);

            if ($bytes === null) {
                $skipped++;

                continue;
            }

            $name = $this->uniqueName($photo, $usedNames);
            $zip->addFromString($name, $bytes);
            $included++;
        }

        $zip->close();

        $path = 'exports/'.$export->uuid.'.zip';
        Storage::disk((string) config('anusavary.exports_disk'))->put($path, (string) file_get_contents($zipPath));
        @unlink($zipPath);

        $export->forceFill([
            'status' => 'ready',
            'photo_count' => $included,
            'skipped_count' => $skipped,
            'path' => $path,
            'expires_at' => now()->addDay(),
            'error' => null,
        ])->save();
    }

    /**
     * @param  array<string, true>  $usedNames
     */
    private function uniqueName(Photo $photo, array &$usedNames): string
    {
        $name = $photo->original_name ?: $photo->uuid;
        $candidate = $name;
        $i = 1;

        while (isset($usedNames[$candidate])) {
            $candidate = pathinfo($name, PATHINFO_FILENAME).'-'.$i.'.'.pathinfo($name, PATHINFO_EXTENSION);
            $i++;
        }

        $usedNames[$candidate] = true;

        return $candidate;
    }
}
