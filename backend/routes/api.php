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
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/statut', [UserController::class, 'toggleStatut']);
        Route::post('/users/{user}/desactiver', [UserController::class, 'desactiver']);
        Route::post('/users/{user}/role', [UserController::class, 'changerRole']);
        Route::put('/users/{user}/autorisations', [UserController::class, 'Authoriser']);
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