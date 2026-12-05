<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

        // Vérifier si le module possède déjà des séances planifiées.
        $estPlanifie = DB::table('occupation')
            ->where('module_id', $module->id)
            ->where('type', 'SEANCE')
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->exists();

        $module->update($validated);

        return response()->json([
            'message' => 'Module modifié avec succès.',
            'avertissement' => $estPlanifie
                ? 'Attention : ce module possède déjà des séances planifiées. Vérifiez les emplois du temps concernés.'
                : null,
            'module' => $module->fresh()
        ], 200);
    }
}