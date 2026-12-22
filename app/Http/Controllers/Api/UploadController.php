<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class UploadController extends Controller
{
    public function store(): JsonResponse
    {
        Gate::authorize('upload-photos');

        return response()->json([
            'message' => 'Photo upload is scheduled for slice S2.',
        ], 501);
    }
}
