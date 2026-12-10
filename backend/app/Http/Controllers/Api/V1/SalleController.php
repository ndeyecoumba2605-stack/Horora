<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use App\Models\Salle;
use App\Models\Equipement;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalleController extends Controller
{
     private function verifierAdministrateur(Request $request): void
    {
        abort_unless(
            $request->user() &&
            $request->user()->role === 'ADMINISTRATEUR',
            403,
            'Accès réservé aux administrateurs.'
        );
    }

    public function index(Request $request)
    {
        abort_unless(
            in_array($request->user()->role, [
                'ADMINISTRATEUR',
                'RESPONSABLE',
                'ENSEIGNANT',
                'ETUDIANT',
            ], true),
            403,
            'Accès interdit.'
        );

        $filters = $request->validate([
            'type' => ['sometimes', Rule::in(['SALLE', 'AMPHI', 'LABO'])],
            'capacite_min' => ['sometimes', 'integer', 'min:1'],
            'accessible_pmr' => ['sometimes', 'boolean'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $query = Salle::with('equipements');

        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['capacite_min'])) {
            $query->where('capacite', '>=', $filters['capacite_min']);
        }

        if (array_key_exists('accessible_pmr', $filters)) {
            $query->where('accessible_pmr', $filters['accessible_pmr']);
        }

        if (array_key_exists('actif', $filters)) {
            $query->where('actif', $filters['actif']);
        }

        return response()->json(
            $query->orderBy('numero')->get(),
            200
        );
    }

    public function store(Request $request): JsonResponse
    {
        $this->verifierAdministrateur($request);

        $data = $request->validate([
            'numero' => 'required|string|max:30|unique:salle,numero',

            'type' => [
                'required',
                Rule::in(['SALLE', 'AMPHI', 'LABO']),
            ],

            'capacite' => 'required|integer|min:1',
            'batiment' => 'nullable|string|max:60',
            'etage' => 'nullable|integer',
            'indication_acces' => 'nullable|string|max:255',
            'accessible_pmr' => 'sometimes|boolean',
        ]);

        $salle = Salle::create($data);

        $salle->load('equipements');

        return response()->json($salle, 201);
    }

    public function show(Request $request, Salle $salle): JsonResponse
    {
        abort_unless(
            in_array($request->user()->role, [
                'ADMINISTRATEUR',
                'RESPONSABLE',
                'ENSEIGNANT',
                'ETUDIANT',
            ], true),
            403,
            'Accès interdit.'
        );

        $salle->load('equipements');

        return response()->json($salle, 200);
    }

    public function update(Request $request, Salle $salle): JsonResponse
    {
        $this->verifierAdministrateur($request);

        $data = $request->validate([
            'numero' => [
                'sometimes',
                'required',
                'string',
                'max:30',
                Rule::unique('salle', 'numero')->ignore($salle->id),
            ],

            'type' => [
                'sometimes',
                'required',
                Rule::in(['SALLE', 'AMPHI', 'LABO']),
            ],

            'capacite' => 'sometimes|required|integer|min:1',
            'batiment' => 'nullable|string|max:60',
            'etage' => 'nullable|integer',
            'indication_acces' => 'nullable|string|max:255',
            'accessible_pmr' => 'sometimes|boolean',
        ]);

        $salle->update($data);

        $salle->load('equipements');

        return response()->json($salle, 200);
    }

    public function desactiver(Request $request, Salle $salle): JsonResponse
    {
        $this->verifierAdministrateur($request);

        DB::transaction(function () use ($salle) {

            $salle->update([
                'actif' => false,
            ]);

            DB::table('occupation')
                ->where('salle_id', $salle->id)
                ->where('debut', '>=', now())
                ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->update([
                    'statut' => 'ANNULEE',
                ]);
        });

        $salle->load('equipements');

        return response()->json($salle, 200);
    }

    public function equipements(Request $request, Salle $salle): JsonResponse
    {
        $this->verifierAdministrateur($request);

        $data = $request->validate([
            'equipement_ids' => 'required|array',
            'equipement_ids.*' => 'required|integer|distinct|exists:equipement,id',
        ]);

        $salle->equipements()->sync($data['equipement_ids']);

        $salle->load('equipements');

        return response()->json($salle, 200);
    }

    public function libres(Request $request): JsonResponse
    {
        abort_unless(
            in_array($request->user()->role, ['ADMINISTRATEUR', 'RESPONSABLE'], true),
            403,
            'Accès interdit.'
        );

        $data = $request->validate([
            'debut' => 'required|date',
            'fin' => 'required|date|after:debut',
            'effectif' => 'nullable|integer|min:1',
            'type' => [
                'nullable',
                Rule::in(['SALLE', 'AMPHI', 'LABO']),
            ],
            'type_seance' => ['nullable', Rule::in(['CM', 'TD', 'TP'])],
            'filiere_id' => ['required_with:type_seance', 'integer', 'exists:filiere,id'],
            'promotion_id' => ['required_with:groupe_ids', 'integer', 'exists:promotion,id'],
            'module_id' => ['required_with:groupe_ids', 'integer', 'exists:module,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
            'accessible_pmr' => 'nullable|boolean',
        ]);

        if (
            isset($data['filiere_id'])
            && $request->user()->role === 'RESPONSABLE'
            && !DB::table('filiere')
                ->where('id', $data['filiere_id'])
                ->where('responsable_id', $request->user()->id)
                ->exists()
        ) {
            abort(403, 'Vous ne gérez pas cette filière.');
        }

        $query = Salle::with('equipements')
            ->where('actif', true);

        if (isset($data['type_seance'])) {
            $typesCompatibles = $data['type_seance'] === 'TP'
                ? ['LABO']
                : ['SALLE', 'AMPHI', 'LABO'];
            $query->whereIn('type', $typesCompatibles);

            if (isset($data['filiere_id'])) {
                $query->where(function ($rooms) use ($data) {
                    $rooms->where('type', '<>', 'LABO')
                        ->orWhereExists(function ($access) use ($data) {
                            $access->select(DB::raw(1))
                                ->from('acces_labo')
                                ->whereColumn('acces_labo.salle_id', 'salle.id')
                                ->where('acces_labo.filiere_id', $data['filiere_id']);
                        });
                });
            }
        }

        if (!empty($data['groupe_ids'])) {
            $promotion = DB::table('promotion')
                ->where('id', $data['promotion_id'])
                ->where('filiere_id', $data['filiere_id'])
                ->first();
            $module = DB::table('module')
                ->where('id', $data['module_id'])
                ->where('filiere_id', $data['filiere_id'])
                ->first();
            if (!$promotion || !$module) {
                return response()->json(['message' => 'La promotion ou le module ne correspond pas à cette filière.'], 422);
            }

            $groupesValides = DB::table('groupe')
                ->whereIn('id', $data['groupe_ids'])
                ->where('promotion_id', $promotion->id)
                ->when(
                    $promotion->groupes_tp_fixes,
                    fn ($groups) => $groups->whereNull('module_id'),
                    fn ($groups) => $groups->where('module_id', $module->id)
                )
                ->count();
            if ($groupesValides !== count($data['groupe_ids'])) {
                return response()->json(['message' => 'Un ou plusieurs groupes ne correspondent pas à cette promotion ou à ce module.'], 422);
            }

            $effectifGroupes = DB::table('etudiant_groupe')
                ->whereIn('groupe_id', $data['groupe_ids'])
                ->distinct()
                ->count('utilisateur_id');
            if ($effectifGroupes > 0) {
                $query->where('capacite', '>=', $effectifGroupes);
            }
        } elseif (isset($data['effectif'])) {
            $query->where('capacite', '>=', $data['effectif']);
        }

        if (isset($data['type'])) {
            $query->where('type', $data['type']);
        }

        if (isset($data['accessible_pmr'])) {
            $query->where(
                'accessible_pmr',
                $data['accessible_pmr']
            );
        }

        $query->whereNotExists(function ($subquery) use ($data) {

            $subquery->select(DB::raw(1))
                ->from('occupation')
                ->whereColumn('occupation.salle_id', 'salle.id')
                ->whereIn('occupation.statut', ['EN_ATTENTE', 'CONFIRMEE'])
                ->where('occupation.debut', '<', $data['fin'])
                ->where('occupation.fin', '>', $data['debut']);
        });

        return response()->json(
            $query->orderBy('capacite')->get(),
            200
        );
    }

    public function historique(Request $request, Salle $salle): JsonResponse
    {
        abort_unless(
            $request->user() &&
            $request->user()->role === 'SCOLARITE',
            403,
            'Accès réservé au service de scolarité.'
        );

        $data = $request->validate([
            'debut' => 'required|date',
            'fin' => 'required|date|after:debut',
        ]);

        $occupations = DB::table('occupation as o')
            ->leftJoin('module as m', 'o.module_id', '=', 'm.id')
            ->leftJoin('utilisateur as u', 'o.enseignant_id', '=', 'u.id')
            ->where('o.salle_id', $salle->id)
            ->where('o.type', 'SEANCE')
            ->whereIn('o.statut', ['CONFIRMEE', 'ANNULEE'])
            ->where('o.debut', '<', $data['fin'])
            ->where('o.fin', '>', $data['debut'])
            ->select(
                'o.id',
                'o.debut as start',
                'o.fin as end',
                'o.statut',
                'o.type',
                'o.type_seance',
                'o.en_ligne',
                'o.serie_id',
                'm.intitule',
                'u.id as enseignant_id',
                'u.nom as enseignant_nom'
            )
            ->orderBy('o.debut')
            ->get();

        $resultat = $occupations->map(function ($occupation) use ($salle) {

            return [
                'id' => $occupation->id,
                'title' => $occupation->intitule
                    ? $occupation->intitule . ' (' . $occupation->type_seance . ')'
                    : 'Séance',
                'start' => $occupation->start,
                'end' => $occupation->end,
                'resourceId' => $salle->id,
                'type' => $occupation->type,
                'statut' => $occupation->statut,
                'enLigne' => $occupation->en_ligne,
                'salle' => [
                    'id' => $salle->id,
                    'numero' => $salle->numero,
                ],
                'enseignant' => $occupation->enseignant_id ? [
                    'id' => $occupation->enseignant_id,
                    'nom' => $occupation->enseignant_nom,
                ] : null,
                'serieId' => $occupation->serie_id,
            ];
        });

        return response()->json($resultat, 200);
    }

}
