<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePrivacyNoticeAccepted
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->hasAcceptedPrivacyNotice()) {
            return response()->json([
                'message' => 'Accept the privacy notice before using the archive. The Admin can see and moderate all photos, including private ones.',
                'code' => 'privacy_notice_required',
            ], 409);
        }

        return $next($request);
    }
}
