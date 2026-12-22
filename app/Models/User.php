<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'role', 'privacy_notice_accepted_at', 'removed_at', 'last_seen_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'privacy_notice_accepted_at' => 'datetime',
            'removed_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class, 'owner_id');
    }

    public function albums(): HasMany
    {
        return $this->hasMany(Album::class, 'owner_id');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class, 'created_by');
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isMember(): bool
    {
        return $this->role === UserRole::Member;
    }

    public function isViewer(): bool
    {
        return $this->role === UserRole::Viewer;
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    public function isActive(): bool
    {
        return ! $this->isRemoved();
    }

    public function hasAcceptedPrivacyNotice(): bool
    {
        return $this->privacy_notice_accepted_at !== null;
    }
}
