<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Filiere;
use App\Models\Promotion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FiliereEtudiantController extends Controller
{
    /** GET /filieres/{id}/etudiants?promotion_id=&groupe_id=&actif= */
    public function index(Request $request, int $id)
    {
        $this->autoriser($request, Filiere::findOrFail($id));
        $filtre = $request->validate([
            'promotion_id' => ['sometimes', 'integer'],
            'groupe_id' => ['sometimes', 'integer'],
            'actif' => ['sometimes', 'boolean'],
        ]);

        $etudiants = DB::table('utilisateur as u')
            ->join('promotion as p', 'p.id', '=', 'u.promotion_id')
            ->where('p.filiere_id', $id)
            ->where('u.role', 'ETUDIANT')
            ->when(isset($filtre['promotion_id']), fn ($q) => $q->where('p.id', $filtre['promotion_id']))
            ->when(isset($filtre['actif']), fn ($q) => $q->where('u.actif', $request->boolean('actif')))
            ->when(isset($filtre['groupe_id']), fn ($q) => $q->whereIn('u.id', DB::table('etudiant_groupe')
                ->where('groupe_id', $filtre['groupe_id'])->select('utilisateur_id')))
            ->orderBy('u.nom')->orderBy('u.prenom')
            ->get(['u.id', 'u.nom', 'u.prenom', 'u.email', 'u.matricule', 'u.actif', 'p.id as promotion_id', 'p.nom as promotion', 'p.delegue_id']);

        $groupes = DB::table('etudiant_groupe as eg')
            ->join('groupe as g', 'g.id', '=', 'eg.groupe_id')
            ->whereIn('eg.utilisateur_id', $etudiants->pluck('id'))
            ->get(['eg.utilisateur_id', 'g.id', 'g.nom'])
            ->groupBy('utilisateur_id');

        return response()->json(['data' => $etudiants->map(fn ($e) => [
            'id' => (int) $e->id,
            'nom' => $e->nom,
            'prenom' => $e->prenom,
            'email' => $e->email,
            'matricule' => $e->matricule,
            'actif' => (bool) $e->actif,
            'promotion_id' => (int) $e->promotion_id,
            'promotion' => $e->promotion,
            'delegue' => (int) $e->delegue_id === (int) $e->id,
            'groupes' => $groupes->get($e->id, collect())
                ->map(fn ($g) => ['id' => (int) $g->id, 'nom' => $g->nom])->values(),
        ])]);
    }

    /** PATCH /promotions/{id}/delegue {"etudiant_id": 5 ou null} */
    public function delegue(Request $request, int $id)
    {
        $promotion = Promotion::findOrFail($id);
        $this->autoriser($request, $promotion->filiere);
        $data = $request->validate(['etudiant_id' => ['present', 'nullable', 'integer']]);

        if ($data['etudiant_id'] !== null && ! DB::table('utilisateur')
            ->where('id', $data['etudiant_id'])->where('role', 'ETUDIANT')
            ->where('actif', true)->where('promotion_id', $id)->exists()) {
            throw ValidationException::withMessages(['etudiant_id' => ['Choisissez un étudiant actif de cette promotion.']]);
        }

        DB::table('promotion')->where('id', $id)->update(['delegue_id' => $data['etudiant_id']]);

        return response()->json(['promotion_id' => $id, 'delegue_id' => $data['etudiant_id']]);
    }

    private function autoriser(Request $request, Filiere $filiere): void
    {
        $user = $request->user();
        abort_unless(
            $user->role === 'ADMINISTRATEUR'
                || ($user->role === 'RESPONSABLE' && $filiere->responsable_id == $user->id),
            403,
            'Vous ne gérez pas cette filière.'
        );
    }
}