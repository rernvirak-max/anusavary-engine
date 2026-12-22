<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SettingsController extends Controller
{
    public function show(): JsonResponse
    {
        Gate::authorize('manage-settings');

        return response()->json([
            'data' => [
                'originals_disk' => config('anusavary.originals_disk'),
                'originals_driver' => config('filesystems.disks.'.config('anusavary.originals_disk').'.driver'),
                'variants_disk' => config('anusavary.variants_disk'),
                'queue_connection' => config('queue.default'),
                'viewers_can_download_originals' => (bool) config('anusavary.viewers_can_download_originals'),
            ],
        ]);
    }
}
