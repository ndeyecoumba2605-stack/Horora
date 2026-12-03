<?php


use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\DisponibiliteController;
use App\Http\Controllers\Api\V1\SeanceController;
use App\Http\Controllers\Api\V1\SalleController;
use App\Http\Controllers\Api\V1\EquipementController;
use App\Http\Controllers\Api\V1\FiliereController;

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

    Route::prefix('v1')->middleware('auth:sanctum')->group(function(){
            Route::get('/salles', [SalleController::class, 'index']);
            Route::get('/salles/libres', [SalleController::class, 'Libles']);
            Route::post('/salles', [SalleController::class, 'store']);
            Route::get('/salles/{salle}', [SalleController::class, 'show']);
            Route::patch('/salles/{salle}', [SalleController::class, 'update']);
            Route::get('/salles/{salle}/historique', [SalleController::class, 'historique']);
            Route::put('/salles/{salle}/equipements', [SalleController::class, 'equipements']);
            Route::post('/salles/{salle}/desactiver', [SalleController::class, 'desactiver']);

    });

    Route::prefix('v1')->middleware('auth:sanctum')->group(function() {
        Route::get('/equipements', [EquipementController::class, 'index']);
        Route::post('/equipements', [EquipementController::class, 'store']);
    });

    Route::prefix('v1')->midlleware('auth:santum')->group(function(){
        Route::get('/filieres', [FiliereController::class, 'index']);
        Route::get('/filieres', [FiliereController::class, 'store']);
        Route::get('/filieres/{id}/modules', [FiliereController::class, 'modules']);
        Route::post('/filieres/{id}/modules', [FiliereController::class, 'ajouterModule']);
        Route::put('/filieres/{id}/labos', [FiliereController::class, 'autoriserLabos']);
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