<?php

namespace App\Services;

use App\Models\ModerationLog;
use App\Models\Photo;
use App\Models\User;

class ModerationLogger
{
    public function record(User $admin, string $action, Photo $photo): void
    {
        ModerationLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'subject_type' => Photo::class,
            'subject_id' => $photo->id,
        ]);
    }
}
