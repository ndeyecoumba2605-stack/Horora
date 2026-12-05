<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Demande;
use App\Models\Occupation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;

class DemandeController extends Controller
{
    /**
     * Créer une demande de changement ou d'annulation.
     * POST /demandes
     */
    public function store(Request $request)
    {
        $user = $request->user();

        // Seul un enseignant peut effectuer une demande
        if ($user->role !== 'ENSEIGNANT') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $validated = $request->validate([
            'type' => [
                'required',
                Rule::in(['CHANGEMENT', 'ANNULATION'])
            ],

            'seance_id' => [
                'required',
                'integer',
                'exists:occupation,id'
            ],

            'motif' => ['required', 'string'],

            'nouveau_debut' => [
                'required_if:type,CHANGEMENT',
                'nullable',
                'date'
            ],

            'nouvelle_fin' => [
                'required_if:type,CHANGEMENT',
                'nullable',
                'date',
                'after:nouveau_debut'
            ],

            'justificatif' => [
                'required_if:type,ANNULATION',
                'nullable',
                'string',
                'max:255'
            ],
        ]);

        // Vérifier que la séance existe et appartient à l'enseignant
        $seance = Occupation::where('id', $validated['seance_id'])
            ->where('type', 'SEANCE')
            ->where('enseignant_id', $user->id)
            ->first();

        if (!$seance) {
            return response()->json([
                'message' => 'Séance introuvable ou vous n\'êtes pas son enseignant.'
            ], 404);
        }

        // Vérifier que la séance n'est pas annulée
        if ($seance->statut === 'ANNULEE') {
            return response()->json([
                'message' => 'Impossible de faire une demande sur une séance annulée.'
            ], 422);
        }

        // La demande doit être effectuée au moins 24 heures avant la séance
        if ($seance->debut->lt(now()->addHours(24))) {
            return response()->json([
                'message' => 'La demande doit être effectuée au moins 24 heures avant la séance.'
            ], 422);
        }

        // Créer la demande
        $demande = Demande::create([
            'type' => $validated['type'],
            'motif' => $validated['motif'],
            'statut' => 'EN_ATTENTE',
            'date_demande' => now(),
            'nouveau_debut' => $validated['nouveau_debut'] ?? null,
            'nouvelle_fin' => $validated['nouvelle_fin'] ?? null,
            'justificatif' => $validated['justificatif'] ?? null,
            'occupation_id' => $seance->id,
            'enseignant_id' => $user->id,
        ]);

        return response()->json($demande->load([
            'enseignant',
            'seance'
        ]), 201);
    }


    /**
     * Lister les demandes.
     * GET /demandes
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role, ['ENSEIGNANT', 'RESPONSABLE'])) {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $request->validate([
            'statut' => [
                'sometimes',
                Rule::in(['EN_ATTENTE', 'ACCEPTEE', 'REFUSEE'])
            ]
        ]);

        $query = Demande::with([
            'enseignant',
            'seance.emploiDuTemps.filiere',
            'traitant'
        ]);

        // L'enseignant consulte uniquement ses propres demandes
        if ($user->role === 'ENSEIGNANT') {
            $query->where('enseignant_id', $user->id);
        }

        // Le responsable consulte les demandes de ses filières
        if ($user->role === 'RESPONSABLE') {
            $query->whereHas('seance.emploiDuTemps.filiere', function ($q) use ($user) {
                $q->where('responsable_id', $user->id);
            });
        }

        // Filtrer par statut si le paramètre est fourni
        if ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }

        $demandes = $query
            ->orderByDesc('date_demande')
            ->get();

        return response()->json($demandes, 200);
    }


    /**
     * Accepter une demande.
     * POST /demandes/{id}/accepter
     */
    public function accepter(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        return DB::transaction(function () use ($user, $id) {

            $demande = Demande::with([
                'seance.emploiDuTemps.filiere'
            ])
                ->lockForUpdate()
                ->findOrFail($id);

            // Vérifier que le responsable gère la filière
            if (
                $demande->seance->emploiDuTemps->filiere->responsable_id
                != $user->id
            ) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas traiter cette demande.'
                ], 403);
            }

            // Vérifier que la demande est encore en attente
            if ($demande->statut !== 'EN_ATTENTE') {
                return response()->json([
                    'message' => 'Cette demande a déjà été traitée.'
                ], 422);
            }

            $seance = $demande->seance;

            // Appliquer le changement demandé
            if ($demande->type === 'CHANGEMENT') {

                $seance->update([
                    'debut' => $demande->nouveau_debut,
                    'fin' => $demande->nouvelle_fin
                ]);
            }

            // Appliquer l'annulation demandée
            if ($demande->type === 'ANNULATION') {

                $seance->update([
                    'statut' => 'ANNULEE'
                ]);
            }

            // Mettre à jour la demande
            $demande->update([
                'statut' => 'ACCEPTEE',
                'traite_par_id' => $user->id
            ]);

            return response()->json(
                $demande->fresh()->load([
                    'enseignant',
                    'seance',
                    'traitant'
                ]),
                200
            );
        });
    }


    /**
     * Refuser une demande.
     * POST /demandes/{id}/refuser
     */
    public function refuser(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $demande = Demande::with([
            'seance.emploiDuTemps.filiere'
        ])->findOrFail($id);

        // Vérifier que le responsable gère la filière
        if (
            $demande->seance->emploiDuTemps->filiere->responsable_id
            != $user->id
        ) {
            return response()->json([
                'message' => 'Vous ne pouvez pas traiter cette demande.'
            ], 403);
        }

        if ($demande->statut !== 'EN_ATTENTE') {
            return response()->json([
                'message' => 'Cette demande a déjà été traitée.'
            ], 422);
        }

        $demande->update([
            'statut' => 'REFUSEE',
            'traite_par_id' => $user->id
        ]);

        return response()->json(
            $demande->fresh()->load([
                'enseignant',
                'seance',
                'traitant'
            ]),
            200
        );
    }
}