<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class InvitationController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('manage-invites');

        $invitations = Invitation::query()
            ->latest()
            ->get(['id', 'role', 'created_by', 'expires_at', 'accepted_at', 'revoked_at', 'created_at']);

        return response()->json(['data' => $invitations]);
    }

    public function store(): JsonResponse
    {
        Gate::authorize('manage-invites');

        return response()->json([
            'message' => 'Invite creation is scheduled for slice S6.',
        ], 501);
    }
}
