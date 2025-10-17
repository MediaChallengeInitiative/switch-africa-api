<?php

use App\Http\Controllers\Api\V1\{
    AuthController,
    UserController,
    ContentController,
    CommunityController,
    NotificationController
};
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public routes
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    
    // Content public access
    Route::get('/content', [ContentController::class, 'index']);
    Route::get('/content/{content:slug}', [ContentController::class, 'show']);
    
    // Communities public access
    Route::get('/communities', [CommunityController::class, 'index']);
    Route::get('/communities/{community:slug}', [CommunityController::class, 'show']);

    // Protected routes
    Route::middleware(['auth:sanctum'])->group(function () {
        // Auth
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/user', [AuthController::class, 'user']);
        Route::get('/user', [AuthController::class, 'user']); // Alias for current user
        
        // Users
        Route::apiResource('users', UserController::class)->only(['show', 'update']);
        
        // Content management
        Route::apiResource('content', ContentController::class)->except(['index', 'show']);
        Route::post('/content/{content}/publish', [ContentController::class, 'publish']);
        
        // Community management
        Route::apiResource('communities', CommunityController::class)->except(['index', 'show']);
        Route::post('/communities/{community}/join', [CommunityController::class, 'join']);
        Route::post('/communities/{community}/leave', [CommunityController::class, 'leave']);
        
        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    });
});