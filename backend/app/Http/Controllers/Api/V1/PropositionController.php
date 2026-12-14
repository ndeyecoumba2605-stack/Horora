<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PropositionCreneau;
use App\Models\Occupation;
use App\Models\Module;
use App\Models\Promotion;
use App\Support\Api\PropositionAutomatique;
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

class PropositionController extends Controller
{
    private function volumeDisponible(Occupation $seance, Carbon $debut, Carbon $fin): bool
    {
        $seance->loadMissing(['groupes', 'module']);

        return GroupVolumeAccounting::remainingForTargets(
            $seance->module,
            (int) $seance->promotion_id,
            $seance->type_seance,
            $seance->groupes->modelKeys(),
            [(int) $seance->id]
        ) >= $debut->diffInSeconds($fin, false) / 3600;
    }

    private function payload(PropositionCreneau $proposition): array
    {
        // L'enseignant ne voit pas un emploi du temps non publié : on joint le détail.
        $seance = $proposition->seance()->first();
        $aConfirmer = $seance?->statut === 'EN_ATTENTE';
        if ($aConfirmer) {
            $seance->load(['module', 'salle', 'promotion']);
        }

        return [
            'a_confirmer' => $aConfirmer,
            'seance' => $aConfirmer ? [
                'module' => $seance->module?->intitule,
                'type_seance' => $seance->type_seance,
                'promotion' => $seance->promotion?->nom,
                'salle' => $seance->salle?->numero,
                'en_ligne' => (bool) $seance->en_ligne,
            ] : null,
            'id' => (int) $proposition->id,
            'debut' => $proposition->debut->utc()->toIso8601String(),
            'fin' => $proposition->fin->utc()->toIso8601String(),
            'statut' => $proposition->statut,
            'delai_reponse' => $proposition->delai_reponse?->utc()->toIso8601String(),
            'seance_id' => (int) $proposition->occupation_id,
            'enseignant_id' => (int) $proposition->enseignant_id,
        ];
    }

    /**
     * Lister les propositions visibles par l'utilisateur connecté.
     * GET /propositions
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['RESPONSABLE', 'ENSEIGNANT'], true)) {
            return response()->json(['message' => 'Accès refusé.'], 403);
        }

        $query = PropositionCreneau::query();
        if ($user->role === 'ENSEIGNANT') {
            $query->where('enseignant_id', $user->id);
        } else {
            $query->whereHas('seance.emploiDuTemps.filiere', function ($filiere) use ($user) {
                $filiere->where('responsable_id', $user->id);
            });
        }

        $propositions = $query->orderByDesc('created_at')->get()
            ->map(fn (PropositionCreneau $proposition) => $this->payload($proposition))
            ->values();

        return response()->json($propositions, 200);
    }

    /**
     * Proposer un créneau à un enseignant.
     * POST /propositions
     */
    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $validated = $request->validate([
            'seance_id' => [
                'required',
                'integer',
                'exists:occupation,id'
            ],
            'enseignant_id' => [
                'required',
                'integer',
                'exists:utilisateur,id'
            ],
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
            'delai_reponse' => ['nullable', 'date', 'after:now']
        ]);

        // Vérifier que la séance existe
        $seance = Occupation::with(['emploiDuTemps.filiere', 'enseignant.disponibilites', 'groupes'])
            ->where('id', $validated['seance_id'])
            ->where('type', 'SEANCE')
            ->first();

        if (!$seance) {
            return response()->json([
                'message' => 'Séance introuvable.'
            ], 404);
        }

        // Vérifier que le responsable gère cette filière
        if ($seance->emploiDuTemps->filiere->responsable_id != $user->id) {
            return response()->json([
                'message' => 'Vous ne gérez pas cette filière.'
            ], 403);
        }
        if ($seance->statut === 'EN_ATTENTE') {
            return response()->json(['message' => PropositionAutomatique::MESSAGE_EN_ATTENTE], 422);
        }

        // Vérifier que l'utilisateur est bien un enseignant
        $enseignant = DB::table('utilisateur')
            ->where('id', $validated['enseignant_id'])
            ->where('role', 'ENSEIGNANT')
            ->where('actif', true)
            ->exists();

        if (!$enseignant) {
            return response()->json([
                'message' => 'L\'utilisateur sélectionné n\'est pas un enseignant.'
            ], 422);
        }

        // Vérifier que l'enseignant correspond à la séance
        if ($seance->enseignant_id != $validated['enseignant_id']) {
            return response()->json([
                'message' => 'Cet enseignant ne correspond pas à la séance.'
            ], 422);
        }

        $debut = Carbon::parse($validated['debut']);
        $fin = Carbon::parse($validated['fin']);
        if (!TeacherAvailability::allows(
            $seance->enseignant->disponibilites,
            $debut,
            $fin,
            $seance->type_seance,
            (bool) $seance->en_ligne
        )) {
            return response()->json(['message' => 'L’enseignant n’est pas disponible pour ce créneau ou cette modalité.'], 422);
        }
        if (!$this->volumeDisponible($seance, $debut, $fin)) {
            return response()->json(['message' => 'Le volume horaire restant est insuffisant pour la durée proposée.'], 422);
        }
        if (ScheduleConflict::teacherExists(
            (int) $seance->enseignant_id,
            $debut->toIso8601String(),
            $fin->toIso8601String(),
            [(int) $seance->id]
        )) {
            return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
        }
        if (!$seance->en_ligne && ScheduleConflict::roomExists(
            (int) $seance->salle_id,
            $debut->toIso8601String(),
            $fin->toIso8601String(),
            [(int) $seance->id]
        )) {
            return response()->json(['message' => 'La salle est déjà occupée sur ce créneau.'], 409);
        }
        if (StudentScheduleConflict::exists(
            (int) $seance->promotion_id,
            $seance->groupes->modelKeys(),
            $debut->toIso8601String(),
            $fin->toIso8601String(),
            (int) $seance->id
        )) {
            return response()->json(['message' => 'Les étudiants ciblés ont déjà une séance sur ce créneau.'], 409);
        }

        $proposition = DB::transaction(function () use ($validated, $seance) {
            $proposition = PropositionCreneau::create([
                'debut' => $validated['debut'],
                'fin' => $validated['fin'],
                'statut' => 'PROPOSE',
                'delai_reponse' => $validated['delai_reponse'] ?? null,
                'occupation_id' => $seance->id,
                'enseignant_id' => $validated['enseignant_id']
            ]);

            NotificationDispatcher::send(
                NotificationDispatcher::teacherRecipients($seance),
                'Un nouveau créneau vous a été proposé pour une séance.',
                'PROPOSITION'
            );

            return $proposition;
        });

        return response()->json($this->payload($proposition), 201);
    }


    /**
     * Accepter un créneau proposé.
     * POST /propositions/{id}/accepter
     */
    public function accepter(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'ENSEIGNANT') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        return DB::transaction(function () use ($user, $id) {

            $proposition = PropositionCreneau::with('seance')
                ->lockForUpdate()
                ->findOrFail($id);

            // Vérifier que la proposition concerne cet enseignant
            if ($proposition->enseignant_id != $user->id) {
                return response()->json([
                    'message' => 'Cette proposition ne vous est pas destinée.'
                ], 403);
            }

            if ($proposition->statut !== 'PROPOSE') {
                return response()->json([
                    'message' => 'Cette proposition ne peut plus être acceptée.'
                ], 422);
            }

            // Vérifier le délai de réponse
            if (
                $proposition->delai_reponse &&
                now()->greaterThan($proposition->delai_reponse)
            ) {
                return response()->json([
                    'message' => 'Le délai de réponse est dépassé.'
                ], 422);
            }

            $seance = Occupation::whereKey($proposition->occupation_id)
                ->where('type', 'SEANCE')
                ->lockForUpdate()
                ->firstOrFail();
            if ($seance->statut === 'ANNULEE') {
                return response()->json([
                    'message' => 'Une proposition ne peut pas être acceptée pour une séance déjà annulée.'
                ], 422);
            }
            $seance->load('groupes');
            Promotion::whereKey($seance->promotion_id)->lockForUpdate()->firstOrFail();
            Module::whereKey($seance->module_id)->lockForUpdate()->firstOrFail();
            $debut = Carbon::parse($proposition->debut);
            $fin = Carbon::parse($proposition->fin);

            if (!$this->creneauAccepte($seance, $debut, $fin) && !TeacherAvailability::allows(
                $seance->enseignant->disponibilites,
                $debut,
                $fin,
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
            if (!$this->volumeDisponible($seance, $debut, $fin)) {
                return response()->json(['message' => 'Le volume horaire restant est insuffisant pour la durée proposée.'], 422);
            }

            if (StudentScheduleConflict::exists(
                (int) $seance->promotion_id,
                $seance->groupes->modelKeys(),
                $debut->toIso8601String(),
                $fin->toIso8601String(),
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
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                [(int) $seance->id]
            )) {
                return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
            }
            if (!$seance->en_ligne && ScheduleConflict::roomExists(
                (int) $seance->salle_id,
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                [(int) $seance->id]
            )) {
                return response()->json(['message' => 'La salle est déjà occupée sur ce créneau.'], 409);
            }

            // Appliquer le nouveau créneau à la séance
            $seance->update([
                'debut' => $proposition->debut,
                'fin' => $proposition->fin,
                'statut' => $seance->statut === 'EN_ATTENTE' ? 'CONFIRMEE' : $seance->statut,
            ]);

            $proposition->update([
                'statut' => 'ACCEPTE'
            ]);

            NotificationDispatcher::send(
                NotificationDispatcher::responsableRecipients($seance),
                'L’enseignant a accepté le créneau proposé.',
                'PROPOSITION'
            );

            return response()->json($this->payload($proposition->fresh()), 200);
        });
    }


    /**
     * Refuser avec une contre-proposition.
     * POST /propositions/{id}/refuser
     */
    public function refuser(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'ENSEIGNANT') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        // Sans contre-créneau : refus simple (séance en attente seulement).
        $validated = $request->validate([
            'contre_debut' => ['nullable', 'required_with:contre_fin', 'date'],
            'contre_fin' => ['nullable', 'required_with:contre_debut', 'date', 'after:contre_debut']
        ]);

        return DB::transaction(function () use ($user, $id, $validated) {
            $proposition = PropositionCreneau::with('seance.emploiDuTemps.filiere')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($proposition->enseignant_id != $user->id) {
                return response()->json([
                    'message' => 'Cette proposition ne vous est pas destinée.'
                ], 403);
            }

            if ($proposition->statut !== 'PROPOSE') {
                return response()->json([
                    'message' => 'Cette proposition ne peut plus être refusée.'
                ], 422);
            }

            if ($proposition->delai_reponse && now()->greaterThan($proposition->delai_reponse)) {
                return response()->json([
                    'message' => 'Le délai de réponse est dépassé.'
                ], 422);
            }

            $seance = $proposition->seance;

            if (empty($validated['contre_debut'])) {
                if ($seance->statut !== 'EN_ATTENTE') {
                    return response()->json(['message' => 'Indiquez un autre créneau (contre_debut et contre_fin).'], 422);
                }
                $proposition->update(['statut' => 'REFUSE']);
                PropositionAutomatique::annulerSeance($seance);
                NotificationDispatcher::send(
                    NotificationDispatcher::responsableRecipients($seance),
                    'L’enseignant a refusé la séance proposée. Le créneau est libéré.',
                    'PROPOSITION'
                );

                return response()->json($this->payload($proposition->fresh()), 200);
            }
            $seance->load(['groupes', 'enseignant.disponibilites']);
            Module::whereKey($seance->module_id)->lockForUpdate()->firstOrFail();
            $debut = Carbon::parse($validated['contre_debut']);
            $fin = Carbon::parse($validated['contre_fin']);
            if (!$this->creneauAccepte($seance, $debut, $fin) && !TeacherAvailability::allows(
                $seance->enseignant->disponibilites,
                $debut,
                $fin,
                $seance->type_seance,
                (bool) $seance->en_ligne
            )) {
                return response()->json(['message' => 'L’enseignant n’est pas disponible pour ce créneau ou cette modalité.'], 422);
            }
            if (!$this->volumeDisponible($seance, $debut, $fin)) {
                return response()->json(['message' => 'Le volume horaire restant est insuffisant pour la contre-proposition.'], 422);
            }
            if (ScheduleConflict::teacherExists(
                (int) $seance->enseignant_id,
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                [(int) $seance->id]
            )) {
                return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
            }
            if (!$seance->en_ligne && ScheduleConflict::roomExists(
                (int) $seance->salle_id,
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                [(int) $seance->id]
            )) {
                return response()->json(['message' => 'La salle est déjà occupée sur ce créneau.'], 409);
            }
            if (StudentScheduleConflict::exists(
                (int) $seance->promotion_id,
                $seance->groupes->modelKeys(),
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                (int) $seance->id
            )) {
                return response()->json(['message' => 'Les étudiants ciblés ont déjà une séance sur ce créneau.'], 409);
            }

            $proposition->update([
                'debut' => $validated['contre_debut'],
                'fin' => $validated['contre_fin'],
                'statut' => 'CONTRE_PROPOSE'
            ]);

            NotificationDispatcher::send(
                NotificationDispatcher::responsableRecipients($proposition->seance),
                'L’enseignant a proposé un autre créneau en réponse à votre proposition.',
                'PROPOSITION'
            );

            return response()->json($this->payload($proposition->fresh()), 200);
        });
    }


    /**
     * Valider la contre-proposition.
     * POST /propositions/{id}/valider
     */
    public function valider(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        return DB::transaction(function () use ($user, $id) {

            $proposition = PropositionCreneau::with(
                'seance.emploiDuTemps.filiere'
            )
                ->lockForUpdate()
                ->findOrFail($id);

            // Vérifier que le responsable gère la filière
            if (
                $proposition->seance->emploiDuTemps->filiere->responsable_id
                != $user->id
            ) {
                return response()->json([
                    'message' => 'Vous ne gérez pas cette filière.'
                ], 403);
            }

            if ($proposition->statut !== 'CONTRE_PROPOSE') {
                return response()->json([
                    'message' => 'Aucune contre-proposition à valider.'
                ], 422);
            }

            $seance = Occupation::whereKey($proposition->occupation_id)
                ->where('type', 'SEANCE')
                ->lockForUpdate()
                ->firstOrFail();
            if ($seance->statut === 'ANNULEE') {
                return response()->json([
                    'message' => 'Une contre-proposition ne peut pas être validée pour une séance déjà annulée.'
                ], 422);
            }
            $seance->load('groupes');
            Promotion::whereKey($seance->promotion_id)->lockForUpdate()->firstOrFail();
            Module::whereKey($seance->module_id)->lockForUpdate()->firstOrFail();
            $debut = Carbon::parse($proposition->debut);
            $fin = Carbon::parse($proposition->fin);

            if (!$this->creneauAccepte($seance, $debut, $fin) && !TeacherAvailability::allows(
                $seance->enseignant->disponibilites,
                $debut,
                $fin,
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
            if (!$this->volumeDisponible($seance, $debut, $fin)) {
                return response()->json(['message' => 'Le volume horaire restant est insuffisant pour la contre-proposition.'], 422);
            }

            if (StudentScheduleConflict::exists(
                (int) $seance->promotion_id,
                $seance->groupes->modelKeys(),
                $debut->toIso8601String(),
                $fin->toIso8601String(),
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
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                [(int) $seance->id]
            )) {
                return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
            }
            if (!$seance->en_ligne && ScheduleConflict::roomExists(
                (int) $seance->salle_id,
                $debut->toIso8601String(),
                $fin->toIso8601String(),
                [(int) $seance->id]
            )) {
                return response()->json(['message' => 'La salle est déjà occupée sur ce créneau.'], 409);
            }

            // Appliquer le créneau proposé par l'enseignant
            $seance->update([
                'debut' => $proposition->debut,
                'fin' => $proposition->fin,
                'statut' => $seance->statut === 'EN_ATTENTE' ? 'CONFIRMEE' : $seance->statut,
            ]);

            $proposition->update([
                'statut' => 'VALIDE'
            ]);

            NotificationDispatcher::send(
                NotificationDispatcher::finalSessionRecipients(
                    $seance,
                    [$user->id, $seance->enseignant_id]
                ),
                'La contre-proposition a été validée et le planning concerné a été mis à jour.',
                'CHANGEMENT',
            );

            return response()->json($this->payload($proposition->fresh()), 200);
        });
    }

    /**
     * Refuser une contre-proposition.
     * POST /propositions/{id}/refuser-contre-proposition
     */
    public function refuserContreProposition(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        return DB::transaction(function () use ($user, $id) {
            $proposition = PropositionCreneau::with('seance.emploiDuTemps.filiere')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($proposition->seance->emploiDuTemps->filiere->responsable_id != $user->id) {
                return response()->json([
                    'message' => 'Vous ne gérez pas cette filière.'
                ], 403);
            }

            if ($proposition->statut !== 'CONTRE_PROPOSE') {
                return response()->json([
                    'message' => 'Aucune contre-proposition à refuser.'
                ], 422);
            }

            $proposition->update([
                'statut' => 'REFUSE'
            ]);
            if ($proposition->seance->statut === 'EN_ATTENTE') {
                PropositionAutomatique::annulerSeance($proposition->seance);
            }

            NotificationDispatcher::send(
                NotificationDispatcher::teacherRecipients($proposition->seance),
                'Votre contre-proposition a été refusée par le responsable de filière.',
                'PROPOSITION'
            );

            return response()->json($this->payload($proposition->fresh()), 200);
        });
    }

    /** Une séance en attente n'exige pas de disponibilité déclarée, seulement aucune indisponibilité. */
    private function creneauAccepte(Occupation $seance, Carbon $debut, Carbon $fin): bool
    {
        return $seance->statut === 'EN_ATTENTE'
            && TeacherAvailability::nonDeclare($seance->enseignant->disponibilites, $debut, $fin);
    }
}