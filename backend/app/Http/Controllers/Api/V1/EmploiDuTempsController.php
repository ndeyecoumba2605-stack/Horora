<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\EmploiDuTemps;
use App\Models\Filiere;
use App\Models\Occupation;
use App\Models\SerieSeance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class EmploiDuTempsController extends Controller
{
    /**
     * Lister les emplois du temps.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT'
        ])) {
            return response()->json([
                'message' => 'Accès interdit.'
            ], 403);
        }

        $query = EmploiDuTemps::with('filiere');

        // Les enseignants et étudiants ne voient que les emplois du temps publiés.
        if (in_array($user->role, ['ENSEIGNANT', 'ETUDIANT'])) {
            $query->where('statut', 'PUBLIE');
        } else {
            // Filtres facultatifs prévus par le contrat API.
            if ($request->filled('statut')) {
                $query->where('statut', $request->statut);
            }
        }

        if ($request->filled('filiere_id')) {
            $query->where('filiere_id', $request->filiere_id);
        }

        // Un responsable ne consulte que les emplois du temps de ses filières.
        if ($user->role === 'RESPONSABLE') {
            $query->whereHas('filiere', function ($q) use ($user) {
                $q->where('responsable_id', $user->id);
            });
        }

        return response()->json(
            $query->orderByDesc('created_at')->get()
        );
    }


    /**
     * Créer un emploi du temps au statut BROUILLON.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Seul un responsable peut créer un emploi du temps.'
            ], 403);
        }

        $data = $request->validate([
            'semestre' => ['required', 'string', 'max:20'],
            'filiere_id' => ['required', 'integer', 'exists:filiere,id'],
        ]);

        // Vérifier que le responsable gère cette filière.
        $filiere = Filiere::where('id', $data['filiere_id'])
            ->where('responsable_id', $user->id)
            ->first();

        if (!$filiere) {
            return response()->json([
                'message' => 'Vous ne pouvez pas créer un emploi du temps pour cette filière.'
            ], 403);
        }

        $emploi = EmploiDuTemps::create([
            'semestre' => $data['semestre'],
            'filiere_id' => $data['filiere_id'],
            'statut' => 'BROUILLON',
            'version' => 1,
            'date_publication' => null,
        ]);

        return response()->json($emploi, 201);
    }


    /**
     * Afficher le détail d'un emploi du temps.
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
                'message' => 'Accès interdit.'
            ], 403);
        }

        $emploi = EmploiDuTemps::with([
            'filiere',
            'seances.module',
            'seances.enseignant',
            'seances.salle',
            'seances.serie'
        ])->findOrFail($id);

        // Les enseignants et étudiants ne peuvent consulter
        // que les emplois du temps publiés.
        if (
            in_array($user->role, ['ENSEIGNANT', 'ETUDIANT'])
            && $emploi->statut !== 'PUBLIE'
        ) {
            return response()->json([
                'message' => 'Cet emploi du temps n’est pas encore publié.'
            ], 403);
        }

        // Le responsable ne peut consulter que ses propres filières.
        if (
            $user->role === 'RESPONSABLE'
            && $emploi->filiere->responsable_id != $user->id
        ) {
            return response()->json([
                'message' => 'Vous ne pouvez pas consulter cet emploi du temps.'
            ], 403);
        }

        return response()->json($emploi);
    }


    /**
     * Publier un emploi du temps.
     */
    public function publier(Request $request, int $id)
    {
        $user = $request->user();

        if ($user->role !== 'RESPONSABLE') {
            return response()->json([
                'message' => 'Seul un responsable peut publier un emploi du temps.'
            ], 403);
        }

        $emploi = EmploiDuTemps::with('filiere')->findOrFail($id);

        // Vérifier que le responsable gère la filière concernée.
        if ($emploi->filiere->responsable_id != $user->id) {
            return response()->json([
                'message' => 'Vous ne pouvez pas publier cet emploi du temps.'
            ], 403);
        }

        if ($emploi->statut === 'PUBLIE') {
            return response()->json([
                'message' => 'Cet emploi du temps est déjà publié.'
            ], 422);
        }

        $emploi->update([
            'statut' => 'PUBLIE',
            'date_publication' => now()->toDateString(),
        ]);

        return response()->json($emploi->fresh());
    }


    /**
     * Ajouter une séance à un emploi du temps.
     *
     * À compléter après correction du contrat API.
     */
    public function ajouterSeance(Request $request, int $id)
    {
        return response()->json([
            'message' => 'La création des séances nécessite de compléter le contrat API avec les dates et horaires de la séance.'
        ], 422);
    }


    /**
     * Planifier un cours récurrent.
     *
     * À compléter après correction du contrat API.
     */
    public function ajouterSerie(Request $request, int $id)
    {
        return response()->json([
            'message' => 'La planification des séries nécessite de compléter le contrat API avec les informations de récurrence.'
        ], 422);
    }
}