<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmploiDuTemps;
use App\Models\Filiere;
use App\Models\Groupe;
use App\Models\Occupation;
use App\Models\SerieSeance;
use App\Models\Disponibilite;
use App\Models\Module;
use App\Models\Notification;
use App\Models\Promotion;
use App\Models\Salle;
use App\Models\User;
use App\Support\Api\SeancePayload;
use App\Support\Api\StudentScheduleConflict;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class EmploiDuTempsController extends Controller
{
    private function conflit(string $type, string $message)
    {
        return response()->json([
            'message' => $message,
            'code' => 'CONFLIT',
            'conflits' => [[
                'type' => $type,
                'message' => $message,
            ]],
        ], 409);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if (!in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'])) {
            return response()->json(['message' => 'Accès interdit.'], 403);
        }
        $query = EmploiDuTemps::query();
        if (in_array($user->role, ['ENSEIGNANT', 'ETUDIANT'])) {
            $query->where('statut', 'PUBLIE');
        } elseif ($request->filled('statut')) {
            $query->where('statut', $request->statut);
        }
        if ($request->filled('filiere_id')) {
            $query->where('filiere_id', $request->filiere_id);
        }
        if ($user->role === 'RESPONSABLE') {
            $query->whereHas('filiere', function ($q) use ($user) {
                $q->where('responsable_id', $user->id);
            });
        }
        return response()->json($query->orderByDesc('created_at')->get());
    }
    public function store(Request $request)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut créer un emploi du temps.'], 403);
        }
        $data = $request->validate([
            'semestre' => ['required', 'string', 'max:20'],
            'filiere_id' => ['required', 'integer', 'exists:filiere,id'],
            // Emploi du temps hebdomadaire : n'importe quel jour de la semaine, ramené au lundi
            'semaine_debut' => ['nullable', 'date'],
        ]);
        $semaineDebut = isset($data['semaine_debut'])
            ? Carbon::parse($data['semaine_debut'])->startOfWeek(Carbon::MONDAY)->toDateString()
            : null;
        $filiere = Filiere::where('id', $data['filiere_id'])->where('responsable_id', $user->id)->first();
        if (!$filiere) {
            return response()->json(['message' => 'Vous ne pouvez pas créer un emploi du temps pour cette filière.'], 403);
        }
        if (
            $semaineDebut
            && EmploiDuTemps::where('filiere_id', $data['filiere_id'])->whereDate('semaine_debut', $semaineDebut)->exists()
        ) {
            return response()->json(['message' => 'Un emploi du temps existe déjà pour cette filière et cette semaine.'], 422);
        }
        $emploi = EmploiDuTemps::create([
            'semestre' => $data['semestre'],
            'semaine_debut' => $semaineDebut,
            'filiere_id' => $data['filiere_id'],
            'statut' => 'BROUILLON',
            'version' => 1,
            'date_publication' => null,
        ]);
        return response()->json($emploi, 201);
    }
    public function show(Request $request, int $id)
    {
        $user = $request->user();
        if (!in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'])) {
            return response()->json(['message' => 'Accès interdit.'], 403);
        }
        $emploi = EmploiDuTemps::with([
            'filiere',
            'seances.module',
            'seances.enseignant',
            'seances.salle',
            'seances.serie',
            'seances.groupes'
        ])->findOrFail($id);
        if (in_array($user->role, ['ENSEIGNANT', 'ETUDIANT']) && $emploi->statut !== 'PUBLIE') {
            return response()->json(['message' => 'Cet emploi du temps n’est pas encore publié.'], 403);
        }
        if ($user->role === 'RESPONSABLE' && $emploi->filiere->responsable_id != $user->id) {
            return response()->json(['message' => 'Vous ne pouvez pas consulter cet emploi du temps.'], 403);
        }
        $payload = $emploi->only([
            'id',
            'semestre',
            'statut',
            'version',
            'date_publication',
            'filiere_id',
            'semaine_debut',
        ]);
        $seances = $emploi->seances;
        if ($user->role === 'ETUDIANT') {
            $groupeIds = $user->groupes()->pluck('groupe.id');
            $seances = $seances->filter(function (Occupation $seance) use ($groupeIds, $user) {
                if ((int) $seance->promotion_id !== (int) $user->promotion_id) {
                    return false;
                }

                return $seance->groupes->isEmpty()
                    || $seance->groupes->pluck('id')->intersect($groupeIds)->isNotEmpty();
            });
        }
        $payload['seances'] = $seances
            ->map(fn (Occupation $seance) => SeancePayload::seance($seance))
            ->values()
            ->all();

        return response()->json($payload);
    }
    public function destroy(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut supprimer un emploi du temps.'], 403);
        }

        return DB::transaction(function () use ($user, $id) {
            $emploi = EmploiDuTemps::with('filiere')
                ->lockForUpdate()
                ->findOrFail($id);

            if ($emploi->filiere->responsable_id != $user->id) {
                return response()->json(['message' => 'Vous ne gérez pas cette filière.'], 403);
            }

            if ($emploi->statut !== 'BROUILLON') {
                return response()->json(['message' => 'Seul un emploi du temps en brouillon peut être supprimé.'], 422);
            }

            $serieIds = DB::table('occupation')
                ->where('edt_id', $emploi->id)
                ->where('type', 'SEANCE')
                ->whereNotNull('serie_id')
                ->distinct()
                ->pluck('serie_id');

            $emploi->delete();

            if ($serieIds->isNotEmpty()) {
                DB::table('serie_seances')
                    ->whereIn('id', $serieIds)
                    ->whereNotExists(function ($query) {
                        $query->selectRaw('1')
                            ->from('occupation')
                            ->whereColumn('occupation.serie_id', 'serie_seances.id');
                    })
                    ->delete();
            }

            return response()->noContent();
        });
    }
    public function publier(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut publier un emploi du temps.'], 403);
        }
        return DB::transaction(function () use ($user, $id) {
            $emploi = EmploiDuTemps::with('filiere')
                ->lockForUpdate()
                ->findOrFail($id);
            if ($emploi->filiere->responsable_id != $user->id) {
                return response()->json(['message' => 'Vous ne pouvez pas publier cet emploi du temps.'], 403);
            }
            if ($emploi->statut === 'PUBLIE') {
                return response()->json(['message' => 'Cet emploi du temps est déjà publié.'], 422);
            }

            $emploi->update([
                'statut' => 'PUBLIE',
                'date_publication' => now()->toDateString(),
            ]);

            $seances = Occupation::where('edt_id', $emploi->id)
                ->where('type', 'SEANCE')
                ->with('groupes')
                ->get();

            $destinataires = $seances
                ->pluck('enseignant_id')
                ->filter()
                ->unique()
                ->map(fn ($id) => (int) $id);

            foreach ($seances as $seance) {
                $etudiants = DB::table('utilisateur')
                    ->where('role', 'ETUDIANT')
                    ->where('promotion_id', $seance->promotion_id);

                if ($seance->groupes->isNotEmpty()) {
                    $etudiants->whereIn('id', DB::table('etudiant_groupe')
                        ->whereIn('groupe_id', $seance->groupes->modelKeys())
                        ->select('utilisateur_id'));
                }

                $destinataires = $destinataires
                    ->merge($etudiants->pluck('id')->map(fn ($id) => (int) $id));
            }

            if ($seances->contains(fn (Occupation $seance) => $seance->salle_id !== null)) {
                $destinataires = $destinataires->merge(
                    DB::table('utilisateur')
                        ->where('role', 'SCOLARITE')
                        ->where('actif', true)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                );
            }

            $rows = $destinataires->unique()->map(fn ($userId) => [
                'message' => 'Un nouvel emploi du temps a été publié.',
                'type' => 'PUBLICATION',
                'canal' => 'APPLICATION',
                'date_envoi' => now(),
                'lue' => false,
                'utilisateur_id' => $userId,
            ])->all();

            foreach (array_chunk($rows, 500) as $chunk) {
                Notification::insert($chunk);
            }

            return response()->json($emploi->fresh(), 200);
        });
    }
    public function ajouterSeance(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut ajouter une séance.'], 403);
        }
        $emploi = EmploiDuTemps::with('filiere')->findOrFail($id);
        if ($emploi->filiere->responsable_id != $user->id) {
            return response()->json(['message' => 'Vous ne gérez pas cette filière.'], 403);
        }
        if ($emploi->statut !== 'BROUILLON') {
            return response()->json(['message' => 'Impossible de modifier un emploi du temps déjà publié.'], 422);
        }
        $data = $request->validate([
            'module_id' => ['required', 'integer', 'exists:module,id'],
            'enseignant_id' => ['required', 'integer', 'exists:utilisateur,id'],
            'promotion_id' => ['required', 'integer', 'exists:promotion,id'],
            'groupe_ids' => ['sometimes', 'array'],
            'groupe_ids.*' => ['integer', 'distinct', 'exists:groupe,id'],
            'type_seance' => ['required', 'in:CM,TD,TP'],
            'salle_id' => ['nullable', 'integer', 'exists:salle,id'],
            'en_ligne' => ['sometimes', 'boolean'],
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
        ]);
        // Emploi du temps hebdomadaire : la séance doit tomber dans sa semaine.
        if ($emploi->semaine_debut) {
            $lundi = Carbon::parse($emploi->semaine_debut)->startOfDay();
            $debutSeance = Carbon::parse($data['debut']);
            if ($debutSeance->lt($lundi) || $debutSeance->gte($lundi->copy()->addDays(7))) {
                return response()->json(['message' => 'La séance doit se situer dans la semaine de cet emploi du temps.'], 422);
            }
        }
        $module = Module::findOrFail($data['module_id']);
        if ($module->filiere_id != $emploi->filiere_id) {
            return response()->json(['message' => 'Ce module ne correspond pas à la filière de cet emploi du temps.'], 422);
        }
        $promotion = Promotion::findOrFail($data['promotion_id']);
        if ($promotion->filiere_id != $emploi->filiere_id) {
            return response()->json(['message' => 'Cette promotion ne correspond pas à la filière de cet emploi du temps.'], 422);
        }
        $enseignant = User::findOrFail($data['enseignant_id']);
        if ($enseignant->role !== 'ENSEIGNANT' || !$enseignant->actif) {
            return response()->json(['message' => 'L’enseignant sélectionné est invalide ou inactif.'], 422);
        }
        $groupeIds = $data['groupe_ids'] ?? [];
        if ($data['type_seance'] !== 'TP' && !empty($groupeIds)) {
            return response()->json(['message' => 'Les groupes ne peuvent être précisés que pour une séance de TP.'], 422);
        }
        if (!empty($groupeIds)) {
            $groupesValides = DB::table('groupe')
                ->whereIn('id', $groupeIds)
                ->where('promotion_id', $promotion->id)
                ->when(
                    $promotion->groupes_tp_fixes,
                    fn ($query) => $query->whereNull('module_id'),
                    fn ($query) => $query->where('module_id', $module->id)
                )
                ->count();
            if ($groupesValides !== count($groupeIds)) {
                return response()->json(['message' => 'Un ou plusieurs groupes ne correspondent pas à cette promotion ou à ce module.'], 422);
            }
        }
        $debut = Carbon::parse($data['debut']);
        $fin = Carbon::parse($data['fin']);
        $disponibilites = Disponibilite::where('enseignant_id', $enseignant->id)->get();
        $jourSemaine = $debut->isoWeekday();
        $heureDebut = $debut->format('H:i:s');
        $heureFin = $fin->format('H:i:s');
        $dateSeance = $debut->toDateString();
        $disponibilitesCorrespondantes = $disponibilites->where('nature', 'DISPONIBLE')->filter(function ($disponibilite) use ($jourSemaine, $dateSeance, $heureDebut, $heureFin) {
            if ((int) $disponibilite->jour_semaine !== $jourSemaine) {
                return false;
            }
            $dateDebutDisponibilite = $disponibilite->date_debut?->toDateString();
            $dateFinDisponibilite = $disponibilite->date_fin?->toDateString();
            if ($dateDebutDisponibilite && $dateSeance < $dateDebutDisponibilite) {
                return false;
            }
            if ($dateFinDisponibilite && $dateSeance > $dateFinDisponibilite) {
                return false;
            }
            return $disponibilite->heure_debut <= $heureDebut && $disponibilite->heure_fin >= $heureFin;
        });
        $indisponibilite = $disponibilites->where('nature', 'INDISPONIBLE')->first(function ($disponibilite) use ($dateSeance, $heureDebut, $heureFin) {
            $dateDebutIndisponibilite = $disponibilite->date_debut?->toDateString();
            $dateFinIndisponibilite = $disponibilite->date_fin?->toDateString();
            if ($dateDebutIndisponibilite && $dateSeance < $dateDebutIndisponibilite) {
                return false;
            }
            if ($dateFinIndisponibilite && $dateSeance > $dateFinIndisponibilite) {
                return false;
            }
            if ($disponibilite->heure_debut && $disponibilite->heure_fin) {
                return $disponibilite->heure_debut < $heureFin && $disponibilite->heure_fin > $heureDebut;
            }
            return true;
        });
        if ($indisponibilite) {
            return $this->conflit(
                'ENSEIGNANT_INDISPONIBLE',
                'L’enseignant a déclaré être indisponible sur ce créneau.'
            );
        }
        if ($disponibilitesCorrespondantes->isEmpty()) {
            return $this->conflit(
                'ENSEIGNANT_INDISPONIBLE',
                'Aucune disponibilité correspondante n’est enregistrée pour cet enseignant.'
            );
        }
        $enLigneDemande = $data['en_ligne'] ?? false;
        $disponibiliteCorrespondante = $disponibilitesCorrespondantes->first(function ($disponibilite) use ($data, $enLigneDemande) {
            if ($data['type_seance'] === 'TP') {
                return $disponibilite->modalite !== 'EN_LIGNE';
            }
            if ($enLigneDemande) {
                return in_array($disponibilite->modalite, ['EN_LIGNE', 'LES_DEUX'], true);
            }
            return in_array($disponibilite->modalite, ['PRESENTIEL', 'LES_DEUX'], true);
        });
        if (!$disponibiliteCorrespondante && !$enLigneDemande && $data['type_seance'] !== 'TP') {
            $disponibiliteCorrespondante = $disponibilitesCorrespondantes->first(
                fn ($disponibilite) => $disponibilite->modalite === 'EN_LIGNE'
            );
        }
        if (!$disponibiliteCorrespondante) {
            return response()->json(['message' => 'La modalité demandée ne correspond pas à la disponibilité de l’enseignant.'], 422);
        }
        $modalite = $disponibiliteCorrespondante->modalite;
        if ($data['type_seance'] === 'TP') {
            if ($enLigneDemande || $modalite === 'EN_LIGNE') {
                return response()->json(['message' => 'Une séance de TP ne peut pas être organisée en ligne.'], 422);
            }
            $enLigne = false;
        } elseif ($modalite === 'EN_LIGNE') {
            $enLigne = true;
        } elseif ($modalite === 'PRESENTIEL') {
            if ($enLigneDemande) {
                return response()->json(['message' => 'Cet enseignant n’est disponible qu’en présentiel sur ce créneau.'], 422);
            }
            $enLigne = false;
        } else {
            $enLigne = $enLigneDemande;
        }
        $salle = null;
        if (!$enLigne) {
            if (empty($data['salle_id'])) {
                return response()->json(['message' => 'Une salle doit être précisée pour une séance en présentiel.'], 422);
            }
            $salle = Salle::findOrFail($data['salle_id']);
            if (!$salle->actif) {
                return response()->json(['message' => 'Cette salle est inactive.'], 422);
            }
            if ($data['type_seance'] === 'TP' && $salle->type !== 'LABO') {
                return response()->json(['message' => 'Une séance de TP doit se dérouler dans un laboratoire.'], 422);
            }
            if (in_array($data['type_seance'], ['CM', 'TD']) && !in_array($salle->type, ['SALLE', 'AMPHI'])) {
                return response()->json(['message' => 'Une séance de CM ou TD doit se dérouler dans une salle ou un amphithéâtre.'], 422);
            }
            if ($data['type_seance'] === 'TP') {
                $accesAutorise = DB::table('acces_labo')->where('filiere_id', $emploi->filiere_id)->where('salle_id', $salle->id)->exists();
                if (!$accesAutorise) {
                    return response()->json(['message' => 'Cette filière ne possède pas l’accès à ce laboratoire.'], 422);
                }
            }
            $effectifCible = !empty($groupeIds)
                ? (int) DB::table('groupe')->whereIn('id', $groupeIds)->sum('effectif')
                : (int) $promotion->effectif;
            if ($salle->capacite < $effectifCible) {
                return $this->conflit(
                    'CAPACITE',
                    'La capacité de la salle est inférieure à l’effectif des groupes ciblés.'
                );
            }
        } else {
            $data['salle_id'] = null;
        }

        $seance = DB::transaction(function () use ($data, $emploi, $debut, $fin, $enLigne, $groupeIds, $promotion) {
            Module::whereKey($data['module_id'])->lockForUpdate()->firstOrFail();
            Promotion::whereKey($promotion->id)->lockForUpdate()->firstOrFail();

            if (StudentScheduleConflict::exists(
                (int) $promotion->id,
                $groupeIds,
                $debut->toIso8601String(),
                $fin->toIso8601String()
            )) {
                return $this->conflit(
                    'ETUDIANTS',
                    'Au moins un étudiant ciblé a déjà une séance sur ce créneau.'
                );
            }

            $seance = Occupation::create([
                'type' => 'SEANCE',
                'debut' => $debut,
                'fin' => $fin,
                'statut' => 'CONFIRMEE',
                'type_seance' => $data['type_seance'],
                'en_ligne' => $enLigne,
                'module_id' => $data['module_id'],
                'promotion_id' => $data['promotion_id'],
                'edt_id' => $emploi->id,
                'enseignant_id' => $data['enseignant_id'],
                'salle_id' => $data['salle_id'] ?? null,
            ]);
            if (!empty($groupeIds)) {
                $seance->groupes()->sync($groupeIds);
            }
            return $seance;
        });

        if (!($seance instanceof Occupation)) {
            return $seance;
        }

        $seance->load(['module', 'promotion', 'enseignant', 'salle', 'groupes', 'serie']);

        return response()->json(SeancePayload::seance($seance), 201);
    }
    public function ajouterSerie(Request $request, int $id)
    {
        $user = $request->user();
        if ($user->role !== 'RESPONSABLE') {
            return response()->json(['message' => 'Seul un responsable peut planifier une série de séances.'], 403);
        }
        $emploi = EmploiDuTemps::with('filiere')->findOrFail($id);
        if ($emploi->filiere->responsable_id != $user->id) {
            return response()->json(['message' => 'Vous ne gérez pas cette filière.'], 403);
        }
        if ($emploi->statut !== 'BROUILLON') {
            return response()->json(['message' => 'Impossible de modifier un emploi du temps déjà publié.'], 422);
        }

        $data = $request->validate([
            'module_id' => ['required', 'integer', 'exists:module,id'],
            'enseignant_id' => ['required', 'integer', 'exists:utilisateur,id'],
            'promotion_id' => ['required', 'integer', 'exists:promotion,id'],
            'groupe_id' => ['nullable', 'integer', 'exists:groupe,id'],
            'type_seance' => ['required', 'in:CM,TD,TP'],
            'salle_id' => ['nullable', 'integer', 'exists:salle,id'],
            'en_ligne' => ['sometimes', 'boolean'],
            'jour_semaine' => ['required', 'integer', 'between:1,7'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i'],
            'date_debut' => ['required', 'date_format:Y-m-d'],
        ]);

        $module = Module::findOrFail($data['module_id']);
        $promotion = Promotion::findOrFail($data['promotion_id']);
        $enseignant = User::findOrFail($data['enseignant_id']);
        $groupe = isset($data['groupe_id']) ? Groupe::findOrFail($data['groupe_id']) : null;

        if ($module->filiere_id != $emploi->filiere_id || $promotion->filiere_id != $emploi->filiere_id) {
            return response()->json(['message' => 'Le module et la promotion doivent appartenir à la filière de cet emploi du temps.'], 422);
        }
        if ($enseignant->role !== 'ENSEIGNANT' || !$enseignant->actif) {
            return response()->json(['message' => 'L’enseignant sélectionné est invalide ou inactif.'], 422);
        }
        $groupeModuleCompatible = !$groupe
            || ($promotion->groupes_tp_fixes
                ? $groupe->module_id === null
                : (int) $groupe->module_id === (int) $module->id);
        if ($groupe && (
            $data['type_seance'] !== 'TP'
            || $groupe->promotion_id != $promotion->id
            || !$groupeModuleCompatible
        )) {
            return response()->json(['message' => 'Le groupe sélectionné ne correspond pas à cette séance de TP.'], 422);
        }
        if ($data['type_seance'] !== 'TP' && $groupe) {
            return response()->json(['message' => 'Seules les séances de TP peuvent cibler un groupe.'], 422);
        }

        $heureDebut = Carbon::createFromFormat('!H:i', $data['heure_debut']);
        $heureFin = Carbon::createFromFormat('!H:i', $data['heure_fin']);
        $dureeDemandee = $heureDebut->diffInSeconds($heureFin, false);
        if ($dureeDemandee <= 0) {
            return response()->json(['message' => 'L’heure de fin doit être postérieure à l’heure de début.'], 422);
        }

        $champVolume = match ($data['type_seance']) {
            'CM' => 'volume_cm',
            'TD' => 'volume_td',
            'TP' => 'volume_tp',
        };
        if ($module->{$champVolume} <= 0) {
            return response()->json(['message' => 'Aucun volume horaire restant n’est défini pour ce type de séance.'], 422);
        }

        $salle = null;
        if (isset($data['salle_id'])) {
            $salle = Salle::findOrFail($data['salle_id']);
            if (!$salle->actif) {
                return response()->json(['message' => 'Cette salle est inactive.'], 422);
            }
            if ($data['type_seance'] === 'TP' && $salle->type !== 'LABO') {
                return response()->json(['message' => 'Une séance de TP doit se dérouler dans un laboratoire.'], 422);
            }
            if (in_array($data['type_seance'], ['CM', 'TD'], true) && !in_array($salle->type, ['SALLE', 'AMPHI'], true)) {
                return response()->json(['message' => 'Une séance de CM ou TD doit se dérouler dans une salle ou un amphithéâtre.'], 422);
            }
            if ($data['type_seance'] === 'TP' && !DB::table('acces_labo')
                ->where('filiere_id', $emploi->filiere_id)
                ->where('salle_id', $salle->id)
                ->exists()) {
                return response()->json(['message' => 'Cette filière ne possède pas l’accès à ce laboratoire.'], 422);
            }
        }

        return DB::transaction(function () use (
            $data,
            $emploi,
            $module,
            $promotion,
            $enseignant,
            $groupe,
            $salle,
            $champVolume,
            $dureeDemandee
        ) {
            $moduleVerrouille = Module::whereKey($module->id)->lockForUpdate()->firstOrFail();
            Promotion::whereKey($promotion->id)->lockForUpdate()->firstOrFail();
            $groupesPromotion = DB::table('groupe')
                ->where('promotion_id', $promotion->id)
                ->pluck('id');

            $heuresProgrammees = function (?int $groupeId = null) use ($data, $promotion) {
                $query = DB::table('occupation as o')
                    ->where('o.type', 'SEANCE')
                    ->whereIn('o.statut', ['EN_ATTENTE', 'CONFIRMEE'])
                    ->where('o.module_id', $data['module_id'])
                    ->where('o.promotion_id', $promotion->id)
                    ->where('o.type_seance', $data['type_seance']);

                if ($groupeId !== null) {
                    $query->where(function ($target) use ($groupeId) {
                        $target->whereNotExists(function ($subquery) {
                            $subquery->selectRaw('1')
                                ->from('seance_groupe as sg')
                                ->whereColumn('sg.occupation_id', 'o.id');
                        })->orWhereExists(function ($subquery) use ($groupeId) {
                            $subquery->selectRaw('1')
                                ->from('seance_groupe as sg')
                                ->whereColumn('sg.occupation_id', 'o.id')
                                ->where('sg.groupe_id', $groupeId);
                        });
                    });
                }

                return (float) $query->selectRaw(
                    'COALESCE(SUM(EXTRACT(EPOCH FROM (o.fin - o.debut)) / 3600.0), 0) AS heures'
                )->value('heures');
            };

            if ($data['type_seance'] === 'TP' && $groupe) {
                $heuresRestantes = $moduleVerrouille->{$champVolume} - $heuresProgrammees((int) $groupe->id);
            } elseif ($data['type_seance'] === 'TP' && $groupesPromotion->isNotEmpty()) {
                $heuresRestantes = $groupesPromotion
                    ->map(fn ($groupeId) => $moduleVerrouille->{$champVolume} - $heuresProgrammees((int) $groupeId))
                    ->min();
            } else {
                $heuresRestantes = $moduleVerrouille->{$champVolume} - $heuresProgrammees();
            }

            if ($heuresRestantes <= 0) {
                return response()->json([
                    'message' => 'Le volume horaire prévu est déjà entièrement planifié pour la cible sélectionnée.',
                    'erreurs' => ['volume' => ['Aucun volume horaire restant.']],
                ], 422);
            }

            $secondesRestantes = (int) round($heuresRestantes * 3600);
            $dateOccurrence = Carbon::parse($data['date_debut'])->startOfDay();
            while ($dateOccurrence->isoWeekday() !== (int) $data['jour_semaine']) {
                $dateOccurrence->addDay();
            }

            $disponibilites = Disponibilite::where('enseignant_id', $enseignant->id)->get();
            $occurrences = [];
            $heuresPlanifiees = 0.0;
            $enLigneDemande = $data['en_ligne'] ?? false;

            while ($secondesRestantes > 0) {
                $dureeOccurrence = min($dureeDemandee, $secondesRestantes);
                $debut = Carbon::parse($dateOccurrence->toDateString() . ' ' . $data['heure_debut']);
                $fin = $debut->copy()->addSeconds($dureeOccurrence);
                $heureDebutOccurrence = $debut->format('H:i:s');
                $heureFinOccurrence = $fin->format('H:i:s');

                $disponibilitesDuJour = $disponibilites->filter(function ($disponibilite) use ($dateOccurrence, $heureDebutOccurrence, $heureFinOccurrence, $data) {
                    if ($disponibilite->nature !== 'DISPONIBLE'
                        || (int) $disponibilite->jour_semaine !== (int) $data['jour_semaine']
                        || $disponibilite->heure_debut > $heureDebutOccurrence
                        || $disponibilite->heure_fin < $heureFinOccurrence) {
                        return false;
                    }

                    $dateDebutDisponibilite = $disponibilite->date_debut?->toDateString();
                    $dateFinDisponibilite = $disponibilite->date_fin?->toDateString();

                    return (!$dateDebutDisponibilite || $dateOccurrence->toDateString() >= $dateDebutDisponibilite)
                        && (!$dateFinDisponibilite || $dateOccurrence->toDateString() <= $dateFinDisponibilite);
                });

                $indisponible = $disponibilites->first(function ($disponibilite) use ($dateOccurrence, $heureDebutOccurrence, $heureFinOccurrence) {
                    if ($disponibilite->nature !== 'INDISPONIBLE') {
                        return false;
                    }

                    $dateDebutIndisponibilite = $disponibilite->date_debut?->toDateString();
                    $dateFinIndisponibilite = $disponibilite->date_fin?->toDateString();
                    if ($dateOccurrence->toDateString() < $dateDebutIndisponibilite
                        || $dateOccurrence->toDateString() > $dateFinIndisponibilite) {
                        return false;
                    }

                    return !$disponibilite->heure_debut
                        || !$disponibilite->heure_fin
                        || ($disponibilite->heure_debut < $heureFinOccurrence
                            && $disponibilite->heure_fin > $heureDebutOccurrence);
                });

                if ($indisponible) {
                    return $this->conflit(
                        'ENSEIGNANT_INDISPONIBLE',
                        'L’enseignant est indisponible sur au moins une occurrence de la série.'
                    );
                }

                $disponibilite = $disponibilitesDuJour->first(function ($disponibilite) use ($data, $enLigneDemande) {
                    if ($data['type_seance'] === 'TP') {
                        return $disponibilite->modalite !== 'EN_LIGNE';
                    }
                    if ($enLigneDemande) {
                        return in_array($disponibilite->modalite, ['EN_LIGNE', 'LES_DEUX'], true);
                    }
                    return in_array($disponibilite->modalite, ['PRESENTIEL', 'LES_DEUX'], true);
                });
                if (!$disponibilite && !$enLigneDemande && $data['type_seance'] !== 'TP') {
                    $disponibilite = $disponibilitesDuJour->first(
                        fn ($candidate) => $candidate->modalite === 'EN_LIGNE'
                    );
                }

                if (!$disponibilite) {
                    return $this->conflit(
                        'ENSEIGNANT_INDISPONIBLE',
                        'Aucune disponibilité adaptée n’est enregistrée pour au moins une occurrence.'
                    );
                }

                $enLigne = $disponibilite->modalite === 'EN_LIGNE'
                    || ($disponibilite->modalite === 'LES_DEUX' && $enLigneDemande);
                if ($data['type_seance'] === 'TP' && $enLigne) {
                    return response()->json(['message' => 'Une séance de TP ne peut pas être organisée en ligne.'], 422);
                }
                if ($data['type_seance'] !== 'TP' && $enLigneDemande && $disponibilite->modalite === 'PRESENTIEL') {
                    return response()->json(['message' => 'L’enseignant n’est pas disponible en ligne sur au moins une occurrence.'], 422);
                }
                if (!$enLigne && !$salle) {
                    return response()->json(['message' => 'Une salle doit être précisée pour les occurrences en présentiel.'], 422);
                }
                $effectifCible = $groupe ? $groupe->effectif : $promotion->effectif;
                if (!$enLigne && $salle->capacite < $effectifCible) {
                    return $this->conflit(
                        'CAPACITE',
                        'La capacité de la salle est inférieure à l’effectif concerné.'
                    );
                }

                $occurrences[] = [
                    'debut' => $debut,
                    'fin' => $fin,
                    'en_ligne' => $enLigne,
                    'salle_id' => $enLigne ? null : $salle->id,
                ];
                $heuresPlanifiees += $dureeOccurrence / 3600;
                $secondesRestantes -= $dureeOccurrence;
                $groupesCibles = $groupe ? [(int) $groupe->id] : [];
                if (StudentScheduleConflict::exists(
                    (int) $promotion->id,
                    $groupesCibles,
                    $debut->toIso8601String(),
                    $fin->toIso8601String()
                )) {
                    return $this->conflit(
                        'ETUDIANTS',
                        'Au moins un étudiant ciblé a déjà une séance sur une occurrence de la série.'
                    );
                }

                $dateOccurrence->addWeek();
            }

            $serie = SerieSeance::create([
                'jour_semaine' => $data['jour_semaine'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'date_debut' => $data['date_debut'],
                'type_seance' => $data['type_seance'],
                'module_id' => $module->id,
                'promotion_id' => $promotion->id,
                'groupe_id' => $groupe?->id,
            ]);

            $seances = collect($occurrences)->map(function (array $occurrence) use ($data, $emploi, $serie, $groupe) {
                $seance = Occupation::create([
                    'type' => 'SEANCE',
                    'debut' => $occurrence['debut'],
                    'fin' => $occurrence['fin'],
                    'statut' => 'CONFIRMEE',
                    'type_seance' => $data['type_seance'],
                    'en_ligne' => $occurrence['en_ligne'],
                    'module_id' => $data['module_id'],
                    'promotion_id' => $data['promotion_id'],
                    'edt_id' => $emploi->id,
                    'enseignant_id' => $data['enseignant_id'],
                    'serie_id' => $serie->id,
                    'salle_id' => $occurrence['salle_id'],
                ]);
                if ($groupe) {
                    $seance->groupes()->sync([$groupe->id]);
                }

                return $seance->load(['groupes']);
            });

            return response()->json([
                'serie_id' => (int) $serie->id,
                'nombre_seances' => $seances->count(),
                'heures_planifiees' => $heuresPlanifiees,
                'seances' => $seances->map(fn (Occupation $seance) => SeancePayload::seance($seance))->all(),
            ], 201);
        });
    }
}