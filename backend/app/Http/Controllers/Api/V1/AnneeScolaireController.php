<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Promotion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AnneeScolaireController extends Controller
{
    /** GET /annees-scolaires?promotion_id= */
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE'], true), 403, 'Accès refusé.');
        $filtre = $request->validate(['promotion_id' => ['sometimes', 'integer']]);

        $annees = $this->requete()
            ->when($user->role === 'RESPONSABLE', fn ($q) => $q->where('f.responsable_id', $user->id))
            ->when($filtre['promotion_id'] ?? null, fn ($q, $id) => $q->where('a.promotion_id', $id))
            ->orderByDesc('a.date_debut')
            ->get()
            ->map(fn ($a) => $this->payload($a));

        return response()->json(['data' => $annees]);
    }

    public function store(Request $request)
    {
        $this->administrateur($request);
        $data = $request->validate([
            'promotion_id' => ['required', 'integer', 'exists:promotion,id'],
            'libelle' => ['sometimes', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'date_debut' => ['required', 'date_format:Y-m-d'],
            'date_fin_estimee' => ['required', 'date_format:Y-m-d', 'after:date_debut'],
        ]);
        $promotion = Promotion::findOrFail($data['promotion_id']);
        $data['libelle'] ??= $promotion->annee;

        $id = DB::transaction(function () use ($data) {
            Promotion::whereKey($data['promotion_id'])->lockForUpdate()->first();
            $existantes = DB::table('annees_scolaires')->where('promotion_id', $data['promotion_id']);
            if ((clone $existantes)->where('statut', 'OUVERTE')->exists()) {
                throw ValidationException::withMessages(['promotion_id' => ['Cette promotion a déjà une année ouverte. Clôturez-la d’abord.']]);
            }
            if ($existantes->where('libelle', $data['libelle'])->exists()) {
                throw ValidationException::withMessages(['libelle' => ['Cette année existe déjà pour la promotion.']]);
            }

            return DB::table('annees_scolaires')->insertGetId($data + [
                'statut' => 'OUVERTE', 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        return response()->json($this->payload($this->requete()->where('a.id', $id)->first()), 201);
    }

    public function update(Request $request, int $id)
    {
        $this->administrateur($request);
        $data = $request->validate([
            'date_fin_estimee' => ['sometimes', 'date_format:Y-m-d'],
            'statut' => ['sometimes', Rule::in(['OUVERTE', 'CLOTUREE'])],
        ]);
        abort_if($data === [], 422, 'Aucune modification fournie.');

        DB::transaction(function () use ($id, $data) {
            $annee = DB::table('annees_scolaires')->where('id', $id)->lockForUpdate()->first();
            abort_unless($annee, 404, 'Année scolaire introuvable.');

            if (isset($data['date_fin_estimee'])) {
                if ($data['date_fin_estimee'] <= substr($annee->date_debut, 0, 10)) {
                    throw ValidationException::withMessages(['date_fin_estimee' => ['La fin doit suivre le début.']]);
                }
                // Seulement les séances situées entre la nouvelle et l'ancienne fin.
                $gen = DB::table('occupation')
                    ->where('type', 'SEANCE')->where('statut', '!=', 'ANNULEE')
                    ->where('promotion_id', $annee->promotion_id)
                    ->whereDate('debut', '>', $data['date_fin_estimee'])
                    ->whereDate('debut', '<=', substr($annee->date_fin_estimee, 0, 10))
                    ->count();
                if ($gen > 0) {
                    throw ValidationException::withMessages(['date_fin_estimee' => ["$gen séance(s) sont programmées après cette date."]]);
                }
            }
            if (($data['statut'] ?? null) === 'OUVERTE' && DB::table('annees_scolaires')
                ->where('promotion_id', $annee->promotion_id)->where('id', '!=', $id)->where('statut', 'OUVERTE')->exists()) {
                throw ValidationException::withMessages(['statut' => ['Une autre année est déjà ouverte.']]);
            }

            DB::table('annees_scolaires')->where('id', $id)->update($data + ['updated_at' => now()]);
        });

        return response()->json($this->payload($this->requete()->where('a.id', $id)->first()));
    }

    private function administrateur(Request $request): void
    {
        abort_unless($request->user()->role === 'ADMINISTRATEUR', 403, 'Réservé à l’administrateur.');
    }

    private function requete()
    {
        return DB::table('annees_scolaires as a')
            ->join('promotion as p', 'p.id', '=', 'a.promotion_id')
            ->join('filiere as f', 'f.id', '=', 'p.filiere_id')
            ->select('a.*', 'p.filiere_id', 'p.nom as promotion');
    }

    private function payload(object $a): array
    {
        return [
            'id' => (int) $a->id,
            'filiere_id' => (int) $a->filiere_id,
            'promotion_id' => (int) $a->promotion_id,
            'promotion' => $a->promotion,
            'libelle' => $a->libelle,
            'date_debut' => substr($a->date_debut, 0, 10),
            'date_fin_estimee' => substr($a->date_fin_estimee, 0, 10),
            'statut' => $a->statut,
        ];
    }
}