<?php

namespace App\Jobs;

use App\Enums\ProcessingStatus;
use App\Models\Photo;
use App\Services\VariantProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessPhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $photoId) {}

    public function handle(VariantProcessor $processor): void
    {
        $photo = Photo::query()->find($this->photoId);

        if ($photo === null) {
            return;
        }

        $photo->forceFill([
            'processing_status' => ProcessingStatus::Processing,
            'processing_error' => null,
        ])->save();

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
        } catch (Throwable $exception) {
            $photo->forceFill([
                'processing_status' => ProcessingStatus::Failed,
                'processing_error' => $exception->getMessage(),
            ])->save();
        }
    }
}
