<?php

use App\Http\Controllers\Api\GameCatalogController;
use App\Http\Controllers\Api\GameSaveController;
use App\Http\Controllers\Api\GameScoreController;
use App\Http\Controllers\Api\DeveloperGameController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;

// Public catalog & game details
Route::get('/games', [GameCatalogController::class, 'index']);
Route::get('/games/{slug}', [GameCatalogController::class, 'show']);
Route::get('/games/{slug}/leaderboard', [GameScoreController::class, 'leaderboard']);
Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:register');
Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');
Route::post('/auth/google', [AuthController::class, 'google'])->middleware('throttle:10,1');

// Authenticated player routes (Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/user', function (Request $request) {
        return $request->user();
    });
    Route::prefix('developer')->group(function () {
        Route::post('/games', [DeveloperGameController::class, 'store']);
        Route::get('/games', [DeveloperGameController::class, 'index']);
        Route::post('/games/{slug}/upload', [DeveloperGameController::class, 'uploadBundle']);
        Route::patch('/games/{slug}', [DeveloperGameController::class, 'update']);
    });

    // Score submission with rate limiter (10 per minute)
    Route::post('/games/{slug}/scores', [GameScoreController::class, 'submit'])
        ->middleware('throttle:10,1');

    // Cloud Saves
    Route::get('/games/{slug}/saves/{slot?}', [GameSaveController::class, 'show']);
    Route::post('/games/{slug}/saves', [GameSaveController::class, 'store'])
        ->middleware('throttle:20,1');
});
