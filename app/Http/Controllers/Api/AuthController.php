<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request): UserResource
    {
        $credentials = $request->safe()->only(['email', 'password']);

        if (! Auth::guard('web')->attempt($credentials, true)) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();

        if ($user->isRemoved()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'This account has been removed.');
        }

        $request->session()->regenerate();

        $user->forceFill(['last_seen_at' => now()])->saveQuietly();

        return new UserResource($user);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        $recaller = Auth::guard('web')->getRecallerName();

        Auth::guard('web')->logout();

        if ($user !== null) {
            $user->forceFill(['remember_token' => null])->save();
        }

        Cookie::queue(Cookie::forget($recaller));

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Signed out.']);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function acceptPrivacy(Request $request): UserResource
    {
        $user = $request->user();
        $user->forceFill(['privacy_notice_accepted_at' => now()])->save();

        return new UserResource($user->fresh());
    }
}
