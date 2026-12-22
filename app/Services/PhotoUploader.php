<?php

namespace App\Services;

use App\Enums\ProcessingStatus;
use App\Enums\Visibility;
use App\Jobs\ProcessPhoto;
use App\Models\Photo;
use App\Models\UploadBatch;
use App\Models\User;
use App\Support\ImageTypeDetector;
use App\Support\UploadLimits;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class PhotoUploader
{
    public function __construct(
        private ImageTypeDetector $detector,
        private OriginalStorage $originals,
        private BatchDefaultsApplicator $defaults,
    ) {}

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public function upload(User $user, UploadedFile $file, array $defaults = [], ?UploadBatch $batch = null): array
    {
        $originalName = $file->getClientOriginalName() ?: 'upload';

        if (! $file->isValid()) {
            return $this->rejected($originalName, 'The file failed to upload. Retry this file.');
        }

        if ($file->getSize() > UploadLimits::maxBytes()) {
            return $this->rejected($originalName, UploadLimits::rejectionMessage());
        }

        $type = $this->detector->detect($file);

        if ($type === null) {
            return $this->rejected($originalName, UploadLimits::rejectionMessage());
        }

        try {
            $stored = $this->originals->store($file, $type['extension']);
        } catch (Throwable $exception) {
            return $this->rejected($originalName, 'The original could not be stored. Retry this file.');
        }

        $existing = Photo::withTrashed()
            ->where('owner_id', $user->id)
            ->where('sha256', $stored['sha256'])
            ->first();

        if ($existing !== null) {
            $trashed = $existing->trashed();

            return [
                'status' => 'duplicate',
                'photo_id' => $existing->uuid,
                'message' => $trashed
                    ? 'This photo is already in your trash. Restore it to use it again.'
                    : 'This photo is already in your library.',
                'processing_status' => $existing->processing_status instanceof ProcessingStatus
                    ? $existing->processing_status->value
                    : $existing->processing_status,
                'original_name' => $originalName,
                'trashed' => $trashed,
                'restore' => $trashed,
            ];
        }

        $photo = DB::transaction(function () use ($user, $type, $stored, $originalName, $defaults, $batch) {
            $photo = Photo::query()->create([
                'owner_id' => $user->id,
                'uploaded_by' => $user->id,
                'upload_batch_id' => $batch?->id,
                'visibility' => Visibility::Private,
                'original_name' => $originalName,
                'disk' => $stored['disk'],
                'original_path' => $stored['path'],
                'mime_type' => $type['mime'],
                'size_bytes' => $stored['size'],
                'sha256' => $stored['sha256'],
                'processing_status' => ProcessingStatus::Pending,
            ]);

            $this->defaults->apply($photo, $user, $defaults);

            return $photo->fresh();
        });

        ProcessPhoto::dispatch($photo->id);

        $photo->refresh();

        if ($batch !== null) {
            $batch->increment('done');
        }

        return [
            'status' => 'created',
            'photo_id' => $photo->uuid,
            'message' => 'Photo stored.',
            'processing_status' => $photo->processing_status instanceof ProcessingStatus
                ? $photo->processing_status->value
                : $photo->processing_status,
            'original_name' => $originalName,
            'trashed' => false,
            'restore' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rejected(string $originalName, string $message): array
    {
        return [
            'status' => 'rejected',
            'photo_id' => null,
            'message' => $message,
            'processing_status' => null,
            'original_name' => $originalName,
            'trashed' => false,
            'restore' => false,
        ];
    }
}
