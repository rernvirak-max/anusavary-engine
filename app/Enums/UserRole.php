<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    public function canUpload(): bool
    {
        return $this === self::Admin || $this === self::Member;
    }

    public function canManageArchive(): bool
    {
        return $this === self::Admin;
    }
}
