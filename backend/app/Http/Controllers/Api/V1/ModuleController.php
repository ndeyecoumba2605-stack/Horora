<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Support\Api\ModulePayload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ModuleController extends Controller
{
    /**
     * Modifier un module.
     *
     * PATCH /modules/{id}
     *
     * ADMINISTRATEUR
     * RESPONSABLE (ses filières)
     */
    public function update(Request $request, int $id)
    {
        $module = Module::with('filiere')->find($id);

        if (!$module) {
            return response()->json([
                'message' => 'Module introuvable.'
            ], 404);
        }

        $user = $request->user();

        // Vérification des autorisations.
        $estAutorise = $user->role === 'ADMINISTRATEUR';

        if ($user->role === 'RESPONSABLE') {
            $estAutorise =
                $module->filiere &&
                $module->filiere->responsable_id == $user->id;
        }

        if (!$estAutorise) {
            return response()->json([
                'message' => 'Vous n\'êtes pas autorisé à modifier ce module.'
            ], 403);
        }

        // Validation des données.
        $validated = $request->validate([
            'intitule' => [
                'sometimes',
                'required',
                'string',
                'max:200',
            ],

            'volume_cm' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'volume_td' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'volume_tp' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'duree_seance' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],
        ]);

        [$module, $estPlanifie] = DB::transaction(function () use ($module, $validated) {
            $module = Module::whereKey($module->id)->lockForUpdate()->firstOrFail();
            $volumesFinals = [
                'volume_cm' => $validated['volume_cm'] ?? $module->volume_cm,
                'volume_td' => $validated['volume_td'] ?? $module->volume_td,
                'volume_tp' => $validated['volume_tp'] ?? $module->volume_tp,
            ];
            if (array_sum($volumesFinals) <= 0) {
                throw ValidationException::withMessages([
                    'volume_cm' => ['La somme des volumes horaires doit être supérieure à zéro.'],
                ]);
            }
            $volumesGroupes = DB::table('module_groupe_volume')
                ->where('module_id', $module->id)
                ->get(['groupe_id', 'volume_cm', 'volume_td', 'volume_tp']);
            foreach ($volumesGroupes as $volumeGroupe) {
                foreach ($volumesFinals as $champ => $volumeReference) {
                    if ($volumeGroupe->{$champ} > $volumeReference) {
                        throw ValidationException::withMessages([
                            $champ => ['Le volume de référence ne peut pas être inférieur au quota attribué à un groupe.'],
                        ]);
                    }
                }
            }

            $promotionsPlanifiees = DB::table('occupation')
                ->where('module_id', $module->id)
                ->where('type', 'SEANCE')
                ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->whereNotNull('promotion_id')
                ->distinct()
                ->pluck('promotion_id');

            foreach ($promotionsPlanifiees as $promotionId) {
                $heuresPlanifiees = ModulePayload::hoursScheduled($module, (int) $promotionId);
                foreach (['cm' => 'volume_cm', 'td' => 'volume_td', 'tp' => 'volume_tp'] as $type => $champ) {
                    if ($heuresPlanifiees[$type] > $volumesFinals[$champ]) {
                        throw ValidationException::withMessages([
                            $champ => ["Le volume ne peut pas être inférieur aux heures déjà planifiées pour la promotion {$promotionId}."],
                        ]);
                    }
                }
            }

            $estPlanifie = DB::table('occupation')
                ->where('module_id', $module->id)
                ->where('type', 'SEANCE')
                ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->exists();

            $module->update($validated);

            return [$module->fresh(), $estPlanifie];
        });

        $avertissement = $estPlanifie
            ? 'Attention : ce module possède déjà des séances planifiées. Vérifiez les emplois du temps concernés.'
            : null;

        return response()->json(ModulePayload::withWarning($module, $avertissement), 200);
    }
}