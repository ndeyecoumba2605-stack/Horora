<?php

namespace App\Support\Api;

use App\Models\Occupation;
use Illuminate\Support\Carbon;

final class SeancePayload
{
    public static function seance(Occupation $seance): array
    {
        $groupIds = $seance->relationLoaded('groupes')
            ? $seance->groupes->modelKeys()
            : $seance->groupes()->pluck('groupe.id')->all();

        return [
            'id' => (int) $seance->id,
            'debut' => Carbon::parse($seance->debut)->utc()->toIso8601String(),
            'fin' => Carbon::parse($seance->fin)->utc()->toIso8601String(),
            'statut' => $seance->statut,
            'type_seance' => $seance->type_seance,
            'en_ligne' => (bool) $seance->en_ligne,
            'lien_visio' => $seance->en_ligne ? $seance->lien_visio : null,
            'module_id' => (int) $seance->module_id,
            'promotion_id' => (int) $seance->promotion_id,
            'edt_id' => (int) $seance->edt_id,
            'enseignant_id' => (int) $seance->enseignant_id,
            'salle_id' => $seance->salle_id === null ? null : (int) $seance->salle_id,
            'serie_id' => $seance->serie_id === null ? null : (int) $seance->serie_id,
            'groupe_ids' => array_map('intval', $groupIds),
        ];
    }

    public static function evenement(Occupation $seance, ?int $resourceId = null): array
    {
        $module = $seance->module;
        $enseignant = $seance->enseignant;
        $salle = $seance->salle;

        return [
            'id' => (int) $seance->id,
            'title' => $module
                ? $module->intitule . ' (' . $seance->type_seance . ')'
                : 'Séance',
            'start' => Carbon::parse($seance->debut)->utc()->toIso8601String(),
            'end' => Carbon::parse($seance->fin)->utc()->toIso8601String(),
            'resourceId' => $resourceId ?? ($salle ? (int) $salle->id : null),
            'type' => 'SEANCE',
            'statut' => $seance->statut,
            'enLigne' => (bool) $seance->en_ligne,
            'lienVisio' => $seance->en_ligne ? $seance->lien_visio : null,
            'salle' => $salle ? [
                'id' => (int) $salle->id,
                'numero' => $salle->numero,
                'type' => $salle->type,
            ] : null,
            'enseignant' => $enseignant ? [
                'id' => (int) $enseignant->id,
                'nom' => $enseignant->nom,
            ] : null,
            'groupes' => $seance->groupes->map(fn ($groupe) => [
                'id' => (int) $groupe->id,
                'nom' => $groupe->nom,
            ])->values()->all(),
            'module' => $module ? [
                'id' => (int) $module->id,
                'intitule' => $module->intitule,
            ] : null,
            'serieId' => $seance->serie_id === null ? null : (int) $seance->serie_id,
        ];
    }
}