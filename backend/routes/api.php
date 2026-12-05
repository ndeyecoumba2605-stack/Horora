<?php


use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\DisponibiliteController;
use App\Http\Controllers\Api\V1\SeanceController;
use App\Http\Controllers\Api\V1\SalleController;
use App\Http\Controllers\Api\V1\EquipementController;
use App\Http\Controllers\Api\V1\FiliereController;
use App\Http\Controllers\Api\V1\PeriodeCalendrierController;
use App\Http\Controllers\Api\V1\EmploiDuTempsController;
use App\Http\Controllers\Api\V1\EnseignantController;
use App\Http\Controllers\Api\V1\DemandeController;
use App\Http\Controllers\Api\V1\PropositionController;
use App\Http\Controllers\Api\V1\CalendrierController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\StatistiqueController;
use App\Http\Controllers\Api\V1\PromotionController;
use App\Http\Controllers\Api\V1\GroupeController;
use App\Http\Controllers\Api\V1\ModuleController;
use App\Http\Controllers\Api\V1\SalleOccupationController;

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
        Route::patch('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/statut', [UserController::class, 'toggleStatut']);
        Route::post('/users/{user}/desactiver', [UserController::class, 'desactiver']);
        Route::post('/users/{user}/role', [UserController::class, 'changerRole']);
        Route::put('/users/{user}/autorisations', [UserController::class, 'Authoriser']);
    });

    Route::middleware('auth:sanctum')->group(function(){
            Route::get('/salles', [SalleController::class, 'index']);
            Route::get('/salles/libres', [SalleController::class, 'Libles']);
            Route::post('/salles', [SalleController::class, 'store']);
            Route::get('/salles/{salle}', [SalleController::class, 'show']);
            Route::patch('/salles/{salle}', [SalleController::class, 'update']);
            Route::get('/salles/{salle}/historique', [SalleController::class, 'historique']);
            Route::put('/salles/{salle}/equipements', [SalleController::class, 'equipements']);
            Route::post('/salles/{salle}/desactiver', [SalleController::class, 'desactiver']);

    });

    Route::middleware('auth:sanctum')->group(function() {
        Route::get('/equipements', [EquipementController::class, 'index']);
        Route::post('/equipements', [EquipementController::class, 'store']);
    });

    Route::middleware('auth:santum')->group(function(){
        Route::get('/filieres', [FiliereController::class, 'index']);
        Route::post('/filieres', [FiliereController::class, 'store']);
        Route::get('/filieres/{id}/modules', [FiliereController::class, 'modules']);
        Route::post('/filieres/{id}/modules', [FiliereController::class, 'ajouterModule']);
        Route::put('/filieres/{id}/labos', [FiliereController::class, 'autoriserLabos']);
        Route::get('/filieres/{id}/promotions', [FiliereController::class, 'promotions']);
        Route::post('/filieres/{id}/promotions', [FiliereController::class, 'ajouterPromotion']);
    });

    Route::middleware('auth:santum')->group(function(){
        Route::get('/periodes-calendrier', [PeriodeCalendrierController::class, 'index']);
        Route::post('/periodes-calendrier', [PeriodeCalendrierController::class, 'store']);
        Route::delete('/periodes-calendrier/{id}', [PeriodeCalendrierController::class, 'destroy']);
    });

    Route::middleware('auth:santum')->group(function(){
        Route::get('/emplois-du-temps', [EmploiDuTempsController::class, 'index']);
        Route::post('/emplois-du-temps', [EmploiDuTempsController::class, 'store']);
        Route::get('/emplois-du-temps/{id}', [EmploiDuTempsController::class, 'show']);
        Route::post('/emplois-du-temps/{id}/publier', [EmploiDuTempsController::class, 'publier']);
        Route::post('/emplois-du-temps/{id}/seances', [EmploiDuTempsController::class, 'ajouterSeance']);
        Route::post('/emplois-du-temps/{id}/series', [EmploiDuTempsController::class, 'ajouterSerie']);
    });



    Route::middleware('role:ENSEIGNANT,RESPONSABLE_FILIERE, ADMINISTRATEUR')->group(function() {
            Route::get('/enseignants/{id}/disponibilites', [EnseignantController::class,'disponibilites']);
            Route::post('/enseignants/{id}/disponibilites', [EnseignantController::class, 'ajouterDisponibilite']);
            Route::delete('/disponibilites/{id}', [DisponibiliteController::class, 'destroy']);

            Route::get('/seances/{id}', [SeanceController::class, 'show']);
            Route::patch('/seances/{id}', [SeanceController::class, 'update']);
            Route::post('/seances/{id}/en-ligne', [SeanceController::class, 'passerEnLigne']);
            Route::post('/seances/{id}/annuler', [SeanceController::class, 'annuler']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/demandes', [DemandeController::class, 'store']);
        Route::get('/demandes', [DemandeController::class, 'index']);
        Route::post('/demandes/{id}/accepter', [DemandeController::class, 'accepter']);
        Route::post('/demandes/{id}/refuser', [DemandeController::class, 'refuser']);
    });
    // Gestion des propositions de créneaux
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/propositions', [PropositionController::class, 'index']);
        Route::post('/propositions', [PropositionController::class, 'store']);
        Route::post('/propositions/{id}/accepter', [PropositionController::class, 'accepter']);
        Route::post('/propositions/{id}/refuser', [PropositionController::class, 'refuser']);
        Route::post('/propositions/{id}/valider', [PropositionController::class, 'valider']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/calendrier/enseignants/{id}', [CalendrierController::class, 'enseignant']);
        Route::get('/calendrier/salles', [CalendrierController::class, 'salles']);
        Route::get('/calendrier/promotions/{id}', [CalendrierController::class, 'promotion']);
        Route::get('/calendrier/etudiants/{id}', [CalendrierController::class, 'etudiant']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{id}/lue', [NotificationController::class, 'marquerCommeLue']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/statistiques/occupation', [StatistiqueController::class, 'tauxOccupation']);
     });

    Route::middleware('auth:sanctum')->group(function () {
        Route::patch('/promotions/{id}', [PromotionController::class, 'update']);
        Route::get('/promotions/{id}/groupes', [PromotionController::class, 'groupes']);
        Route::post('/promotions/{id}/groupes', [PromotionController::class, 'ajouterGroupe']);
        Route::post('/promotions/{id}/groupes/repartition', [PromotionController::class, 'repartirGroupes']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::put('/groupes/{id}/etudiants', [GroupeController::class, 'affecterEtudiants']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::patch('/modules/{id}', [ModuleController::class, 'update']);
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/salles/occupation-temps-reel', [SalleOccupationController::class, 'index']);
    });
    