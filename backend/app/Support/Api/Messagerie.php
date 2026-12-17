<?php

namespace App\Support\Api;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class Messagerie
{
    public const TYPES = ['RESP_PROF', 'GROUPE_PROMO', 'DELEGUE_PROF'];

    public static function nom(?object $u): ?string
    {
        return $u ? trim(($u->prenom ?? '').' '.$u->nom) : null;
    }

    public static function promotion(int $id): ?object
    {
        return DB::table('promotion as p')
            ->join('filiere as f', 'f.id', '=', 'p.filiere_id')
            ->where('p.id', $id)
            ->first(['p.id', 'p.nom', 'p.delegue_id', 'p.filiere_id', 'f.responsable_id', 'f.code as filiere']);
    }

    /** @return int[] */
    public static function filieresGerees(User $u): array
    {
        return $u->role === 'RESPONSABLE'
            ? DB::table('filiere')->where('responsable_id', $u->id)->pluck('id')->all()
            : [];
    }

    /** @return int[] */
    public static function promotionsGerees(User $u): array
    {
        return DB::table('promotion')->whereIn('filiere_id', self::filieresGerees($u))->pluck('id')->all();
    }

    /** Filières où l'enseignant est habilité sur un module ou a une séance. */
    public static function filieresDeEnseignant(int $enseignantId): array
    {
        $habilitations = DB::table('enseignant_module as em')->join('module as m', 'm.id', '=', 'em.module_id')
            ->where('em.enseignant_id', $enseignantId)->pluck('m.filiere_id');
        $seances = DB::table('occupation as o')->join('emploi_du_temps as e', 'e.id', '=', 'o.edt_id')
            ->where('o.type', 'SEANCE')->where('o.statut', '!=', 'ANNULEE')
            ->where('o.enseignant_id', $enseignantId)->pluck('e.filiere_id');

        return $habilitations->merge($seances)->unique()->values()->all();
    }

    public static function enseignantsDeFiliere(array $filiereIds)
    {
        $habilitations = DB::table('enseignant_module as em')->join('module as m', 'm.id', '=', 'em.module_id')
            ->whereIn('m.filiere_id', $filiereIds)->select('em.enseignant_id');
        $seances = DB::table('occupation as o')->join('emploi_du_temps as e', 'e.id', '=', 'o.edt_id')
            ->where('o.type', 'SEANCE')->where('o.statut', '!=', 'ANNULEE')->whereNotNull('o.enseignant_id')
            ->whereIn('e.filiere_id', $filiereIds)->select('o.enseignant_id');

        return DB::table('utilisateur')->where('role', 'ENSEIGNANT')->where('actif', true)
            ->where(fn ($q) => $q->whereIn('id', $habilitations)->orWhereIn('id', $seances))
            ->orderBy('nom')->orderBy('prenom')->get(['id', 'nom', 'prenom']);
    }

    public static function estEtudiantActif(User $u): bool
    {
        return $u->role === 'ETUDIANT' && $u->actif && $u->promotion_id;
    }

    /** Conversations visibles par l'utilisateur. Les droits des groupes et des délégués suivent la base. */
    public static function accessibles(User $u): Builder
    {
        $promosGroupe = self::estEtudiantActif($u) ? [(int) $u->promotion_id] : self::promotionsGerees($u);
        $promosDelegue = self::estEtudiantActif($u)
            ? DB::table('promotion')->where('delegue_id', $u->id)->pluck('id')->all()
            : [];

        return DB::table('conversation as c')->where(function ($w) use ($u, $promosGroupe, $promosDelegue) {
            $w->where(fn ($x) => $x->where('c.type', 'RESP_PROF')->whereIn('c.id',
                DB::table('conversation_participant')->where('utilisateur_id', $u->id)->select('conversation_id')))
                ->orWhere(fn ($x) => $x->where('c.type', 'GROUPE_PROMO')->whereIn('c.promotion_id', $promosGroupe))
                ->orWhere(fn ($x) => $x->where('c.type', 'DELEGUE_PROF')->where(
                    fn ($y) => $y->where('c.enseignant_id', $u->id)->orWhereIn('c.promotion_id', $promosDelegue)
                ));
        });
    }

    /** Retourne ['ecrire' => bool] si l'accès est permis, sinon null. */
    public static function acces(object $c, User $u): ?array
    {
        return match ($c->type) {
            'RESP_PROF' => DB::table('conversation_participant')
                ->where('conversation_id', $c->id)->where('utilisateur_id', $u->id)->exists() ? ['ecrire' => true] : null,
            'GROUPE_PROMO' => self::accesGroupe($c, $u),
            'DELEGUE_PROF' => self::accesDelegue($c, $u),
            default => null,
        };
    }

    private static function accesGroupe(object $c, User $u): ?array
    {
        $promotion = self::promotion((int) $c->promotion_id);
        if (! $promotion) {
            return null;
        }
        if ($u->role === 'RESPONSABLE' && (int) $promotion->responsable_id === (int) $u->id) {
            return ['ecrire' => true];
        }
        // Les étudiants lisent les annonces, sans répondre.
        if (self::estEtudiantActif($u) && (int) $u->promotion_id === (int) $c->promotion_id) {
            return ['ecrire' => false];
        }

        return null;
    }

    private static function accesDelegue(object $c, User $u): ?array
    {
        if ($u->role === 'ENSEIGNANT' && (int) $c->enseignant_id === (int) $u->id) {
            return ['ecrire' => true];
        }
        $promotion = self::promotion((int) $c->promotion_id);
        if ($promotion && self::estEtudiantActif($u) && (int) $promotion->delegue_id === (int) $u->id
            && (int) $u->promotion_id === (int) $c->promotion_id) {
            return ['ecrire' => true];
        }

        return null;
    }

    /** Le responsable de la filière modère le groupe de sa promotion. */
    public static function estModerateur(object $c, User $u): bool
    {
        if ($c->type !== 'GROUPE_PROMO' || $u->role !== 'RESPONSABLE') {
            return false;
        }

        return (int) self::promotion((int) $c->promotion_id)?->responsable_id === (int) $u->id;
    }

    /** Requête de base des messages avec leur auteur. */
    public static function lignes(int $conversationId): Builder
    {
        return DB::table('message as m')->leftJoin('utilisateur as a', 'a.id', '=', 'm.auteur_id')
            ->where('m.conversation_id', $conversationId)
            ->select('m.*', 'a.nom', 'a.prenom', 'a.role');
    }

    public static function iso($date): ?string
    {
        return $date ? \Carbon\Carbon::parse($date)->utc()->format('Y-m-d\TH:i:s.u\Z') : null;
    }

    /** Messages prêts pour l'API : pièces jointes, sondage, droits de modification. */
    public static function formater(iterable $lignes, User $u, bool $moderateur): array
    {
        $lignes = collect($lignes);
        $ids = $lignes->pluck('id')->all();
        $pieces = DB::table('piece_jointe')->whereIn('message_id', $ids)->orderBy('id')->get()->groupBy('message_id');
        $sondages = DB::table('sondage')->whereIn('message_id', $ids)->get()->keyBy('message_id');
        $options = DB::table('sondage_option as o')
            ->leftJoin('sondage_vote as v', 'v.option_id', '=', 'o.id')
            ->whereIn('o.message_id', $ids)
            ->groupBy('o.id', 'o.message_id', 'o.libelle', 'o.position')->orderBy('o.position')
            ->selectRaw('o.id, o.message_id, o.libelle, COUNT(v.option_id) as votes')->get()->groupBy('message_id');
        $mesVotes = DB::table('sondage_vote')->whereIn('message_id', $ids)->where('utilisateur_id', $u->id)
            ->get()->groupBy('message_id');
        $votants = DB::table('sondage_vote')->whereIn('message_id', $ids)
            ->groupBy('message_id')->selectRaw('message_id, COUNT(DISTINCT utilisateur_id) as n')->pluck('n', 'message_id');

        return $lignes->map(function ($m) use ($u, $moderateur, $pieces, $sondages, $options, $mesVotes, $votants) {
            $supprime = $m->supprime_at !== null;
            $mien = (int) $m->auteur_id === (int) $u->id;
            $sondage = $sondages->get($m->id);
            $ferme = $sondage && ($sondage->ferme || ($sondage->cloture_at && \Carbon\Carbon::parse($sondage->cloture_at)->isPast()));

            return [
                'id' => (int) $m->id,
                'type' => $m->type,
                'contenu' => $supprime ? null : $m->contenu,
                'supprime' => $supprime,
                'modifie' => $m->modifie_at !== null && ! $supprime,
                'date' => self::iso($m->created_at),
                'mien' => $mien,
                'auteur' => $m->auteur_id ? ['id' => (int) $m->auteur_id, 'nom' => self::nom($m), 'role' => $m->role] : null,
                'peut_modifier' => $mien && ! $supprime && $m->type === 'TEXTE',
                'peut_supprimer' => ($mien || $moderateur) && ! $supprime,
                'pieces_jointes' => $supprime ? [] : $pieces->get($m->id, collect())->map(fn ($p) => [
                    'id' => (int) $p->id, 'nom' => $p->nom, 'type_mime' => $p->type_mime, 'taille' => (int) $p->taille,
                    'url' => '/api/v1/pieces-jointes/'.$p->id,
                ])->values()->all(),
                'sondage' => ($sondage && ! $supprime) ? [
                    'choix_multiple' => (bool) $sondage->choix_multiple,
                    'ferme' => (bool) $ferme,
                    'cloture_at' => self::iso($sondage->cloture_at),
                    'total_votants' => (int) ($votants[$m->id] ?? 0),
                    'mes_votes' => $mesVotes->get($m->id, collect())->pluck('option_id')->map(fn ($x) => (int) $x)->values()->all(),
                    'peut_cloturer' => ! $ferme && ($mien || $moderateur),
                    'options' => $options->get($m->id, collect())->map(fn ($o) => [
                        'id' => (int) $o->id, 'libelle' => $o->libelle, 'votes' => (int) $o->votes,
                    ])->values()->all(),
                ] : null,
            ];
        })->values()->all();
    }
}