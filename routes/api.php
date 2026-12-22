<?php

use App\Http\Controllers\Api\AlbumController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DownloadController;
use App\Http\Controllers\Api\FamilyController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\ModerationController;
use App\Http\Controllers\Api\PhotoController;
use App\Http\Controllers\Api\PhotoFileController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\SharingController;
use App\Http\Controllers\Api\TrashController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::get('/invitations/{token}', [InvitationController::class, 'showAccept']);
Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept']);

Route::middleware(['auth:sanctum', 'account.active'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/me/accept-privacy', [AuthController::class, 'acceptPrivacy']);

    Route::middleware('privacy.accepted')->group(function (): void {
        Route::get('/photos', [PhotoController::class, 'index']);
        Route::get('/timeline/summary', [PhotoController::class, 'timelineSummary']);
        Route::post('/downloads', [DownloadController::class, 'store']);
        Route::get('/downloads/{download}', [DownloadController::class, 'show']);
        Route::get('/downloads/{download}/file', [DownloadController::class, 'file'])
            ->middleware('signed')
            ->name('downloads.file');
        Route::post('/photos/bulk', [PhotoController::class, 'bulk']);
        Route::get('/photos/{photo}', [PhotoController::class, 'show']);
        Route::patch('/photos/{photo}', [PhotoController::class, 'update']);
        Route::delete('/photos/{photo}', [PhotoController::class, 'destroy']);
        Route::put('/photos/{photo}/sharing', [SharingController::class, 'photo']);
        Route::post('/photos/{photo}/processing/retry', [PhotoController::class, 'retry']);
        Route::get('/photos/{photo}/thumb', [PhotoFileController::class, 'thumb']);
        Route::get('/photos/{photo}/web', [PhotoFileController::class, 'web']);
        Route::get('/photos/{photo}/original', [PhotoFileController::class, 'original']);

        Route::get('/uploads/limits', [UploadController::class, 'limits']);
        Route::post('/upload-batches', [UploadController::class, 'storeBatch']);
        Route::post('/uploads', [UploadController::class, 'store']);

        Route::get('/albums', [AlbumController::class, 'index']);
        Route::post('/albums', [AlbumController::class, 'store']);
        Route::get('/albums/{album}', [AlbumController::class, 'show']);
        Route::patch('/albums/{album}', [AlbumController::class, 'update']);
        Route::delete('/albums/{album}', [AlbumController::class, 'destroy']);
        Route::put('/albums/{album}/sharing', [SharingController::class, 'album']);
        Route::post('/albums/{album}/photos', [AlbumController::class, 'addPhotos']);
        Route::delete('/albums/{album}/photos/{photo}', [AlbumController::class, 'removePhoto']);
        Route::put('/albums/{album}/members/{user}', [AlbumController::class, 'setMember']);
        Route::delete('/albums/{album}/members/{user}', [AlbumController::class, 'removeMember']);

        Route::get('/trash', [TrashController::class, 'index']);
        Route::post('/trash/{photo}/restore', [TrashController::class, 'restore']);
        Route::delete('/trash/{photo}', [TrashController::class, 'destroy']);

        Route::get('/users/search', [FamilyController::class, 'search']);
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/family', [FamilyController::class, 'index']);
        Route::patch('/users/{user}/role', [FamilyController::class, 'updateRole']);
        Route::delete('/users/{user}', [FamilyController::class, 'destroy']);
        Route::get('/invitations', [InvitationController::class, 'index']);
        Route::post('/invitations', [InvitationController::class, 'store']);
        Route::post('/invitations/{invitation}/revoke', [InvitationController::class, 'revoke']);
        Route::get('/settings', [SettingsController::class, 'show']);

        Route::get('/admin/photos', [ModerationController::class, 'index']);
        Route::post('/admin/photos/{photo}/hide', [ModerationController::class, 'hide']);
        Route::delete('/admin/photos/{photo}', [ModerationController::class, 'destroy']);
    });
});
