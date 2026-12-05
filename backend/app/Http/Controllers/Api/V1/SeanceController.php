<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Occupation;
use App\Models\SerieSeance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;
use App\Http\Controllers\Controller;

class SeanceController extends Controller
{
    /**
     * Consulter le détail d'une séance.
     * GET /seances/{id}
     */
    public function show(Request $request, int $id)
    {
        $user = $request->user();

        // Vérifier le rôle
        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT'
        ])) {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $seance = Occupation::where('type', 'SEANCE')
            ->with([
                'module',
                'promotion',
                'enseignant',
                'salle',
                'emploiDuTemps.filiere',
                'serie'
            ])
            ->findOrFail($id);

        // Les étudiants et enseignants ne voient que les EDT publiés
        if (in_array($user->role, ['ETUDIANT', 'ENSEIGNANT'])) {
            if ($seance->emploiDuTemps->statut !== 'PUBLIE') {
                return response()->json([
                    'message' => 'Cette séance n\'est pas encore publiée.'
                ], 403);
            }
        }

        // Un responsable ne consulte que les séances de ses filières
        if ($user->role === 'RESPONSABLE') {
            if ($seance->emploiDuTemps->filiere->responsable_id != $user->id) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas consulter cette séance.'
                ], 403);
            }
        }

        return response()->json($seance, 200);
    }


    /**
     * Modifier une séance ou une série à partir d'une date.
     * PATCH /seances/{id}
     */
    public function modifier(Request $request, int $id)
    {
        $user = $request->user();

        // Seul un responsable peut modifier une séance
        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $seance = Occupation::where('type', 'SEANCE')
            ->with('emploiDuTemps.filiere')
            ->findOrFail($id);

        // Vérifier que le responsable gère la filière concernée
        if ($seance->emploiDuTemps->filiere->responsable_id != $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas modifier cette séance.'
            ], 403);
        }

        if ($seance->statut === 'ANNULEE') {
            return response()->json([
                'message' => 'Une séance annulée ne peut pas être modifiée.'
            ], 422);
        }

        // Validation des données
        $validated = $request->validate([
            'portee' => [
                'required',
                Rule::in(['SEANCE', 'SERIE_A_PARTIR_DE_CETTE_DATE'])
            ],
            'debut' => ['sometimes', 'date'],
            'fin' => ['sometimes', 'date', 'after:debut'],
            'salle_id' => ['sometimes', 'nullable', 'exists:salle,id'],
            'enseignant_id' => [
                'sometimes',
                'exists:utilisateur,id'
            ],
        ]);

        if (
            isset($validated['debut']) &&
            isset($validated['fin']) &&
            Carbon::parse($validated['fin'])->lessThanOrEqualTo(
                Carbon::parse($validated['debut'])
            )
        ) {
            return response()->json([
                'message' => 'La date de fin doit être postérieure à la date de début.'
            ], 422);
        }

        if (isset($validated['enseignant_id'])) {
            $enseignantExiste = DB::table('utilisateur')
                ->where('id', $validated['enseignant_id'])
                ->where('role', 'ENSEIGNANT')
                ->exists();

            if (!$enseignantExiste) {
                return response()->json([
                    'message' => 'L\'utilisateur sélectionné n\'est pas un enseignant.'
                ], 422);
            }
        }

        $modifications = collect($validated)->except('portee')->all();

        if (empty($modifications)) {
            return response()->json([
                'message' => 'Aucune modification fournie.'
            ], 422);
        }

        DB::transaction(function () use (
            $seance,
            $validated,
            $modifications
        ) {
            // Modification d'une seule séance
            if ($validated['portee'] === 'SEANCE') {
                $seance->update($modifications);
                return;
            }

            // Modification de la série à partir de cette occurrence
            if (!$seance->serie_id) {
                abort(422, 'Cette séance ne fait pas partie d\'une série.');
            }

            $serie = SerieSeance::findOrFail($seance->serie_id);

            // Récupérer toutes les occurrences futures de la série
            $seancesFutures = Occupation::where('type', 'SEANCE')
                ->where('serie_id', $serie->id)
                ->where('debut', '>=', $seance->debut)
                ->where('statut', '!=', 'ANNULEE')
                ->orderBy('debut')
                ->get();

            /*
             * Si les horaires changent, on applique le même décalage
             * à toutes les occurrences futures.
             */
            $nouveauDebut = isset($modifications['debut'])
                ? Carbon::parse($modifications['debut'])
                : Carbon::parse($seance->debut);

            $ancienDebut = Carbon::parse($seance->debut);

            $decalage = $ancienDebut->diffInSeconds(
                $nouveauDebut,
                false
            );

            $nouvelleFin = isset($modifications['fin'])
                ? Carbon::parse($modifications['fin'])
                : Carbon::parse($seance->fin);

            $ancienneDuree = Carbon::parse($seance->fin)
                ->diffInSeconds($ancienDebut);

            $nouvelleDuree = $nouvelleFin->diffInSeconds($nouveauDebut);

            foreach ($seancesFutures as $occurrence) {
                $debutActuel = Carbon::parse($occurrence->debut);

                $debutModifie = $debutActuel->copy()
                    ->addSeconds($decalage);

                $finModifie = $debutModifie->copy()
                    ->addSeconds($nouvelleDuree);

                $occurrence->update([
                    'debut' => $debutModifie,
                    'fin' => $finModifie,
                    ...collect($modifications)
                        ->except(['debut', 'fin'])
                        ->all()
                ]);
            }
        });

        return response()->json([
            'message' => 'Séance(s) modifiée(s) avec succès.',
            'seance' => Occupation::with([
                'module',
                'promotion',
                'enseignant',
                'salle',
                'serie'
            ])->findOrFail($id)
        ], 200);
    }


    /**
     * Passer une séance en ligne.
     * POST /seances/{id}/en-ligne
     */
    public function passerEnLigne(Request $request, int $id)
    {
        $user = $request->user();

        if (!in_array($user->role, ['RESPONSABLE', 'ENSEIGNANT'])) {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $seance = Occupation::where('type', 'SEANCE')
            ->with('emploiDuTemps.filiere')
            ->findOrFail($id);

        if ($seance->statut === 'ANNULEE') {
            return response()->json([
                'message' => 'Cette séance est déjà annulée.'
            ], 422);
        }

        // Vérifier les droits du responsable
        if ($user->role === 'RESPONSABLE') {
            if ($seance->emploiDuTemps->filiere->responsable_id != $user->id) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas modifier cette séance.'
                ], 403);
            }
        }

        // Un enseignant ne peut modifier que ses propres séances
        if ($user->role === 'ENSEIGNANT') {
            if ($seance->enseignant_id != $user->id) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas modifier cette séance.'
                ], 403);
            }
        }

        // Les TP ne peuvent pas être organisés en ligne
        if ($seance->type_seance === 'TP') {
            return response()->json([
                'message' => 'Une séance de TP ne peut pas être organisée en ligne.'
            ], 422);
        }

        $seance->update([
            'en_ligne' => true,
            'salle_id' => null
        ]);

        return response()->json([
            'message' => 'La séance est maintenant en ligne.',
            'seance' => $seance->fresh()
        ], 200);
    }


    /**
     * Annuler une séance.
     * POST /seances/{id}/annuler
     */
    public function annuler(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $seance = Occupation::where('type', 'SEANCE')
            ->with('emploiDuTemps.filiere')
            ->findOrFail($id);

        // Vérifier que le responsable gère la filière
        if ($seance->emploiDuTemps->filiere->responsable_id != $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas annuler cette séance.'
            ], 403);
        }

        if ($seance->statut === 'ANNULEE') {
            return response()->json([
                'message' => 'Cette séance est déjà annulée.'
            ], 422);
        }

        // On conserve la séance dans l'historique
        $seance->update([
            'statut' => 'ANNULEE'
        ]);

        return response()->json([
            'message' => 'La séance a été annulée.',
            'seance' => $seance->fresh()
        ], 200);
    }
}