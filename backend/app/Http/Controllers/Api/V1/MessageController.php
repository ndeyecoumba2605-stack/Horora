<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Api\Messagerie;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Modification, suppression, sondages et pièces jointes des messages. */
class MessageController extends Controller
{
    private const INLINE = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /** PATCH /messages/{id} {"contenu": "..."} : seul l'auteur modifie un message texte. */
    public function modifier(Request $request, int $id)
    {
        [$m, $c, , $moderateur] = $this->charger($request, $id);
        abort_unless((int) $m->auteur_id === (int) $request->user()->id && $m->type === 'TEXTE',
            403, 'Vous ne pouvez modifier que vos propres messages.');

        $contenu = trim((string) $request->input('contenu'));
        $request->merge(['contenu' => $contenu])->validate(['contenu' => ['nullable', 'string', 'max:2000']]);
        if ($contenu === '' && ! DB::table('piece_jointe')->where('message_id', $m->id)->exists()) {
            throw ValidationException::withMessages(['contenu' => ['Le message ne peut pas être vide.']]);
        }

        DB::table('message')->where('id', $m->id)->update(['contenu' => $contenu, 'modifie_at' => now(), 'maj_at' => $this->maintenant()]);

        return response()->json($this->payload($c, $m->id, $request, $moderateur));
    }

    /** DELETE /messages/{id} : l'auteur, ou le responsable dans le groupe de sa promotion. */
    public function supprimer(Request $request, int $id)
    {
        [$m, $c, , $moderateur] = $this->charger($request, $id);
        abort_unless((int) $m->auteur_id === (int) $request->user()->id || $moderateur,
            403, 'Vous ne pouvez pas supprimer ce message.');

        $chemins = DB::table('piece_jointe')->where('message_id', $m->id)->pluck('chemin')->all();
        DB::transaction(function () use ($m) {
            DB::table('piece_jointe')->where('message_id', $m->id)->delete();
            DB::table('sondage_vote')->where('message_id', $m->id)->delete();
            DB::table('sondage_option')->where('message_id', $m->id)->delete();
            DB::table('sondage')->where('message_id', $m->id)->delete();
            DB::table('message')->where('id', $m->id)->update([
                'contenu' => '', 'supprime_at' => now(), 'maj_at' => $this->maintenant(),
            ]);
        });
        Storage::disk('local')->delete($chemins);

        return response()->json($this->payload($c, $m->id, $request, $moderateur));
    }

    /** POST /conversations/{id}/sondages : le responsable lance un sondage dans le groupe de promotion. */
    public function creerSondage(Request $request, int $id)
    {
        $u = $request->user();
        $c = DB::table('conversation')->where('id', $id)->first();
        abort_unless($c, 404, 'Conversation introuvable.');
        $acces = Messagerie::acces($c, $u);
        abort_unless($acces && $acces['ecrire'], 403, 'Accès refusé à cette conversation.');
        abort_unless($c->type === 'GROUPE_PROMO', 422, 'Les sondages sont réservés aux groupes de promotion.');

        $request->merge(['question' => trim((string) $request->input('question'))]);
        $data = $request->validate([
            'question' => ['required', 'string', 'max:300'],
            'options' => ['required', 'array', 'min:2', 'max:8'],
            'options.*' => ['required', 'string', 'max:120', 'distinct'],
            'choix_multiple' => ['sometimes', 'boolean'],
            'cloture_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);

        $messageId = DB::transaction(function () use ($c, $u, $data) {
            $messageId = DB::table('message')->insertGetId([
                'conversation_id' => $c->id, 'auteur_id' => $u->id, 'type' => 'SONDAGE',
                'contenu' => $data['question'], 'created_at' => now(),
            ]);
            DB::table('sondage')->insert([
                'message_id' => $messageId, 'choix_multiple' => (bool) ($data['choix_multiple'] ?? false),
                'cloture_at' => $data['cloture_at'] ?? null,
            ]);
            foreach (array_values($data['options']) as $position => $libelle) {
                DB::table('sondage_option')->insert(['message_id' => $messageId, 'libelle' => trim($libelle), 'position' => $position]);
            }

            return $messageId;
        });
        DB::table('conversation')->where('id', $c->id)->update(['updated_at' => now()]);

        return response()->json($this->payload($c, $messageId, $request, Messagerie::estModerateur($c, $u)), 201);
    }

    /** POST /messages/{id}/vote {"option_ids": [3]} : remplace mon vote ; liste vide pour le retirer. */
    public function voter(Request $request, int $id)
    {
        [$m, $c, , $moderateur] = $this->charger($request, $id);
        abort_unless($m->type === 'SONDAGE', 422, 'Ce message n’est pas un sondage.');
        $data = $request->validate(['option_ids' => ['present', 'array'], 'option_ids.*' => ['integer', 'distinct']]);
        $u = $request->user();

        DB::transaction(function () use ($m, $data, $u) {
            // Verrou : deux votes simultanés du même utilisateur ne s'additionnent pas.
            DB::table('message')->where('id', $m->id)->lockForUpdate()->first();
            $sondage = DB::table('sondage')->where('message_id', $m->id)->first();
            if ($sondage->ferme || ($sondage->cloture_at && \Carbon\Carbon::parse($sondage->cloture_at)->isPast())) {
                throw ValidationException::withMessages(['option_ids' => ['Ce sondage est terminé.']]);
            }
            $valides = DB::table('sondage_option')->where('message_id', $m->id)->pluck('id')->all();
            if (array_diff($data['option_ids'], $valides) !== []) {
                throw ValidationException::withMessages(['option_ids' => ['Choix inconnu pour ce sondage.']]);
            }
            if (! $sondage->choix_multiple && count($data['option_ids']) > 1) {
                throw ValidationException::withMessages(['option_ids' => ['Un seul choix est possible.']]);
            }

            DB::table('sondage_vote')->where('message_id', $m->id)->where('utilisateur_id', $u->id)->delete();
            foreach ($data['option_ids'] as $optionId) {
                DB::table('sondage_vote')->insert(['option_id' => $optionId, 'utilisateur_id' => $u->id, 'message_id' => $m->id]);
            }
            DB::table('message')->where('id', $m->id)->update(['maj_at' => $this->maintenant()]);
        });

        return response()->json($this->payload($c, $m->id, $request, $moderateur));
    }

    /** POST /messages/{id}/cloturer */
    public function cloturer(Request $request, int $id)
    {
        [$m, $c, , $moderateur] = $this->charger($request, $id);
        abort_unless($m->type === 'SONDAGE', 422, 'Ce message n’est pas un sondage.');
        abort_unless((int) $m->auteur_id === (int) $request->user()->id || $moderateur, 403, 'Vous ne pouvez pas clore ce sondage.');

        DB::table('sondage')->where('message_id', $m->id)->update(['ferme' => true]);
        DB::table('message')->where('id', $m->id)->update(['maj_at' => $this->maintenant()]);

        return response()->json($this->payload($c, $m->id, $request, $moderateur));
    }

    /** GET /pieces-jointes/{id}[?inline=1] */
    public function fichier(Request $request, int $id)
    {
        $piece = DB::table('piece_jointe')->where('id', $id)->first();
        abort_unless($piece, 404, 'Fichier introuvable.');
        $this->charger($request, (int) $piece->message_id);
        abort_unless(Storage::disk('local')->exists($piece->chemin), 404, 'Fichier introuvable.');

        // Seuls les formats sûrs s'affichent dans la page ; le reste se télécharge.
        $inline = $request->boolean('inline') && in_array($piece->type_mime, self::INLINE, true);

        $headers = [
            'Content-Type' => $piece->type_mime,
            'X-Content-Type-Options' => 'nosniff',
        ];
        $path = Storage::disk('local')->path($piece->chemin);

        return $inline
            ? response()->file($path, $headers)
            : response()->download($path, $piece->nom, $headers);
    }

    // ----- Outils -----

    /** @return array{object, object, array, bool} message, conversation, accès, modérateur */
    private function charger(Request $request, int $messageId): array
    {
        $m = DB::table('message')->where('id', $messageId)->first();
        abort_unless($m && $m->supprime_at === null, 404, 'Message introuvable.');
        $c = DB::table('conversation')->where('id', $m->conversation_id)->first();
        $acces = Messagerie::acces($c, $request->user());
        abort_unless($acces, 403, 'Accès refusé à cette conversation.');

        return [$m, $c, $acces, Messagerie::estModerateur($c, $request->user())];
    }

    private function payload(object $c, int $messageId, Request $request, bool $moderateur): array
    {
        $ligne = Messagerie::lignes($c->id)->where('m.id', $messageId)->first();

        return Messagerie::formater([$ligne], $request->user(), $moderateur)[0];
    }

    private function maintenant(): string
    {
        return now()->format('Y-m-d H:i:s.u');
    }
}