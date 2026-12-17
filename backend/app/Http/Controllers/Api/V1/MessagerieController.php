<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Api\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MessagerieController extends Controller
{
    public const MAX_FICHIERS = 3;

    public const MAX_KO = 5120;

    public const EXTENSIONS = 'pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,ppt,pptx,txt,csv';

    /** GET /messagerie/contacts : avec qui l'utilisateur peut démarrer une conversation. */
    public function contacts(Request $request)
    {
        $u = $request->user();
        $contacts = [];

        if ($u->role === 'RESPONSABLE') {
            foreach (Messagerie::enseignantsDeFiliere(Messagerie::filieresGerees($u)) as $e) {
                $contacts[] = ['type' => 'RESP_PROF', 'utilisateur_id' => (int) $e->id, 'libelle' => Messagerie::nom($e)];
            }
            foreach (DB::table('promotion')->whereIn('id', Messagerie::promotionsGerees($u))->orderBy('nom')->get() as $p) {
                $contacts[] = ['type' => 'GROUPE_PROMO', 'promotion_id' => (int) $p->id, 'libelle' => "Promotion {$p->nom}"];
            }
        } elseif ($u->role === 'ENSEIGNANT') {
            $responsables = DB::table('filiere')->whereIn('id', Messagerie::filieresDeEnseignant($u->id))
                ->whereNotNull('responsable_id')->pluck('responsable_id');
            foreach (DB::table('utilisateur')->whereIn('id', $responsables)->where('actif', true)->get(['id', 'nom', 'prenom']) as $r) {
                $contacts[] = ['type' => 'RESP_PROF', 'utilisateur_id' => (int) $r->id, 'libelle' => Messagerie::nom($r)];
            }
        } elseif (Messagerie::estEtudiantActif($u)) {
            $promotion = Messagerie::promotion((int) $u->promotion_id);
            if ($promotion && (int) $promotion->delegue_id === (int) $u->id) {
                foreach (Messagerie::enseignantsDeFiliere([$promotion->filiere_id]) as $e) {
                    $contacts[] = [
                        'type' => 'DELEGUE_PROF', 'promotion_id' => (int) $promotion->id,
                        'enseignant_id' => (int) $e->id, 'libelle' => Messagerie::nom($e),
                    ];
                }
            }
        }

        return response()->json(['data' => $contacts]);
    }

    /** GET /conversations */
    public function index(Request $request)
    {
        $u = $request->user();
        $conversations = Messagerie::accessibles($u)->get(['c.*']);

        return response()->json([
            'data' => $this->payloads($conversations->all(), $u)->sortByDesc('dernier_id')->values(),
        ]);
    }

    /** POST /conversations : crée la conversation, ou renvoie celle qui existe déjà. */
    public function store(Request $request)
    {
        $u = $request->user();
        $data = $request->validate([
            'type' => ['required', Rule::in(Messagerie::TYPES)],
            'utilisateur_id' => ['required_if:type,RESP_PROF', 'nullable', 'integer'],
            'promotion_id' => ['required_unless:type,RESP_PROF', 'nullable', 'integer', 'exists:promotion,id'],
            'enseignant_id' => ['required_if:type,DELEGUE_PROF', 'nullable', 'integer'],
        ]);

        [$cle, $promotionId, $enseignantId, $participants] = match ($data['type']) {
            'RESP_PROF' => $this->preparerRespProf($u, (int) $data['utilisateur_id']),
            'GROUPE_PROMO' => $this->preparerGroupe($u, (int) $data['promotion_id']),
            'DELEGUE_PROF' => $this->preparerDelegue($u, (int) $data['promotion_id'], (int) $data['enseignant_id']),
        };

        $cree = DB::table('conversation')->insertOrIgnore([
            'type' => $data['type'], 'cle' => $cle, 'promotion_id' => $promotionId, 'enseignant_id' => $enseignantId,
            'createur_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
        ]) === 1;
        $conversation = DB::table('conversation')->where('cle', $cle)->first();
        foreach ($participants as $id) {
            DB::table('conversation_participant')->insertOrIgnore(['conversation_id' => $conversation->id, 'utilisateur_id' => $id]);
        }

        return response()->json($this->payloads([$conversation], $u)->first(), $cree ? 201 : 200);
    }

    /** GET /conversations/{id}/messages?apres_id=&avant_id=&limite=&depuis= */
    public function messages(Request $request, int $id)
    {
        [$conversation, $acces] = $this->charger($request, $id);
        $f = $request->validate([
            'apres_id' => ['sometimes', 'integer', 'min:0'],
            'avant_id' => ['sometimes', 'integer', 'min:1'],
            'limite' => ['sometimes', 'integer', 'between:1,100'],
            'depuis' => ['sometimes', 'date'],
        ]);
        $limite = $f['limite'] ?? 50;
        $u = $request->user();
        $moderateur = Messagerie::estModerateur($conversation, $u);
        $maintenant = Messagerie::iso(now());

        if (isset($f['apres_id'])) {
            // Actualisation : les nouveaux messages, et ce qui a changé dans les anciens.
            $nouveaux = Messagerie::lignes($conversation->id)->where('m.id', '>', $f['apres_id'])->orderBy('m.id')->limit($limite)->get();
            $modifies = isset($f['depuis'])
                ? Messagerie::lignes($conversation->id)->where('m.id', '<=', $f['apres_id'])
                    ->where('m.maj_at', '>', \Carbon\Carbon::parse($f['depuis']))->orderBy('m.id')->get()
                : collect();
        } else {
            $nouveaux = Messagerie::lignes($conversation->id)
                ->when($f['avant_id'] ?? null, fn ($q, $avant) => $q->where('m.id', '<', $avant))
                ->orderByDesc('m.id')->limit($limite)->get()->reverse()->values();
            $modifies = collect();
        }

        return response()->json([
            'data' => Messagerie::formater($nouveaux, $u, $moderateur),
            'modifies' => Messagerie::formater($modifies, $u, $moderateur),
            'peut_ecrire' => $acces['ecrire'],
            // À renvoyer dans "depuis" au prochain appel.
            'serveur_at' => $maintenant,
        ]);
    }

    /** POST /conversations/{id}/messages (texte et/ou fichiers : multipart/form-data) */
    public function envoyer(Request $request, int $id)
    {
        [$conversation, $acces] = $this->charger($request, $id);
        abort_unless($acces['ecrire'], 403, 'Vous ne pouvez pas écrire dans cette conversation.');

        $request->merge(['contenu' => trim((string) $request->input('contenu'))])->validate([
            'contenu' => ['nullable', 'string', 'max:2000'],
            'fichiers' => ['sometimes', 'array', 'max:'.self::MAX_FICHIERS],
            'fichiers.*' => ['file', 'max:'.self::MAX_KO, 'mimes:'.self::EXTENSIONS],
        ]);
        $fichiers = $request->file('fichiers', []);
        if ($request->input('contenu') === '' && $fichiers === []) {
            throw ValidationException::withMessages(['contenu' => ['Écrivez un message ou joignez un fichier.']]);
        }

        $u = $request->user();
        $messageId = DB::transaction(function () use ($conversation, $u, $request, $fichiers) {
            $messageId = DB::table('message')->insertGetId([
                'conversation_id' => $conversation->id, 'auteur_id' => $u->id,
                'contenu' => (string) $request->input('contenu'), 'created_at' => now(),
            ]);
            foreach ($fichiers as $fichier) {
                $chemin = $fichier->storeAs("messagerie/{$conversation->id}", Str::uuid().'.'.$fichier->extension(), 'local');
                DB::table('piece_jointe')->insert([
                    'message_id' => $messageId,
                    'nom' => mb_substr(basename(str_replace('\\', '/', $fichier->getClientOriginalName())), 0, 190),
                    'chemin' => $chemin, 'type_mime' => (string) $fichier->getMimeType(), 'taille' => $fichier->getSize(),
                ]);
            }

            return $messageId;
        });
        DB::table('conversation')->where('id', $conversation->id)->update(['updated_at' => now()]);
        $this->marquerLu($conversation->id, $u->id, $messageId);

        $m = Messagerie::lignes($conversation->id)->where('m.id', $messageId)->first();

        return response()->json(Messagerie::formater([$m], $u, Messagerie::estModerateur($conversation, $u))[0], 201);
    }

    /** POST /conversations/{id}/lu */
    public function lu(Request $request, int $id)
    {
        [$conversation] = $this->charger($request, $id);
        $dernier = (int) DB::table('message')->where('conversation_id', $conversation->id)->max('id');
        $this->marquerLu($conversation->id, $request->user()->id, $dernier);

        return response()->json(['lu_jusqua' => $dernier]);
    }

    /** GET /conversations/non-lus : léger, prévu pour l'actualisation régulière du badge. */
    public function nonLus(Request $request)
    {
        $conversations = Messagerie::accessibles($request->user())->get(['c.*']);
        $payloads = $this->payloads($conversations->all(), $request->user());

        return response()->json(['total' => (int) $payloads->sum('non_lus')]);
    }

    // ----- Création : règles par type -----

    private function preparerRespProf($u, int $autreId): array
    {
        $autre = DB::table('utilisateur')->where('id', $autreId)->where('actif', true)->first();
        $permis = false;

        if ($u->role === 'RESPONSABLE' && $autre?->role === 'ENSEIGNANT') {
            $permis = Messagerie::enseignantsDeFiliere(Messagerie::filieresGerees($u))->contains('id', $autreId);
        } elseif ($u->role === 'ENSEIGNANT' && $autre?->role === 'RESPONSABLE') {
            $permis = DB::table('filiere')->whereIn('id', Messagerie::filieresDeEnseignant($u->id))
                ->where('responsable_id', $autreId)->exists();
        }
        abort_unless($permis, 403, 'Vous ne pouvez pas écrire à cette personne.');

        return ['RP:'.min($u->id, $autreId).':'.max($u->id, $autreId), null, null, [$u->id, $autreId]];
    }

    private function preparerGroupe($u, int $promotionId): array
    {
        $promotion = Messagerie::promotion($promotionId);
        abort_unless($u->role === 'RESPONSABLE' && (int) $promotion?->responsable_id === (int) $u->id,
            403, 'Seul le responsable de la filière crée le groupe de la promotion.');

        return ["GP:$promotionId", $promotionId, null, [$u->id]];
    }

    private function preparerDelegue($u, int $promotionId, int $enseignantId): array
    {
        $promotion = Messagerie::promotion($promotionId);
        abort_unless(Messagerie::estEtudiantActif($u) && (int) $u->promotion_id === $promotionId
            && (int) $promotion?->delegue_id === (int) $u->id, 403, 'Seul le délégué de la promotion peut écrire ici.');
        if (! Messagerie::enseignantsDeFiliere([$promotion->filiere_id])->contains('id', $enseignantId)) {
            throw ValidationException::withMessages(['enseignant_id' => ['Cet enseignant n’intervient pas dans votre filière.']]);
        }

        return ["DP:$promotionId:$enseignantId", $promotionId, $enseignantId, []];
    }

    // ----- Lecture -----

    private function charger(Request $request, int $id): array
    {
        $conversation = DB::table('conversation')->where('id', $id)->first();
        abort_unless($conversation, 404, 'Conversation introuvable.');
        $acces = Messagerie::acces($conversation, $request->user());
        abort_unless($acces, 403, 'Accès refusé à cette conversation.');

        return [$conversation, $acces];
    }

    private function marquerLu(int $conversationId, int $userId, int $dernier): void
    {
        DB::table('conversation_participant')->insertOrIgnore(
            ['conversation_id' => $conversationId, 'utilisateur_id' => $userId, 'lu_jusqua' => $dernier]
        );
        DB::table('conversation_participant')->where('conversation_id', $conversationId)->where('utilisateur_id', $userId)
            ->where(fn ($q) => $q->whereNull('lu_jusqua')->orWhere('lu_jusqua', '<', $dernier))
            ->update(['lu_jusqua' => $dernier]);
    }

    /** Prépare titres, dernier message et non lus pour une liste de conversations. */
    private function payloads(array $conversations, $u)
    {
        if ($conversations === []) {
            return collect();
        }
        $ids = array_map(fn ($c) => $c->id, $conversations);

        $derniers = DB::table('message as m')->join('utilisateur as a', 'a.id', '=', 'm.auteur_id')
            ->whereIn('m.id', DB::table('message')->whereIn('conversation_id', $ids)->groupBy('conversation_id')->selectRaw('MAX(id)'))
            ->get(['m.id', 'm.conversation_id', 'm.contenu', 'm.type', 'm.supprime_at', 'm.created_at', 'a.nom', 'a.prenom'])->keyBy('conversation_id');
        $nonLus = DB::table('message as m')
            ->leftJoin('conversation_participant as cp', fn ($j) => $j->on('cp.conversation_id', '=', 'm.conversation_id')->where('cp.utilisateur_id', $u->id))
            ->whereIn('m.conversation_id', $ids)->where('m.auteur_id', '!=', $u->id)->whereNull('m.supprime_at')
            ->whereColumn('m.id', '>', DB::raw('COALESCE(cp.lu_jusqua, 0)'))
            ->groupBy('m.conversation_id')->selectRaw('m.conversation_id, COUNT(*) as n')->pluck('n', 'conversation_id');

        $utilisateurs = DB::table('utilisateur')->whereIn('id', array_filter(array_merge(
            array_map(fn ($c) => $c->enseignant_id, $conversations),
            DB::table('conversation_participant')->whereIn('conversation_id', $ids)->pluck('utilisateur_id')->all()
        )))->get(['id', 'nom', 'prenom'])->keyBy('id');
        $promotions = DB::table('promotion')->whereIn('id', array_filter(array_map(fn ($c) => $c->promotion_id, $conversations)))
            ->get(['id', 'nom', 'delegue_id'])->keyBy('id');
        $pairs = DB::table('conversation_participant')->whereIn('conversation_id', $ids)->get()->groupBy('conversation_id');

        return collect($conversations)->map(function ($c) use ($u, $derniers, $nonLus, $utilisateurs, $promotions, $pairs) {
            $acces = Messagerie::acces($c, $u);
            $promotion = $promotions->get($c->promotion_id);
            $titre = match ($c->type) {
                'RESP_PROF' => Messagerie::nom($utilisateurs->get(
                    optional($pairs->get($c->id))->firstWhere(fn ($p) => (int) $p->utilisateur_id !== (int) $u->id)?->utilisateur_id)),
                'GROUPE_PROMO' => 'Promotion '.$promotion?->nom,
                default => $u->role === 'ENSEIGNANT'
                    ? 'Délégué de '.$promotion?->nom.' : '.Messagerie::nom($utilisateurs->get($promotion?->delegue_id))
                    : Messagerie::nom($utilisateurs->get($c->enseignant_id)),
            };
            $dernier = $derniers->get($c->id);

            return [
                'id' => (int) $c->id,
                'type' => $c->type,
                'titre' => $titre,
                'promotion_id' => $c->promotion_id ? (int) $c->promotion_id : null,
                'peut_ecrire' => (bool) ($acces['ecrire'] ?? false),
                'non_lus' => (int) ($nonLus[$c->id] ?? 0),
                'dernier_id' => (int) ($dernier->id ?? 0),
                'dernier_message' => $dernier ? [
                    'contenu' => $this->apercu($dernier),
                    'auteur' => Messagerie::nom($dernier),
                    'date' => \Carbon\Carbon::parse($dernier->created_at)->utc()->toIso8601String(),
                ] : null,
            ];
        });
    }

    private function apercu(object $m): string
    {
        return match (true) {
            $m->supprime_at !== null => 'Message supprimé',
            $m->type === 'SONDAGE' => 'Sondage : '.mb_strimwidth($m->contenu, 0, 60, '…'),
            $m->contenu === '' => 'Pièce jointe',
            default => mb_strimwidth($m->contenu, 0, 80, '…'),
        };
    }
}