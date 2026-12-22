<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use App\Services\FamilyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class FamilyController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('manage-users');

        $members = User::query()
            ->whereNull('removed_at')
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'privacy_notice_accepted_at' => $user->privacy_notice_accepted_at,
            ]);

        $invites = Invitation::query()->latest()->get()->map(function (Invitation $invite) {
            $status = 'pending';
            if ($invite->accepted_at !== null) {
                $status = 'accepted';
            } elseif ($invite->revoked_at !== null) {
                $status = 'revoked';
            } elseif ($invite->expires_at->isPast()) {
                $status = 'expired';
            }

            return [
                'id' => $invite->id,
                'role' => $invite->role->value,
                'status' => $status,
                'expires_at' => $invite->expires_at,
            ];
        });

        return response()->json([
            'data' => [
                'members' => $members,
                'invitations' => $invites,
            ],
        ]);
    }

    public function updateRole(Request $request, User $user, FamilyService $family): JsonResponse
    {
        Gate::authorize('manage-users');

        $validated = $request->validate([
            'role' => ['required', Rule::in(['admin', 'member', 'viewer'])],
        ]);

        $updated = $family->changeRole($user, UserRole::from($validated['role']));

        return response()->json([
            'data' => [
                'id' => $updated->id,
                'role' => $updated->role->value,
            ],
        ]);
    }

    public function destroy(Request $request, User $user, FamilyService $family): JsonResponse
    {
        Gate::authorize('manage-users');

        abort_if($user->isAdmin(), 422, 'The Admin account cannot be removed.');

        $family->remove($user, $request->user());

        return response()->json(['message' => 'Member removed. Their photos and albums now belong to the Admin.']);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'string', 'max:255'],
        ]);

        $query = User::query()->whereNull('removed_at')->orderBy('name');

        if (! empty($validated['q'])) {
            $term = '%'.$validated['q'].'%';
            $query->where(function ($inner) use ($term): void {
                $inner->where('name', 'like', $term)->orWhere('email', 'like', $term);
            });
        }

        return response()->json([
            'data' => $query->limit(20)->get()->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'role' => $user->role->value,
            ]),
        ]);
    }
}
