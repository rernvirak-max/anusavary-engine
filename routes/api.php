<?php

use App\Http\Controllers\Api\AlbumController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\PhotoController;
use App\Http\Controllers\Api\PhotoFileController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::get('/photos', [PhotoController::class, 'index']);
    Route::post('/photos/bulk', [PhotoController::class, 'bulk']);
    Route::get('/photos/{photo}', [PhotoController::class, 'show']);
    Route::patch('/photos/{photo}', [PhotoController::class, 'update']);
    Route::delete('/photos/{photo}', [PhotoController::class, 'destroy']);
    Route::post('/photos/{photo}/processing/retry', [PhotoController::class, 'retry']);
    Route::get('/photos/{photo}/thumb', [PhotoFileController::class, 'thumb']);
    Route::get('/photos/{photo}/web', [PhotoFileController::class, 'web']);
    Route::get('/photos/{photo}/original', [PhotoFileController::class, 'original']);

    Route::get('/uploads/limits', [UploadController::class, 'limits']);
    Route::post('/upload-batches', [UploadController::class, 'storeBatch']);
    Route::post('/uploads', [UploadController::class, 'store']);

    Route::get('/albums', [AlbumController::class, 'index']);

    Route::get('/users', [UserController::class, 'index']);
    Route::get('/invitations', [InvitationController::class, 'index']);
    Route::post('/invitations', [InvitationController::class, 'store']);
    Route::get('/settings', [SettingsController::class, 'show']);
});
