<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Occupation;
use App\Models\Promotion;
use App\Models\Salle;
use App\Models\User;
use App\Support\Api\SeancePayload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class CalendrierController extends Controller
{
    private function calendrier(Builder $query): array
    {
        return $query->orderBy('debut')
            ->get()
            ->map(fn (Occupation $seance) => SeancePayload::evenement($seance))
            ->values()
            ->all();
    }

    public function enseignant(Request $request, int $id)
    {
        $validated = $request->validate([
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
        ]);
        $user = $request->user();

        abort_unless(
            in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT'], true),
            403,
            'Accès non autorisé.'
        );
        abort_if(
            $user->role === 'ENSEIGNANT' && (int) $user->id !== $id,
            403,
            'Vous ne pouvez consulter que votre propre calendrier.'
        );

        $enseignant = User::where('role', 'ENSEIGNANT')->findOrFail($id);
        $query = Occupation::with(['module', 'enseignant', 'salle', 'groupes'])
            ->where('type', 'SEANCE')
            ->where('enseignant_id', $enseignant->id)
            ->whereIn('statut', ['CONFIRMEE', 'ANNULEE'])
            ->where('debut', '<', $validated['fin'])
            ->where('fin', '>', $validated['debut']);

        if ($user->role === 'RESPONSABLE') {
            $query->whereHas('emploiDuTemps.filiere', function ($filiere) use ($user) {
                $filiere->where('responsable_id', $user->id);
            });
        }

        return response()->json($this->calendrier($query), 200);
    }

    public function salles(Request $request)
    {
        $validated = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'type' => ['sometimes', Rule::in(['SALLE', 'AMPHI', 'LABO'])],
        ]);
        $user = $request->user();

        abort_unless(
            in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'SCOLARITE'], true),
            403,
            'Accès non autorisé.'
        );

        $jourDebut = Carbon::parse($validated['date'])->startOfDay();
        $jourFin = $jourDebut->copy()->addDay();
        $sallesQuery = Salle::where('actif', true);
        $seancesQuery = Occupation::with(['module', 'enseignant', 'salle', 'groupes'])
            ->where('type', 'SEANCE')
            ->whereNotNull('salle_id')
            ->whereIn('statut', ['CONFIRMEE', 'ANNULEE'])
            ->where('debut', '<', $jourFin)
            ->where('fin', '>', $jourDebut);

        if (isset($validated['type'])) {
            $sallesQuery->where('type', $validated['type']);
        }
        if ($user->role === 'RESPONSABLE') {
            $seancesQuery->whereHas('emploiDuTemps.filiere', function ($filiere) use ($user) {
                $filiere->where('responsable_id', $user->id);
            });
        }

        $salles = $sallesQuery->orderBy('numero')->get(['id', 'numero']);
        $seancesQuery->whereIn('salle_id', $salles->modelKeys());
        $evenements = $seancesQuery->orderBy('debut')
            ->get()
            ->map(fn (Occupation $seance) => SeancePayload::evenement($seance, (int) $seance->salle_id))
            ->values()
            ->all();

        return response()->json([
            'ressources' => $salles->map(fn (Salle $salle) => [
                'id' => (int) $salle->id,
                'numero' => $salle->numero,
            ])->values()->all(),
            'evenements' => $evenements,
        ], 200);
    }

    public function promotion(Request $request, int $id)
    {
        $validated = $request->validate([
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
            'groupe_id' => ['sometimes', 'integer', 'exists:groupe,id'],
        ]);
        $user = $request->user();

        abort_unless(
            in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ENSEIGNANT', 'ETUDIANT'], true),
            403,
            'Accès non autorisé.'
        );

        $promotion = Promotion::with('filiere')->findOrFail($id);
        if ($user->role === 'RESPONSABLE') {
            abort_if(
                (int) $promotion->filiere->responsable_id !== (int) $user->id,
                403,
                'Vous ne gérez pas cette filière.'
            );
        }
        if ($user->role === 'ETUDIANT') {
            abort_if(
                (int) $user->promotion_id !== (int) $promotion->id,
                403,
                'Vous ne pouvez consulter que votre promotion.'
            );
        }
        if (isset($validated['groupe_id'])) {
            abort_unless(
                (int) \App\Models\Groupe::whereKey($validated['groupe_id'])
                    ->where('promotion_id', $promotion->id)
                    ->value('id') === (int) $validated['groupe_id'],
                422,
                'Le groupe ne fait pas partie de cette promotion.'
            );
            if ($user->role === 'ETUDIANT') {
                abort_unless(
                    $user->groupes()->where('groupe.id', $validated['groupe_id'])->exists(),
                    403,
                    'Vous ne faites pas partie de ce groupe.'
                );
            }
        }

        $query = Occupation::with(['module', 'enseignant', 'salle', 'groupes'])
            ->where('type', 'SEANCE')
            ->where('promotion_id', $promotion->id)
            ->whereIn('statut', ['CONFIRMEE', 'ANNULEE'])
            ->where('debut', '<', $validated['fin'])
            ->where('fin', '>', $validated['debut']);

        if ($user->role === 'ETUDIANT') {
            $query->whereHas('emploiDuTemps', fn (Builder $edt) => $edt->where('statut', 'PUBLIE'));
            $groupeIds = $user->groupes()->pluck('groupe.id');
            if (isset($validated['groupe_id'])) {
                $groupeIds = $groupeIds->intersect([(int) $validated['groupe_id']]);
            }
            $query->where(function ($target) use ($groupeIds) {
                $target->whereDoesntHave('groupes');
                if ($groupeIds->isNotEmpty()) {
                    $target->orWhereHas('groupes', function ($groupes) use ($groupeIds) {
                        $groupes->whereIn('groupe.id', $groupeIds);
                    });
                }
            });
        } elseif (isset($validated['groupe_id'])) {
            $query->where(function ($target) use ($validated) {
                $target->whereDoesntHave('groupes')
                    ->orWhereHas('groupes', function ($groupes) use ($validated) {
                        $groupes->where('groupe.id', $validated['groupe_id']);
                    });
            });
        }

        return response()->json($this->calendrier($query), 200);
    }

    public function etudiant(Request $request, int $id)
    {
        $validated = $request->validate([
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
        ]);
        $user = $request->user();

        abort_unless(
            in_array($user->role, ['ADMINISTRATEUR', 'RESPONSABLE', 'ETUDIANT'], true),
            403,
            'Accès non autorisé.'
        );
        abort_if(
            $user->role === 'ETUDIANT' && (int) $user->id !== $id,
            403,
            'Vous ne pouvez consulter que votre propre calendrier.'
        );

        $etudiant = User::where('role', 'ETUDIANT')->with('promotion.filiere')->findOrFail($id);
        if (
            $user->role === 'RESPONSABLE'
            && (int) $etudiant->promotion?->filiere?->responsable_id !== (int) $user->id
        ) {
            abort(403, 'Vous ne gérez pas la filière de cet étudiant.');
        }

        $groupeIds = $etudiant->groupes()->pluck('groupe.id');
        $query = Occupation::with(['module', 'enseignant', 'salle', 'groupes'])
            ->where('type', 'SEANCE')
            ->where('promotion_id', $etudiant->promotion_id)
            ->whereIn('statut', ['CONFIRMEE', 'ANNULEE'])
            ->where('debut', '<', $validated['fin'])
            ->where('fin', '>', $validated['debut'])
            ->where(function ($target) use ($groupeIds) {
                $target->whereDoesntHave('groupes');
                if ($groupeIds->isNotEmpty()) {
                    $target->orWhereHas('groupes', function ($groupes) use ($groupeIds) {
                        $groupes->whereIn('groupe.id', $groupeIds);
                    });
                }
            });

        if ($user->role === 'ETUDIANT') {
            $query->whereHas('emploiDuTemps', fn (Builder $edt) => $edt->where('statut', 'PUBLIE'));
        }

        return response()->json($this->calendrier($query), 200);
    }
}
