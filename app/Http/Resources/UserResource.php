<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'privacy_notice_accepted_at' => $this->privacy_notice_accepted_at,
            'privacy_accepted_at' => $this->privacy_notice_accepted_at,
            'privacy_notice_required' => $this->privacy_notice_accepted_at === null,
            'can' => [
                'upload' => Gate::forUser($this->resource)->allows('upload-photos'),
                'edit' => Gate::forUser($this->resource)->allows('edit-photos'),
                'delete' => Gate::forUser($this->resource)->allows('delete-photos'),
                'share' => Gate::forUser($this->resource)->allows('share'),
                'download' => Gate::forUser($this->resource)->allows('download-originals'),
                'manage_users' => Gate::forUser($this->resource)->allows('manage-users'),
                'manage_invites' => Gate::forUser($this->resource)->allows('manage-invites'),
                'manage_settings' => Gate::forUser($this->resource)->allows('manage-settings'),
                'moderate' => Gate::forUser($this->resource)->allows('moderate'),
            ],
        ];
    }
}
