<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Album;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AlbumController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Album::class);

        $albums = Album::query()
            ->visibleTo($request->user())
            ->orderBy('name')
            ->get(['id', 'owner_id', 'name', 'visibility']);

        return response()->json(['data' => $albums]);
    }
}
