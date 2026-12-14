<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Demande;
use App\Models\Occupation;
use App\Models\Module;
use App\Models\Promotion;
use App\Support\Api\StudentScheduleConflict;
use App\Support\Api\ScheduleConflict;
use App\Support\Api\GroupVolumeAccounting;
use App\Support\Api\TeacherAvailability;
use App\Support\Api\NotificationDispatcher;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Http\Controllers\Controller;

class DemandeController extends Controller
{
    private function payload(Demande $demande): array
    {
        return [
            'id' => (int) $demande->id,
            'type' => $demande->type,
            'statut' => $demande->statut,
            'motif' => $demande->motif,
            'date_demande' => $demande->date_demande?->utc()->toIso8601String(),
            'nouveau_debut' => $demande->nouveau_debut?->utc()->toIso8601String(),
            'nouvelle_fin' => $demande->nouvelle_fin?->utc()->toIso8601String(),
            'justificatif' => $demande->justificatif,
            'seance_id' => (int) $demande->occupation_id,
            'enseignant_id' => (int) $demande->enseignant_id,
            'traite_par_id' => $demande->traite_par_id === null ? null : (int) $demande->traite_par_id,
        ];
    }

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
        $seance = Occupation::with('emploiDuTemps.filiere')
            ->where('id', $validated['seance_id'])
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

        if ($seance->statut === 'EN_ATTENTE') {
            return response()->json(['message' => 'Répondez d’abord à la proposition concernant cette séance.'], 422);
        }

        // La demande doit être effectuée au moins 24 heures avant la séance
        if ($seance->debut->lt(now()->addHours(24))) {
            return response()->json([
                'message' => 'La demande doit être effectuée au moins 24 heures avant la séance.'
            ], 422);
        }

        $demande = DB::transaction(function () use ($validated, $seance, $user) {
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

            NotificationDispatcher::send(
                [$seance->emploiDuTemps?->filiere?->responsable_id],
                'Une nouvelle demande concernant une séance nécessite votre réponse.',
                'DEMANDE'
            );

            return $demande;
        });

        return response()->json($this->payload($demande), 201);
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

        $query = Demande::query();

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

        return response()->json($demandes->map(fn (Demande $demande) => $this->payload($demande))->values(), 200);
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

            $seance = Occupation::whereKey($demande->occupation_id)
                ->where('type', 'SEANCE')
                ->lockForUpdate()
                ->firstOrFail();
            if ($seance->statut === 'ANNULEE') {
                return response()->json([
                    'message' => 'Une demande ne peut pas être traitée sur une séance déjà annulée.'
                ], 422);
            }

            // Appliquer le changement demandé
            if ($demande->type === 'CHANGEMENT') {
                $seance->load('groupes');
                Promotion::whereKey($seance->promotion_id)->lockForUpdate()->firstOrFail();
                Module::whereKey($seance->module_id)->lockForUpdate()->firstOrFail();
                $nouveauDebut = Carbon::parse($demande->nouveau_debut);
                $nouvelleFin = Carbon::parse($demande->nouvelle_fin);
                $disponibilites = $seance->enseignant->disponibilites;

                if (!TeacherAvailability::allows(
                    $disponibilites,
                    $nouveauDebut,
                    $nouvelleFin,
                    $seance->type_seance,
                    (bool) $seance->en_ligne
                )) {
                    return response()->json([
                        'message' => 'L’enseignant n’est pas disponible pour ce créneau ou cette modalité.',
                        'code' => 'CONFLIT',
                        'conflits' => [[
                            'type' => 'ENSEIGNANT_INDISPONIBLE',
                            'message' => 'Aucune disponibilité compatible n’est enregistrée pour ce créneau.',
                        ]],
                    ], 409);
                }

                if (GroupVolumeAccounting::remainingForTargets(
                    $seance->module,
                    (int) $seance->promotion_id,
                    $seance->type_seance,
                    $seance->groupes->modelKeys(),
                    [(int) $seance->id]
                ) < $nouveauDebut->diffInSeconds($nouvelleFin, false) / 3600) {
                    return response()->json(['message' => 'Le volume restant est insuffisant pour la durée demandée.'], 422);
                }

                if (StudentScheduleConflict::exists(
                    (int) $seance->promotion_id,
                    $seance->groupes->modelKeys(),
                    $nouveauDebut->toIso8601String(),
                    $nouvelleFin->toIso8601String(),
                    (int) $seance->id
                )) {
                    return response()->json([
                        'message' => 'Le nouveau créneau entre en conflit avec une autre séance destinée aux mêmes étudiants.',
                        'code' => 'CONFLIT',
                        'conflits' => [[
                            'type' => 'ETUDIANTS',
                            'message' => 'Au moins un étudiant ciblé a déjà une séance sur ce créneau.',
                        ]],
                    ], 409);
                }

                if (ScheduleConflict::teacherExists(
                    (int) $seance->enseignant_id,
                    $nouveauDebut->toIso8601String(),
                    $nouvelleFin->toIso8601String(),
                    [(int) $seance->id]
                )) {
                    return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
                }
                if (!$seance->en_ligne && ScheduleConflict::roomExists(
                    (int) $seance->salle_id,
                    $nouveauDebut->toIso8601String(),
                    $nouvelleFin->toIso8601String(),
                    [(int) $seance->id]
                )) {
                    return response()->json(['message' => 'La salle est déjà occupée sur ce créneau.'], 409);
                }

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

            NotificationDispatcher::send(
                NotificationDispatcher::sessionRecipients($seance),
                $demande->type === 'ANNULATION'
                    ? 'Votre demande d’annulation a été acceptée.'
                    : 'Votre demande de changement de créneau a été acceptée.',
                $demande->type === 'ANNULATION' ? 'ANNULATION' : 'CHANGEMENT',
                [$user->id]
            );

            return response()->json($this->payload($demande->fresh()), 200);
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

        return DB::transaction(function () use ($user, $id) {
            $demande = Demande::with('seance.emploiDuTemps.filiere')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($demande->seance->emploiDuTemps->filiere->responsable_id != $user->id) {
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
                'traite_par_id' => $user->id,
            ]);

            NotificationDispatcher::send(
                [$demande->enseignant_id],
                'Votre demande de changement ou d’annulation a été refusée.',
                'DEMANDE'
            );

            return response()->json($this->payload($demande->fresh()), 200);
        });
    }
}