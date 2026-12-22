<?php

namespace App\Http\Resources;

use App\Enums\DatePrecision;
use App\Enums\DateSource;
use App\Enums\ProcessingStatus;
use App\Models\Photo;
use App\Support\PhotoDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Photo
 */
class PhotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->processing_status instanceof ProcessingStatus
            ? $this->processing_status->value
            : $this->processing_status;
        $precision = $this->date_precision instanceof DatePrecision
            ? $this->date_precision->value
            : $this->date_precision;
        $source = $this->date_source instanceof DateSource
            ? $this->date_source->value
            : $this->date_source;
        $takenStart = $this->taken_start ? substr((string) $this->taken_start, 0, 10) : null;
        $takenEnd = $this->taken_end ? substr((string) $this->taken_end, 0, 10) : null;

        return [
            'id' => $this->uuid,
            'owner_id' => $this->owner_id,
            'visibility' => $this->visibility->value,
            'shared_user_ids' => $this->relationLoaded('sharedWith')
                ? $this->sharedWith->pluck('id')->values()
                : $this->sharedWith()->pluck('users.id')->values(),
            'hidden' => $this->hidden_at !== null,
            'removed_by_admin' => (bool) $this->removed_by_admin,
            'deleted_at' => $this->deleted_at,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'sha256' => $this->sha256,
            'caption' => $this->caption,
            'story' => $this->story,
            'caption_edited_by' => $this->caption_edited_by,
            'caption_edited_at' => $this->caption_edited_at,
            'taken_start' => $takenStart,
            'taken_end' => $takenEnd,
            'date_precision' => $precision,
            'date_approximate' => (bool) $this->date_approximate,
            'date_label' => PhotoDate::labelFor($precision, (bool) $this->date_approximate, $takenStart, $this->date_label),
            'date_source' => $source,
            'processing_status' => $status,
            'placeholder' => $status === ProcessingStatus::Failed->value,
            'import_defaults' => $this->import_defaults,
            'thumb_url' => url('/api/photos/'.$this->uuid.'/thumb'),
            'web_url' => url('/api/photos/'.$this->uuid.'/web'),
            'original_url' => url('/api/photos/'.$this->uuid.'/original'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
