<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\QueryException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Non authentifié.',
                    'code' => 'NON_AUTHENTIFIE',
                ], 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Action non autorisée.',
                    'code' => 'ACCES_REFUSE',
                ], 403);
            }
        });

        $exceptions->render(function (NotFoundHttpException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Ressource ou route introuvable.',
                    'code' => 'INTROUVABLE',
                ], 404);
            }
        });

        $exceptions->render(function (ValidationException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Données invalides.',
                    'code' => 'VALIDATION_ECHOUEE',
                    'erreurs' => $e->errors(),
                ], 422);
            }
        });

        $exceptions->render(function (QueryException $e, $request) {
            $sqlState = $e->errorInfo[0] ?? $e->getCode();

            if ($sqlState === '23P01' && ($request->is('api/*') || $request->expectsJson())) {
                $constraint = $e->errorInfo[2] ?? '';
                $type = match (true) {
                    str_contains($constraint, 'occupation_salle_sans_chevauchement') => 'SALLE',
                    str_contains($constraint, 'occupation_enseignant_sans_chevauchement') => 'ENSEIGNANT_OCCUPE',
                    str_contains($constraint, 'occupation_tp_meme_module_sans_chevauchement') => 'TP_MEME_MODULE',
                    default => null,
                };

                if ($type === null) {
                    return null;
                }

                return response()->json([
                    'message' => 'Cette opération entre en conflit avec une occupation existante.',
                    'code' => 'CONFLIT',
                    'conflits' => [[
                        'type' => $type,
                        'message' => 'La plage horaire chevauche une occupation existante.',
                    ]],
                ], 409);
            }

            if ($sqlState === '23514' && ($request->is('api/*') || $request->expectsJson())) {
                $detail = $e->errorInfo[2] ?? '';
                $message = match (true) {
                    str_contains($detail, 'Volume horaire') => 'Le volume horaire prévu pour ce module serait dépassé.',
                    str_contains($detail, 'Type de salle') => 'Le type de salle n’est pas compatible avec la séance.',
                    str_contains($detail, 'occupation_en_ligne_ck') => 'Une séance en ligne ne peut pas être associée à une salle.',
                    str_contains($detail, 'occupation_tp_presentiel_ck') => 'Une séance de TP ne peut pas être organisée en ligne.',
                    str_contains($detail, 'seance_groupe_ck') => 'Le groupe sélectionné n’est pas compatible avec cette séance de TP.',
                    default => 'L’opération viole une contrainte de cohérence du schéma PostgreSQL.',
                };

                return response()->json([
                    'message' => $message,
                    'code' => 'VALIDATION_ECHOUEE',
                    'erreurs' => [
                        'base' => [$message],
                    ],
                ], 422);
            }
        });
    })->create();
