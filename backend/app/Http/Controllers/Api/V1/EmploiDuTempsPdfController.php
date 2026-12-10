<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmploiDuTemps;
use App\Models\Occupation;
use App\Models\Promotion;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class EmploiDuTempsPdfController extends Controller
{
    public function __invoke(Request $request)
    {
        $validated = $request->validate([
            'debut' => ['required', 'date'],
            'fin' => ['required', 'date', 'after:debut'],
        ]);
        $user = $request->user();
        $debut = Carbon::parse($validated['debut']);
        $fin = Carbon::parse($validated['fin']);

        if (!$debut->isMonday() || !$fin->equalTo($debut->copy()->addWeek())) {
            abort(422, 'La période doit commencer un lundi et couvrir une semaine complète.');
        }

        $query = Occupation::query()
            ->with([
                'module:id,intitule',
                'enseignant:id,nom,prenom',
                'salle:id,numero,batiment',
                'groupes:id,nom',
                'promotion:id,filiere_id,nom,annee',
                'promotion.filiere:id,nom,code,responsable_id',
                'emploiDuTemps:id,filiere_id,semestre,statut',
                'emploiDuTemps.filiere:id,nom,code,responsable_id',
            ])
            ->where('type', 'SEANCE')
            ->where('debut', '<', $fin)
            ->where('fin', '>', $debut);

        $edtSelectionne = null;
        $promotionSelectionnee = null;

        if ($user->role === 'ETUDIANT') {
            abort_if(
                $request->hasAny(['edt_id', 'promotion_id', 'groupe_id']),
                422,
                'Les filtres d’emploi du temps ne sont pas autorisés pour un étudiant.'
            );
            $etudiant = User::query()
                ->select(['id', 'promotion_id'])
                ->with([
                    'promotion:id,filiere_id,nom,annee',
                    'promotion.filiere:id,nom,code,responsable_id',
                    'groupes:id,nom',
                ])
                ->findOrFail($user->id);
            $query->where('promotion_id', $etudiant->promotion_id)
                ->whereIn('statut', ['CONFIRMEE', 'ANNULEE'])
                ->whereHas('emploiDuTemps', fn (Builder $edt) => $edt->where('statut', 'PUBLIE'))
                ->where(function (Builder $cible) use ($etudiant) {
                    $cible->whereDoesntHave('groupes');
                    if ($etudiant->groupes->isNotEmpty()) {
                        $cible->orWhereHas('groupes', function (Builder $groupes) use ($etudiant) {
                            $groupes->whereIn('groupe.id', $etudiant->groupes->modelKeys());
                        });
                    }
                });
            $promotionSelectionnee = $etudiant->promotion;
        } elseif ($user->role === 'ENSEIGNANT') {
            abort_if(
                $request->hasAny(['edt_id', 'promotion_id', 'groupe_id']),
                422,
                'Les filtres d’emploi du temps ne sont pas autorisés pour un enseignant.'
            );
            $query->where('enseignant_id', $user->id)
                ->whereIn('statut', ['CONFIRMEE', 'ANNULEE']);
        } elseif (in_array($user->role, ['RESPONSABLE', 'ADMINISTRATEUR'], true)) {
            $scope = $request->validate([
                'edt_id' => ['required', 'integer', 'exists:emploi_du_temps,id'],
                'promotion_id' => $user->role === 'RESPONSABLE'
                    ? ['required', 'integer', 'exists:promotion,id']
                    : ['sometimes', 'required_with:groupe_id', 'nullable', 'integer', 'exists:promotion,id'],
                'groupe_id' => ['sometimes', 'integer', 'exists:groupe,id'],
            ]);
            $edtSelectionne = EmploiDuTemps::with('filiere')->findOrFail($scope['edt_id']);

            if (
                $user->role === 'RESPONSABLE'
                && (int) $edtSelectionne->filiere->responsable_id !== (int) $user->id
            ) {
                abort(403, 'Vous ne gérez pas cette filière.');
            }

            $query->where('edt_id', $edtSelectionne->id);
            if (!empty($scope['promotion_id'])) {
                $promotionSelectionnee = Promotion::with('filiere')->findOrFail($scope['promotion_id']);
                abort_unless(
                    (int) $promotionSelectionnee->filiere_id === (int) $edtSelectionne->filiere_id,
                    422,
                    'La promotion ne fait pas partie de cette filière.'
                );
                $query->where('promotion_id', $promotionSelectionnee->id);
            }

            if (!empty($scope['groupe_id'])) {
                $groupe = \App\Models\Groupe::findOrFail($scope['groupe_id']);
                abort_unless(
                    $promotionSelectionnee
                    && (int) $groupe->promotion_id === (int) $promotionSelectionnee->id,
                    422,
                    'Le groupe ne fait pas partie de cette promotion.'
                );
                $query->where(function (Builder $cible) use ($groupe) {
                    $cible->whereDoesntHave('groupes')
                        ->orWhereHas('groupes', fn (Builder $groupes) => $groupes->where('groupe.id', $groupe->id));
                });
            }
        } else {
            abort(403, 'Ce rôle ne dispose pas d’un accès de consultation aux emplois du temps.');
        }

        $seances = $query->orderBy('debut')->get();
        $sections = $seances
            ->groupBy(fn (Occupation $seance) => $seance->edt_id . ':' . $seance->promotion_id)
            ->map(function ($items) {
                $premiere = $items->first();

                return [
                    'edt' => $premiere->emploiDuTemps,
                    'promotion' => $premiere->promotion,
                    'seances' => $items,
                ];
            })
            ->values();

        if ($sections->isEmpty()) {
            $sections->push([
                'edt' => $edtSelectionne,
                'promotion' => $promotionSelectionnee,
                'seances' => collect(),
            ]);
        }

        $jours = collect(range(0, 5))
            ->map(fn (int $offset) => $debut->copy()->addDays($offset))
            ->all();
        $dateFinIncluse = $debut->copy()->addDays(5)->endOfDay();
        $generatedAt = now();
        $pdf = Pdf::loadView('exports.emploi-du-temps', [
            'sections' => $sections,
            'jours' => $jours,
            'debut' => $debut,
            'fin' => $dateFinIncluse,
        ])->setPaper('a4', 'landscape');

        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_text(
            748,
            570,
            'Page {PAGE_NUM}/{PAGE_COUNT}',
            null,
            8,
            [0.35, 0.39, 0.45]
        );
        $pdf->getDomPDF()->getCanvas()->page_text(
            30,
            570,
            'Généré le ' . $generatedAt->format('d/m/Y à H:i'),
            null,
            8,
            [0.35, 0.39, 0.45]
        );

        $label = $edtSelectionne?->filiere?->code
            ?? $promotionSelectionnee?->filiere?->code
            ?? $user->role;
        $filename = 'HORORA_EDT_' . strtoupper(Str::slug($label, '_')) . '_' . $debut->format('Y-m-d') . '.pdf';

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }
}
