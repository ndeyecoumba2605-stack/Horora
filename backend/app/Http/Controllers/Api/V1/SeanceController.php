<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Occupation;
use App\Models\Module;
use App\Models\Promotion;
use App\Models\Salle;
use App\Models\SerieSeance;
use App\Support\Api\PropositionAutomatique;
use App\Support\Api\TeacherAssignment;
use App\Support\Api\StudentScheduleConflict;
use App\Support\Api\GroupVolumeAccounting;
use App\Support\Api\ScheduleConflict;
use App\Support\Api\TeacherAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use App\Support\Api\SeancePayload;
use App\Models\Disponibilite;
use Illuminate\Support\Collection;
use App\Support\Api\NotificationDispatcher;

class SeanceController extends Controller
{
    /**
     * Consulter le détail d'une séance.
     * GET /seances/{id}
     */
    public function show(Request $request, int $id)
    {
        $user = $request->user();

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
                'serie',
                'groupes'
            ])
            ->findOrFail($id);

        // Vérifier que l'emploi du temps existe.
        if (!$seance->emploiDuTemps) {
            return response()->json([
                'message' => 'L’emploi du temps associé à cette séance est introuvable.'
            ], 404);
        }

        // Les étudiants et enseignants consultent uniquement
        // les emplois du temps publiés.
        if (in_array($user->role, ['ETUDIANT', 'ENSEIGNANT'])) {

            if ($seance->emploiDuTemps->statut !== 'PUBLIE') {
                return response()->json([
                    'message' => 'Cette séance n’est pas encore publiée.'
                ], 403);
            }
        }

        // Un responsable consulte uniquement les séances
        // des filières dont il est responsable.
        if ($user->role === 'RESPONSABLE') {

            if (
                !$seance->emploiDuTemps->filiere ||
                $seance->emploiDuTemps->filiere->responsable_id != $user->id
            ) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas consulter cette séance.'
                ], 403);
            }
        }

        // Un enseignant consulte uniquement ses propres séances.
        if ($user->role === 'ENSEIGNANT') {

            if ($seance->enseignant_id != $user->id) {
                return response()->json([
                    'message' => 'Cette séance ne vous est pas destinée.'
                ], 403);
            }
        }

        // Un étudiant doit appartenir à la promotion
        // et à au moins un groupe concerné par la séance.
        if ($user->role === 'ETUDIANT') {

            if ($seance->promotion_id != $user->promotion_id) {
                return response()->json([
                    'message' => 'Cette séance ne concerne pas votre promotion.'
                ], 403);
            }

            $groupesEtudiant = $user->groupes()
                ->pluck('groupe.id');

            $groupesSeance = $seance->groupes
                ->pluck('id');

            if (
                $groupesSeance->isNotEmpty()
                && $groupesEtudiant->intersect($groupesSeance)->isEmpty()
            ) {
                return response()->json([
                    'message' => 'Vous n’appartenez à aucun groupe concerné par cette séance.'
                ], 403);
            }
        }

        return response()->json(SeancePayload::seance($seance), 200);
    }


    /**
     * Modifier une séance ou les occurrences futures d'une série.
     * PATCH /seances/{id}
     */
    public function modifier(Request $request, int $id)
    {
        $user = $request->user();

        // Seul un responsable peut modifier une séance.
        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Accès refusé.'
            ], 403);
        }

        $seance = Occupation::where('type', 'SEANCE')
            ->with('emploiDuTemps.filiere')
            ->findOrFail($id);

        // Vérifier que l'emploi du temps existe.
        if (!$seance->emploiDuTemps || !$seance->emploiDuTemps->filiere) {
            return response()->json([
                'message' => 'Impossible de retrouver la filière de cette séance.'
            ], 404);
        }

        // Vérifier que le responsable gère cette filière.
        if (
            $seance->emploiDuTemps->filiere->responsable_id != $user->id
        ) {
            return response()->json([
                'message' => 'Vous ne pouvez pas modifier cette séance.'
            ], 403);
        }

        if ($seance->statut === 'ANNULEE') {
            return response()->json([
                'message' => 'Une séance annulée ne peut pas être modifiée.'
            ], 422);
        }

        // Valider les données reçues.
        $validated = $request->validate([
            'portee' => [
                'required',
                Rule::in([
                    'SEANCE',
                    'SERIE_A_PARTIR_DE_CETTE_DATE'
                ])
            ],

            'debut' => [
                'sometimes',
                'required',
                'date'
            ],

            'fin' => [
                'sometimes',
                'required',
                'date'
            ],

            'salle_id' => [
                'sometimes',
                'integer',
                'exists:salle,id'
            ],

            'enseignant_id' => [
                'sometimes',
                'integer',
                'exists:utilisateur,id'
            ],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
        ]);

        $modifications = collect($validated)
            ->except(['portee', 'groupe_ids'])
            ->all();

        if (empty($modifications)) {
            return response()->json([
                'message' => 'Aucune modification fournie.'
            ], 422);
        }

        // Calculer les nouvelles dates en tenant compte
        // des valeurs déjà enregistrées.
        $nouveauDebut = Carbon::parse(
            $validated['debut'] ?? $seance->debut
        );

        $nouvelleFin = Carbon::parse(
            $validated['fin'] ?? $seance->fin
        );

        if ($nouvelleFin->lessThanOrEqualTo($nouveauDebut)) {
            return response()->json([
                'message' => 'La date de fin doit être postérieure à la date de début.'
            ], 422);
        }

        // Vérifier que le nouvel enseignant possède bien
        // le rôle ENSEIGNANT.
        if (isset($validated['enseignant_id'])) {

            $enseignantExiste = DB::table('utilisateur')
                ->where('id', $validated['enseignant_id'])
                ->where('role', 'ENSEIGNANT')
                ->where('actif', true)
                ->exists();

            if (!$enseignantExiste) {
                return response()->json([
                    'message' => 'L’utilisateur sélectionné n’est pas un enseignant actif.'
                ], 422);
            }
        }

        if ($seance->statut === 'EN_ATTENTE') {
            return response()->json(['message' => PropositionAutomatique::MESSAGE_EN_ATTENTE], 422);
        }

        // Règle appliquée seulement quand on change d'enseignant.
        if (isset($validated['enseignant_id'])
            && (int) $validated['enseignant_id'] !== (int) $seance->enseignant_id
            && ! TeacherAssignment::allows((int) $validated['enseignant_id'], (int) $seance->module_id, $seance->type_seance)) {
            return TeacherAssignment::refus();
        }

        if (isset($validated['salle_id'])) {
            $seance->loadMissing(['promotion', 'groupes', 'module']);
            if ($seance->en_ligne) {
                return response()->json([
                    'message' => 'Une séance en ligne ne peut pas recevoir une salle sans repasser en présentiel.'
                ], 422);
            }

            $salle = Salle::where('actif', true)->findOrFail($validated['salle_id']);
            if ($seance->type_seance === 'TP' && $salle->type !== 'LABO') {
                return response()->json(['message' => 'Une séance de TP doit se dérouler dans un laboratoire.'], 422);
            }
            if (in_array($seance->type_seance, ['CM', 'TD'], true)
                && !in_array($salle->type, ['SALLE', 'AMPHI', 'LABO'], true)) {
                return response()->json(['message' => 'Une séance de CM ou TD doit se dérouler dans une salle, un amphithéâtre ou un laboratoire.'], 422);
            }
            if ($salle->type === 'LABO'
                && !DB::table('acces_labo')
                    ->where('filiere_id', $seance->emploiDuTemps->filiere_id)
                    ->where('salle_id', $salle->id)
                    ->exists()) {
                return response()->json(['message' => 'Cette filière ne possède pas l’accès à ce laboratoire.'], 422);
            }

            $groupesCibles = array_key_exists('groupe_ids', $validated)
                ? DB::table('groupe')->whereIn('id', $validated['groupe_ids'])->get()
                : $seance->groupes;
            $groupIdsCibles = $groupesCibles->pluck('id')->map(fn ($id) => (int) $id)->all();
            $effectifCible = $groupIdsCibles !== []
                ? (int) DB::table('etudiant_groupe')->whereIn('groupe_id', $groupIdsCibles)->distinct()->count('utilisateur_id')
                : (int) $seance->promotion->effectif;
            if ($salle->capacite < $effectifCible) {
                return response()->json([
                    'message' => 'La capacité de la salle est inférieure à l’effectif concerné.',
                    'code' => 'CONFLIT',
                    'conflits' => [[
                        'type' => 'CAPACITE',
                        'message' => 'La salle ne peut pas accueillir l’effectif concerné.',
                    ]],
                ], 409);
            }
        }

        if (array_key_exists('groupe_ids', $validated)) {
            $seance->loadMissing(['promotion', 'module']);
            $groupesValides = DB::table('groupe')
                ->whereIn('id', $validated['groupe_ids'])
                ->where('promotion_id', $seance->promotion_id)
                ->when(
                    $seance->promotion->groupes_tp_fixes,
                    fn ($query) => $query->whereNull('module_id'),
                    fn ($query) => $query->where('module_id', $seance->module_id)
                )
                ->count();
            if ($groupesValides !== count(array_unique($validated['groupe_ids']))) {
                return response()->json(['message' => 'Un ou plusieurs groupes ne correspondent pas à cette promotion ou à ce module.'], 422);
            }
            if (!$seance->en_ligne) {
                $effectifCible = $validated['groupe_ids'] === []
                    ? $seance->promotion->effectif
                    : DB::table('etudiant_groupe')
                        ->whereIn('groupe_id', $validated['groupe_ids'])
                        ->distinct()
                        ->count('utilisateur_id');
                $salleCible = Salle::where('actif', true)->findOrFail(
                    $validated['salle_id'] ?? $seance->salle_id
                );
                if ($salleCible->capacite < $effectifCible) {
                    return response()->json(['message' => 'La capacité de la salle est inférieure à l’effectif des groupes ciblés.'], 422);
                }
            }
        }

        $verifierDisponibilite = isset($validated['debut'])
            || isset($validated['fin'])
            || isset($validated['enseignant_id']);
        $enseignantCibleId = (int) ($validated['enseignant_id'] ?? $seance->enseignant_id);
        $disponibilitesEnseignant = $verifierDisponibilite
            ? Disponibilite::where('enseignant_id', $enseignantCibleId)->get()
            : new Collection();

        $seancesAvantModification = $validated['portee'] === 'SEANCE'
            ? collect([$seance->load('groupes')])
            : Occupation::where('type', 'SEANCE')
                ->where('serie_id', $seance->serie_id)
                ->where('debut', '>=', $seance->debut)
                ->where('statut', '!=', 'ANNULEE')
                ->with(['groupes', 'emploiDuTemps.filiere'])
                ->get();
        $destinatairesAvantModification = $seancesAvantModification
            ->flatMap(fn (Occupation $occurrence) => NotificationDispatcher::sessionRecipients($occurrence))
            ->unique()
            ->values();
        $groupeIds = array_key_exists('groupe_ids', $validated)
            ? array_map('intval', $validated['groupe_ids'])
            : null;

        $resultatTransaction = DB::transaction(function () use (
            $seance,
            $validated,
            $modifications,
            $nouveauDebut,
            $nouvelleFin,
            $disponibilitesEnseignant,
            $verifierDisponibilite,
            $destinatairesAvantModification,
            $user,
            $groupeIds
        ) {
                $seanceVerrouillee = Occupation::whereKey($seance->id)
                    ->where('type', 'SEANCE')
                    ->lockForUpdate()
                    ->firstOrFail();
                Promotion::whereKey($seanceVerrouillee->promotion_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                Module::whereKey($seanceVerrouillee->module_id)->lockForUpdate()->firstOrFail();

                if ($validated['portee'] === 'SEANCE') {
                    $seanceVerrouillee->load('groupes');
                    $groupesCibles = $groupeIds ?? $seanceVerrouillee->groupes->modelKeys();
                    $dureeHeures = $nouveauDebut->diffInSeconds($nouvelleFin, false) / 3600;
                    $module = $seanceVerrouillee->module;
                    if (GroupVolumeAccounting::remainingForTargets(
                        $module,
                        (int) $seanceVerrouillee->promotion_id,
                        $seanceVerrouillee->type_seance,
                        $groupesCibles,
                        [(int) $seanceVerrouillee->id]
                    ) < $dureeHeures) {
                        return response()->json(['message' => 'Le volume restant est insuffisant pour au moins un groupe ciblé.'], 422);
                    }

                    if ($verifierDisponibilite && !TeacherAvailability::allows(
                        $disponibilitesEnseignant,
                        $nouveauDebut,
                        $nouvelleFin,
                        $seanceVerrouillee->type_seance,
                        (bool) $seanceVerrouillee->en_ligne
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

                    $enseignantId = (int) ($validated['enseignant_id'] ?? $seanceVerrouillee->enseignant_id);
                    if (ScheduleConflict::teacherExists(
                        $enseignantId,
                        $nouveauDebut->toIso8601String(),
                        $nouvelleFin->toIso8601String(),
                        [(int) $seanceVerrouillee->id]
                    )) {
                        return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
                    }
                    $salleId = (int) ($validated['salle_id'] ?? $seanceVerrouillee->salle_id);
                    if (!$seanceVerrouillee->en_ligne && ScheduleConflict::roomExists(
                        $salleId,
                        $nouveauDebut->toIso8601String(),
                        $nouvelleFin->toIso8601String(),
                        [(int) $seanceVerrouillee->id]
                    )) {
                        return response()->json(['message' => 'La salle est déjà occupée sur ce créneau.'], 409);
                    }

                    if (StudentScheduleConflict::exists(
                        (int) $seanceVerrouillee->promotion_id,
                        $groupesCibles,
                        $nouveauDebut->toIso8601String(),
                        $nouvelleFin->toIso8601String(),
                        (int) $seanceVerrouillee->id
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

                    $seanceVerrouillee->update($modifications);
                    if ($groupeIds !== null) {
                        $seanceVerrouillee->groupes()->sync($groupeIds);
                    }
                    if ($seance->emploiDuTemps->statut === 'PUBLIE') {
                        $destinataires = Occupation::with(['groupes', 'emploiDuTemps.filiere'])
                            ->whereKey($seanceVerrouillee->id)
                            ->get()
                            ->flatMap(fn (Occupation $occurrence) => NotificationDispatcher::sessionRecipients($occurrence))
                            ->merge($destinatairesAvantModification);
                        NotificationDispatcher::send(
                            $destinataires,
                            'Une séance de votre emploi du temps a été modifiée.',
                            'CHANGEMENT',
                            [$user->id]
                        );
                    }
                    return null;
                }

                // CAS 2 : modification des occurrences futures.
                if (!$seance->serie_id) {

                    throw ValidationException::withMessages([
                        'portee' => [
                            'Cette séance ne fait pas partie d’une série.'
                        ]
                    ]);
                }

                $serie = SerieSeance::findOrFail($seanceVerrouillee->serie_id);

                // Récupérer et verrouiller les occurrences futures non annulées.
                $seancesFutures = Occupation::where('type', 'SEANCE')
                    ->where('serie_id', $seanceVerrouillee->serie_id)
                    ->where('debut', '>=', $seanceVerrouillee->debut)
                    ->where('statut', '!=', 'ANNULEE')
                    ->orderBy('debut')
                    ->lockForUpdate()
                    ->get();

                if ($seancesFutures->isEmpty()) {

                    throw ValidationException::withMessages([
                        'serie' => [
                            'Aucune occurrence future à modifier.'
                        ]
                    ]);
                }

                $ancienDebut = Carbon::parse($seanceVerrouillee->debut);

                // Calculer le décalage horaire.
                $decalage = $ancienDebut->diffInSeconds(
                    $nouveauDebut,
                    false
                );

                // Calculer la nouvelle durée.
                $nouvelleDuree = $nouvelleFin->diffInSeconds(
                    $nouveauDebut
                );

                $occurrencesModifiees = [];
                $idsSerie = $seancesFutures->modelKeys();
                $seancesFutures->first()->load('groupes');
                $groupesCibles = $groupeIds ?? $seancesFutures->first()->groupes->modelKeys();
                $module = $seanceVerrouillee->module;
                $heuresNouvelles = count($idsSerie) * $nouvelleDuree / 3600;
                if (GroupVolumeAccounting::remainingForTargets(
                    $module,
                    (int) $seanceVerrouillee->promotion_id,
                    $seanceVerrouillee->type_seance,
                    $groupesCibles,
                    $idsSerie
                ) < $heuresNouvelles) {
                    return response()->json(['message' => 'Le volume restant est insuffisant pour au moins un groupe ciblé de la série.'], 422);
                }

                foreach ($seancesFutures as $occurrence) {

                    $debutActuel = Carbon::parse(
                        $occurrence->debut
                    );

                    // Appliquer le même décalage à chaque occurrence.
                    $debutModifie = $debutActuel->copy()
                        ->addSeconds($decalage);

                    $finModifie = $debutModifie->copy()
                        ->addSeconds($nouvelleDuree);

                    $donnees = collect($modifications)
                        ->except(['debut', 'fin'])
                        ->all();

                    $donnees['debut'] = $debutModifie;
                    $donnees['fin'] = $finModifie;

                    if ($verifierDisponibilite && !TeacherAvailability::allows(
                        $disponibilitesEnseignant,
                        $debutModifie,
                        $finModifie,
                        $occurrence->type_seance,
                        (bool) $occurrence->en_ligne
                    )) {
                        return response()->json([
                            'message' => 'L’enseignant n’est pas disponible pour au moins une occurrence de la série.',
                            'code' => 'CONFLIT',
                            'conflits' => [[
                                'type' => 'ENSEIGNANT_INDISPONIBLE',
                                'message' => 'Aucune disponibilité compatible n’est enregistrée pour une occurrence.',
                            ]],
                        ], 409);
                    }

                    $enseignantId = (int) ($validated['enseignant_id'] ?? $occurrence->enseignant_id);
                    if (ScheduleConflict::teacherExists(
                        $enseignantId,
                        $debutModifie->toIso8601String(),
                        $finModifie->toIso8601String(),
                        $idsSerie
                    )) {
                        return response()->json(['message' => 'L’enseignant a déjà une séance sur une occurrence de la série.'], 409);
                    }
                    $salleId = (int) ($validated['salle_id'] ?? $occurrence->salle_id);
                    if (!$occurrence->en_ligne && ScheduleConflict::roomExists(
                        $salleId,
                        $debutModifie->toIso8601String(),
                        $finModifie->toIso8601String(),
                        $idsSerie
                    )) {
                        return response()->json(['message' => 'La salle est déjà occupée sur une occurrence de la série.'], 409);
                    }

                    $occurrence->load('groupes');
                    if (StudentScheduleConflict::exists(
                        (int) $occurrence->promotion_id,
                        $groupesCibles,
                        $debutModifie->toIso8601String(),
                        $finModifie->toIso8601String(),
                        null,
                        $idsSerie
                    )) {
                        return response()->json([
                            'message' => 'La modification de la série entre en conflit avec une autre séance destinée aux mêmes étudiants.',
                            'code' => 'CONFLIT',
                            'conflits' => [[
                                'type' => 'ETUDIANTS',
                                'message' => 'Au moins un étudiant ciblé a déjà une séance sur ce créneau.',
                            ]],
                        ], 409);
                    }

                    $occurrencesModifiees[] = [$occurrence, $donnees];
                }

                foreach ($occurrencesModifiees as [$occurrence, $donnees]) {
                    $occurrence->update($donnees);
                    if ($groupeIds !== null) {
                        $occurrence->groupes()->sync($groupeIds);
                    }
                }
                if ($groupeIds !== null) {
                    $serie->update([
                        'groupe_id' => $serie->type_seance === 'TP' && count($groupeIds) === 1
                            ? $groupeIds[0]
                            : null,
                    ]);
                    $serie->groupes()->sync($groupeIds);
                }

                if ($seance->emploiDuTemps->statut === 'PUBLIE') {
                    $destinataires = Occupation::with(['groupes', 'emploiDuTemps.filiere'])
                        ->whereIn('id', $idsSerie)
                        ->get()
                        ->flatMap(fn (Occupation $occurrence) => NotificationDispatcher::sessionRecipients($occurrence))
                        ->merge($destinatairesAvantModification);
                    NotificationDispatcher::send(
                        $destinataires,
                        'Une séance de votre emploi du temps a été modifiée.',
                        'CHANGEMENT',
                        [$user->id]
                    );
                }

                return null;
        });

        if ($resultatTransaction instanceof \Symfony\Component\HttpFoundation\Response) {
            return $resultatTransaction;
        }

        $seanceActualisee = Occupation::with([
                'module',
                'promotion',
                'enseignant',
                'salle',
                'serie',
                'groupes'
            ])->findOrFail($id);

        return response()->json(SeancePayload::seance($seanceActualisee), 200);
    }


    /**
     * Passer une séance en ligne.
     * POST /seances/{id}/en-ligne
     */
    public function passerEnLigne(Request $request, int $id)
    {
        $user = $request->user();

        if (!in_array($user->role, [
            'RESPONSABLE',
            'ENSEIGNANT'
        ])) {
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

        if (!$seance->emploiDuTemps) {
            return response()->json([
                'message' => 'Emploi du temps introuvable.'
            ], 404);
        }

        // Vérifier les droits du responsable.
        if ($user->role === 'RESPONSABLE') {

            if (
                !$seance->emploiDuTemps->filiere ||
                $seance->emploiDuTemps->filiere->responsable_id != $user->id
            ) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas modifier cette séance.'
                ], 403);
            }
        }

        // Un enseignant ne peut modifier que ses propres séances.
        if ($user->role === 'ENSEIGNANT') {

            if ($seance->enseignant_id != $user->id) {
                return response()->json([
                    'message' => 'Vous ne pouvez pas modifier cette séance.'
                ], 403);
            }
        }

        if ($seance->en_ligne) {
            return response()->json([
                'message' => 'Cette séance est déjà organisée en ligne.'
            ], 422);
        }

        $seance->loadMissing('enseignant.disponibilites');
        if (!TeacherAvailability::allows(
            $seance->enseignant->disponibilites,
            Carbon::parse($seance->debut),
            Carbon::parse($seance->fin),
            $seance->type_seance,
            true
        )) {
            return response()->json(['message' => 'L’enseignant n’est pas disponible en ligne sur ce créneau.'], 422);
        }
        if (ScheduleConflict::teacherExists(
            (int) $seance->enseignant_id,
            Carbon::parse($seance->debut)->toIso8601String(),
            Carbon::parse($seance->fin)->toIso8601String(),
            [(int) $seance->id]
        )) {
            return response()->json(['message' => 'L’enseignant a déjà une séance sur ce créneau.'], 409);
        }

        $destinataires = NotificationDispatcher::sessionRecipients($seance);
        DB::transaction(function () use ($seance, $user, $destinataires) {
            $seance->update([
                'en_ligne' => true,
                'salle_id' => null
            ]);

            if ($seance->emploiDuTemps->statut === 'PUBLIE') {
                NotificationDispatcher::send(
                    $destinataires,
                    'Une séance de votre emploi du temps se déroulera désormais en ligne.',
                    'CHANGEMENT',
                    [$user->id]
                );
            }
        });

        $seance->refresh()->load([
                'module',
                'promotion',
                'enseignant',
                'salle',
                'serie',
                'groupes'
            ]);

        return response()->json(SeancePayload::seance($seance), 200);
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

        if (!$seance->emploiDuTemps || !$seance->emploiDuTemps->filiere) {
            return response()->json([
                'message' => 'Impossible de retrouver la filière de cette séance.'
            ], 404);
        }

        // Vérifier que le responsable gère la filière.
        if (
            $seance->emploiDuTemps->filiere->responsable_id != $user->id
        ) {
            return response()->json([
                'message' => 'Vous ne pouvez pas annuler cette séance.'
            ], 403);
        }

        if ($seance->statut === 'ANNULEE') {
            return response()->json([
                'message' => 'Cette séance est déjà annulée.'
            ], 422);
        }

        // On conserve la séance dans l'historique.
        $destinataires = NotificationDispatcher::sessionRecipients($seance);
        DB::transaction(function () use ($seance, $user, $destinataires) {
            $seance->update([
                'statut' => 'ANNULEE'
            ]);
            PropositionAutomatique::cloturer((int) $seance->id);

            if ($seance->emploiDuTemps->statut === 'PUBLIE') {
                NotificationDispatcher::send(
                    $destinataires,
                    'Une séance de votre emploi du temps a été annulée.',
                    'ANNULATION',
                    [$user->id]
                );
            }
        });

        $seance->refresh()->load([
                'module',
                'promotion',
                'enseignant',
                'salle',
                'serie',
                'groupes'
            ]);

        return response()->json(SeancePayload::seance($seance), 200);
    }
}