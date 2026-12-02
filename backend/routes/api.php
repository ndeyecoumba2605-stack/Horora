<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\DisponibiliteController;
use App\Http\Controllers\Api\V1\SeanceController;

    Route::post('auth/login', [AuthController::class, 'login']);
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('auth/me', [AuthController::class, 'me']);
    });

    Route::middleware('role:ADMINISTRATEUR')->group(function () {
        Route::apiResource('users', UserController::class);
    });

    Route::middleware('auth:sanctum')->group(function() {
        Route::get('/user', [UserController::class, 'index']);
        Route::post('/user', [UserController::class, 'store']);
        Route::get('/user/{id}', [UserController::class, 'show']);
        Route::put('/user/{id}', [UserController::class, 'update']);
        Route::delete('/user/{id}', [UserController::class, 'destroy']);
        Route::patch('/user/{id}', [UserController::class, 'update']);
        Route::patch('/user/{id}/statut', [UserController::class, 'toggleStatut']);
    });

Route::middleware('role:ENSEIGNANT,RESPONSABLE_FILIERE, ADMINISTRATEUR')->group(function() {
        Route::get('/disponibilites', [DisponibiliteController::class, 'index']);
        Route::post('/disponibilites', [DisponibiliteController::class, 'store']);
        Route::delete('/disponibilites/{id}', [DisponibiliteController::class, 'destroy']);

        Route::get('/seances', [SeanceController::class, 'index']);
        Route::post('/seances', [SeanceController::class, 'store']);
        Route::patch('/seances/{id}', [SeanceController::class, 'update']);
        Route::patch('/seances/{id}/verrouiller', [SeanceController::class, 'toggleVerrouillage']);
        Route::delete('/seances/{id}', [SeanceController::class, 'destroy']);
    });