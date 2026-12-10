<?php

namespace App\Support\Api;

use App\Models\Module;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class GroupVolumeAccounting
{
    /**
     * @return array<int, array{
     *     volumes_par_groupe: array<int, array<string, int|float|string>>,
     *     heures_restantes: array{cm: float, td: float, tp: float},
     *     heures_programmees: array{cm: float, td: float, tp: float}
     * }>
     */
    public static function summaries(Collection $modules, int $promotionId, array $excludedSessionIds = []): array
    {
        $moduleIds = $modules->modelKeys();
        if ($moduleIds === []) {
            return [];
        }

        $allocations = DB::table('module_groupe_volume as v')
            ->join('groupe as g', 'g.id', '=', 'v.groupe_id')
            ->where('g.promotion_id', $promotionId)
            ->whereIn('v.module_id', $moduleIds)
            ->orderBy('g.nom')
            ->get([
                'v.module_id',
                'v.groupe_id',
                'v.volume_cm',
                'v.volume_td',
                'v.volume_tp',
                'g.nom as groupe_nom',
                'g.effectif as groupe_effectif',
            ]);

        $groupIdsByModule = $allocations
            ->groupBy('module_id')
            ->map(fn ($rows) => $rows->pluck('groupe_id')->map(fn ($id) => (int) $id)->all());
        $allocationByPair = $allocations->keyBy(fn ($row) => $row->module_id . ':' . $row->groupe_id);

        $sessionsQuery = DB::table('occupation as o')
            ->whereIn('o.module_id', $moduleIds)
            ->where('o.promotion_id', $promotionId)
            ->where('o.type', 'SEANCE')
            ->whereIn('o.statut', ['EN_ATTENTE', 'CONFIRMEE']);
        if ($excludedSessionIds !== []) {
            $sessionsQuery->whereNotIn('o.id', array_map('intval', $excludedSessionIds));
        }
        $sessions = $sessionsQuery->get(['o.id', 'o.module_id', 'o.type_seance', 'o.debut', 'o.fin']);

        $groupsBySession = $sessions->isEmpty()
            ? collect()
            : DB::table('seance_groupe')
                ->whereIn('occupation_id', $sessions->pluck('id'))
                ->get(['occupation_id', 'groupe_id'])
                ->groupBy('occupation_id')
                ->map(fn ($rows) => $rows->pluck('groupe_id')->map(fn ($id) => (int) $id)->all());

        $scheduled = [];
        $globalScheduled = [];
        foreach ($sessions as $session) {
            $type = strtolower($session->type_seance);
            $start = Carbon::parse($session->debut);
            $end = Carbon::parse($session->fin);
            $hours = max(0, $start->diffInSeconds($end, false) / 3600);
            $moduleId = (int) $session->module_id;
            $globalScheduled[$moduleId][$type] = ($globalScheduled[$moduleId][$type] ?? 0) + $hours;

            $targets = $groupsBySession->get($session->id, []);
            if ($targets === []) {
                $targets = $groupIdsByModule->get($moduleId, []);
            }
            foreach ($targets as $groupId) {
                if (!$allocationByPair->has($moduleId . ':' . $groupId)) {
                    continue;
                }
                $key = $moduleId . ':' . $groupId;
                $scheduled[$key][$type] = ($scheduled[$key][$type] ?? 0) + $hours;
            }
        }

        $result = [];
        foreach ($modules as $module) {
            $moduleId = (int) $module->id;
            $groupRows = [];
            foreach ($allocations->where('module_id', $moduleId) as $allocation) {
                $key = $moduleId . ':' . $allocation->groupe_id;
                $counts = $scheduled[$key] ?? [];
                $groupRows[] = [
                    'groupe_id' => (int) $allocation->groupe_id,
                    'groupe_nom' => $allocation->groupe_nom,
                    'effectif' => (int) $allocation->groupe_effectif,
                    'volume_cm_prevu' => (int) $allocation->volume_cm,
                    'volume_cm_programme' => (float) ($counts['cm'] ?? 0),
                    'volume_cm_restant' => max(0, (float) $allocation->volume_cm - (float) ($counts['cm'] ?? 0)),
                    'volume_td_prevu' => (int) $allocation->volume_td,
                    'volume_td_programme' => (float) ($counts['td'] ?? 0),
                    'volume_td_restant' => max(0, (float) $allocation->volume_td - (float) ($counts['td'] ?? 0)),
                    'volume_tp_prevu' => (int) $allocation->volume_tp,
                    'volume_tp_programme' => (float) ($counts['tp'] ?? 0),
                    'volume_tp_restant' => max(0, (float) $allocation->volume_tp - (float) ($counts['tp'] ?? 0)),
                ];
            }

            $remaining = [];
            $programmed = [];
            foreach (['cm' => 'volume_cm', 'td' => 'volume_td', 'tp' => 'volume_tp'] as $type => $column) {
                $remaining[$type] = $groupRows === []
                    ? max(0, (float) $module->{$column} - (float) ($globalScheduled[$moduleId][$type] ?? 0))
                    : min(array_column($groupRows, 'volume_' . $type . '_restant'));
                $programmed[$type] = $groupRows === []
                    ? (float) ($globalScheduled[$moduleId][$type] ?? 0)
                    : max(array_column($groupRows, 'volume_' . $type . '_programme'));
            }

            $result[$moduleId] = [
                'volumes_par_groupe' => $groupRows,
                'heures_restantes' => $remaining,
                'heures_programmees' => $programmed,
            ];
        }

        return $result;
    }

    /**
     * Empty group IDs mean the whole promotion; otherwise every selected group is charged.
     */
    public static function remainingForTargets(
        Module $module,
        int $promotionId,
        string $typeSeance,
        array $groupIds,
        array $excludedSessionIds = []
    ): float {
        $type = strtolower($typeSeance);
        $summary = self::summaries(new Collection([$module]), $promotionId, $excludedSessionIds)[$module->id] ?? null;
        if ($summary === null) {
            throw ValidationException::withMessages([
                'module_id' => ['Impossible de calculer les volumes horaires de ce module.'],
            ]);
        }

        $groups = $summary['volumes_par_groupe'];
        if ($groups === []) {
            return (float) $summary['heures_restantes'][$type];
        }

        if ($groupIds !== []) {
            $selectedIds = array_map('intval', $groupIds);
            $groups = array_values(array_filter(
                $groups,
                fn (array $group) => in_array($group['groupe_id'], $selectedIds, true)
            ));
            if (count($groups) !== count(array_unique($selectedIds))) {
                throw ValidationException::withMessages([
                    'groupe_ids' => ['Un groupe sélectionné ne possède pas de volume pour ce module.'],
                ]);
            }
        }

        return $groups === []
            ? (float) $summary['heures_restantes'][$type]
            : (float) min(array_column($groups, 'volume_' . $type . '_restant'));
    }
}
