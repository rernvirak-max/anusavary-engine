<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Album;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class FamilyService
{
    public function changeRole(User $user, UserRole $role): User
    {
        $user->forceFill(['role' => $role])->save();

        return $user->fresh();
    }

    public function remove(User $user, User $admin): void
    {
        DB::transaction(function () use ($user, $admin): void {
            Photo::withTrashed()->where('owner_id', $user->id)->update(['owner_id' => $admin->id]);
            Album::query()->where('owner_id', $user->id)->update(['owner_id' => $admin->id]);

            DB::table('photo_user')->where('user_id', $user->id)->delete();
            DB::table('album_user')->where('user_id', $user->id)->delete();

            $user->forceFill(['removed_at' => now()])->save();
        });
    }
}
