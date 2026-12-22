<?php

namespace App\Jobs;

use App\Enums\DateSource;
use App\Enums\ProcessingStatus;
use App\Models\Photo;
use App\Services\ExifDateReader;
use App\Services\VariantProcessor;
use App\Support\PhotoDate;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $photoId) {}

    public function handle(VariantProcessor $processor, ExifDateReader $exifDates): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        $photo->forceFill([
            'processing_status' => ProcessingStatus::Processing,
            'processing_error' => null,
        ])->save();

        $this->applyExifDate($photo, $exifDates);

        try {
            $result = $processor->process($photo);
            $variants = Storage::disk((string) config('anusavary.variants_disk'));

            if (! $variants->exists($result['thumb_path']) || ! $variants->exists($result['web_path'])) {
                throw new RuntimeException('Derivative files were not written.');
            }

            $photo->forceFill([
                'thumb_path' => $result['thumb_path'],
                'web_path' => $result['web_path'],
                'width' => $result['width'],
                'height' => $result['height'],
                'processing_status' => ProcessingStatus::Ready,
                'processing_error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $photo->forceFill([
                'processing_status' => ProcessingStatus::Failed,
                'processing_error' => $exception->getMessage(),
            ])->save();
        }
    }

    private function applyExifDate(Photo $photo, ExifDateReader $exifDates): void
    {
        if ($photo->date_source === DateSource::Manual) {
            return;
        }

        $date = $exifDates->read($photo);

        if ($date === null) {
            $photo->forceFill(PhotoDate::unknown())->save();

            return;
        }

        $photo->forceFill(PhotoDate::fromExifDay($date))->save();
    }
}
