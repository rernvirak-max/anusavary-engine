<?php

namespace App\Http\Resources;

use App\Enums\ProcessingStatus;
use App\Models\Photo;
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

        return [
            'id' => $this->uuid,
            'owner_id' => $this->owner_id,
            'visibility' => $this->visibility->value,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'width' => $this->width,
            'height' => $this->height,
            'sha256' => $this->sha256,
            'caption' => $this->caption,
            'story' => $this->story,
            'taken_start' => $this->taken_start ? substr((string) $this->taken_start, 0, 10) : null,
            'taken_end' => $this->taken_end ? substr((string) $this->taken_end, 0, 10) : null,
            'date_precision' => $this->date_precision,
            'date_label' => $this->date_label,
            'date_source' => $this->date_source,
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
