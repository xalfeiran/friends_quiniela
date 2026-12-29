<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DepositController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PickController;
use App\Http\Controllers\PoolController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

// Público
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('forgot-password', [PasswordController::class, 'forgot'])->middleware('throttle:password');
Route::post('reset-password', [PasswordController::class, 'reset'])->middleware('throttle:password');
Route::middleware('throttle:invitations')->group(function () {
    Route::get('invitations/{token}', [InvitationController::class, 'show']);
    Route::post('invitations/{token}/register', [InvitationController::class, 'register']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept']);

    // Participante
    Route::get('pools', [PoolController::class, 'index']);
    Route::get('pools/{pool}', [PoolController::class, 'show']);
    Route::get('pools/{pool}/home', [PoolController::class, 'home']);
    Route::get('pools/{pool}/games', [PickController::class, 'index']);
    Route::get('pools/{pool}/games/{game}/picks', [PickController::class, 'forGame']);
    Route::put('pools/{pool}/games/{game}/pick', [PickController::class, 'update']);
    Route::put('pools/{pool}/tiebreaker', [PickController::class, 'tiebreaker']);

    // Responsable (y administrador)
    Route::get('pools/{pool}/members', [PoolController::class, 'members']);
    Route::delete('pools/{pool}/members/{member}', [PoolController::class, 'removeMember']);
    Route::post('pools/{pool}/invite', [PoolController::class, 'renewInvite']);
    Route::post('pools/{pool}/members/{member}/deposits', [DepositController::class, 'store']);
    Route::delete('pools/{pool}/deposits/{deposit}', [DepositController::class, 'destroy']);

    // Administrador
    Route::middleware(EnsureAdmin::class)->prefix('admin')->group(function () {
        Route::get('pools', [Admin\PoolController::class, 'index']);
        Route::post('pools', [Admin\PoolController::class, 'store']);
        Route::delete('pools/{pool}', [Admin\PoolController::class, 'destroy']);
        Route::post('pools/{pool}/manager-invite', [Admin\PoolController::class, 'renewManagerInvite']);
        Route::get('games', [Admin\GameController::class, 'index']);
        Route::post('games', [Admin\GameController::class, 'store']);
        Route::post('games/sync', [Admin\GameController::class, 'sync']);
        Route::patch('games/{game}', [Admin\GameController::class, 'update']);
        Route::delete('games/{game}', [Admin\GameController::class, 'destroy']);
    });
});
