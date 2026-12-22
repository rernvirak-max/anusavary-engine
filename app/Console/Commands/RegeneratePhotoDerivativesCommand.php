<?php

namespace App\Console\Commands;

use App\Enums\ProcessingStatus;
use App\Models\Photo;
use App\Services\VariantProcessor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RegeneratePhotoDerivativesCommand extends Command
{
    protected $signature = 'photos:regenerate-derivatives {--uuid= : Only rebuild one photo} {--force : Rebuild even when files exist}';

    protected $description = 'Rebuild thumb and web derivatives for photos whose files are missing';

    public function handle(VariantProcessor $processor): int
    {
        $disk = Storage::disk((string) config('anusavary.variants_disk'));
        $query = Photo::query()->orderBy('id');

        if (filled($this->option('uuid'))) {
            $query->where('uuid', $this->option('uuid'));
        }

        $rebuilt = 0;
        $skipped = 0;
        $failed = 0;

        $query->each(function (Photo $photo) use ($processor, $disk, &$rebuilt, &$skipped, &$failed): void {
            $missing = blank($photo->thumb_path)
                || blank($photo->web_path)
                || ! $disk->exists((string) $photo->thumb_path)
                || ! $disk->exists((string) $photo->web_path);

            if (! $missing && ! $this->option('force')) {
                $skipped++;

                return;
            }

            try {
                $result = $processor->process($photo);

                $photo->forceFill([
                    'thumb_path' => $result['thumb_path'],
                    'web_path' => $result['web_path'],
                    'width' => $result['width'],
                    'height' => $result['height'],
                    'processing_status' => ProcessingStatus::Ready,
                    'processing_error' => null,
                ])->save();

                $rebuilt++;
                $this->line('Rebuilt '.$photo->uuid);
            } catch (Throwable $exception) {
                $photo->forceFill([
                    'processing_status' => ProcessingStatus::Failed,
                    'processing_error' => $exception->getMessage(),
                ])->save();

                $failed++;
                $this->error($photo->uuid.': '.$exception->getMessage());
            }
        });

        $this->info("Rebuilt {$rebuilt}, skipped {$skipped}, failed {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
