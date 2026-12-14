<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ModuleEnseignantController extends Controller
{
    private const TYPES = ['CM', 'TD', 'TP'];

    /** GET /modules/{id}/enseignants?type_seance=CM */
    public function index(Request $request, int $id)
    {
        $module = $this->moduleAutorise($request, $id);
        $filtre = $request->validate(['type_seance' => ['sometimes', Rule::in(self::TYPES)]]);

        return response()->json(['data' => $this->liste($module->id, $filtre['type_seance'] ?? null)]);
    }

    /** PUT /modules/{id}/enseignants : remplace la liste complète. */
    public function update(Request $request, int $id)
    {
        $module = $this->moduleAutorise($request, $id);

        $data = $request->validate([
            'enseignants' => ['present', 'array'],
            'enseignants.*.enseignant_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('utilisateur', 'id')->where('role', 'ENSEIGNANT')->where('actif', true),
            ],
            // Sans "types", l'enseignant est habilité en CM, TD et TP.
            'enseignants.*.types' => ['sometimes', 'array', 'min:1'],
            'enseignants.*.types.*' => [Rule::in(self::TYPES)],
        ]);

        $lignes = [];
        foreach ($data['enseignants'] as $enseignant) {
            foreach (array_unique($enseignant['types'] ?? self::TYPES) as $type) {
                $lignes[] = [
                    'enseignant_id' => (int) $enseignant['enseignant_id'],
                    'module_id' => $module->id,
                    'type_seance' => $type,
                ];
            }
        }

        DB::transaction(function () use ($module, $lignes): void {
            // Verrou : deux enregistrements simultanés ne se mélangent pas.
            Module::whereKey($module->id)->lockForUpdate()->first();
            DB::table('enseignant_module')->where('module_id', $module->id)->delete();
            DB::table('enseignant_module')->insert($lignes);
        });

        return response()->json(['data' => $this->liste($module->id)]);
    }

    private function moduleAutorise(Request $request, int $id): Module
    {
        $module = Module::with('filiere')->findOrFail($id);
        $user = $request->user();

        abort_unless(
            $user->role === 'ADMINISTRATEUR'
                || ($user->role === 'RESPONSABLE' && $module->filiere?->responsable_id == $user->id),
            403,
            'Vous n’êtes pas autorisé à gérer les enseignants de ce module.'
        );

        return $module;
    }

    private function liste(int $moduleId, ?string $type = null): array
    {
        return DB::table('enseignant_module as em')
            ->join('utilisateur as u', 'u.id', '=', 'em.enseignant_id')
            ->where('em.module_id', $moduleId)
            ->where('u.actif', true)
            ->orderBy('u.nom')->orderBy('u.prenom')->orderBy('u.id')
            ->get(['u.id', 'u.nom', 'u.prenom', 'u.email', 'em.type_seance'])
            ->groupBy('id')
            ->map(fn ($lignes) => [
                'id' => (int) $lignes[0]->id,
                'nom' => $lignes[0]->nom,
                'prenom' => $lignes[0]->prenom,
                'email' => $lignes[0]->email,
                'types' => array_values(array_intersect(self::TYPES, $lignes->pluck('type_seance')->all())),
            ])
            ->filter(fn (array $e) => $type === null || in_array($type, $e['types'], true))
            ->values()
            ->all();
    }
}
