<?php

namespace App\Http\Controllers\Api;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class InvitationController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('manage-invites');

        return response()->json([
            'data' => Invitation::query()->latest()->get()->map(fn (Invitation $invite) => $this->payload($invite)),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage-invites');

        $validated = $request->validate([
            'role' => ['sometimes', Rule::in(['member', 'viewer'])],
        ]);

        $token = Str::random(48);

        $invitation = Invitation::query()->create([
            'token_hash' => hash('sha256', $token),
            'role' => $validated['role'] ?? UserRole::Member->value,
            'created_by' => $request->user()->id,
            'expires_at' => now()->addDays(7),
        ]);

        return response()->json([
            'data' => array_merge($this->payload($invitation), [
                'token' => $token,
                'accept_path' => '/api/invitations/'.$token.'/accept',
            ]),
        ], 201);
    }

    public function revoke(Invitation $invitation): JsonResponse
    {
        Gate::authorize('manage-invites');

        $invitation->forceFill(['revoked_at' => now()])->save();

        return response()->json(['data' => $this->payload($invitation->fresh())]);
    }

    public function showAccept(string $token): JsonResponse
    {
        $invitation = $this->findByToken($token);

        if ($invitation === null || ! $invitation->isPending()) {
            return response()->json([
                'message' => 'This invite link is expired, revoked, or already used. Ask the Admin for a new one.',
                'code' => 'invite_invalid',
            ], 410);
        }

        return response()->json([
            'data' => [
                'role' => $invitation->role->value,
                'expires_at' => $invitation->expires_at,
            ],
        ]);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $invitation = $this->findByToken($token);

        if ($invitation === null || ! $invitation->isPending()) {
            return response()->json([
                'message' => 'This invite link is expired, revoked, or already used. Ask the Admin for a new one.',
                'code' => 'invite_invalid',
            ], 410);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $invitation->role,
            'privacy_notice_accepted_at' => null,
        ]);

        $invitation->forceFill(['accepted_at' => now()])->save();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(200);
    }

    private function findByToken(string $token): ?Invitation
    {
        return Invitation::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Invitation $invitation): array
    {
        $status = 'pending';

        if ($invitation->accepted_at !== null) {
            $status = 'accepted';
        } elseif ($invitation->revoked_at !== null) {
            $status = 'revoked';
        } elseif ($invitation->expires_at->isPast()) {
            $status = 'expired';
        }

        return [
            'id' => $invitation->id,
            'role' => $invitation->role->value,
            'status' => $status,
            'expires_at' => $invitation->expires_at,
            'accepted_at' => $invitation->accepted_at,
            'revoked_at' => $invitation->revoked_at,
            'created_at' => $invitation->created_at,
        ];
    }
}
