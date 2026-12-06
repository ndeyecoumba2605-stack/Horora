<?php

namespace App\Support\Api;

use App\Models\Module;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class ModulePayload
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function collection(Collection $modules, int $promotionId): array
    {
        $hours = DB::table('occupation')
            ->selectRaw('module_id, type_seance, SUM(EXTRACT(EPOCH FROM (fin - debut)) / 3600.0) AS heures')
            ->whereIn('module_id', $modules->modelKeys())
            ->where('promotion_id', $promotionId)
            ->where('type', 'SEANCE')
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->groupBy('module_id', 'type_seance')
            ->get()
            ->keyBy(fn ($row) => $row->module_id . ':' . $row->type_seance);

        return $modules->map(function (Module $module) use ($hours, $promotionId) {
            $payload = $module->only([
                'id',
                'intitule',
                'volume_cm',
                'volume_td',
                'volume_tp',
                'duree_seance',
                'filiere_id',
            ]);
            $heuresTp = self::hoursScheduled($module, $promotionId)['tp'];
            $payload['heures_restantes'] = [
                'cm' => max(0, $module->volume_cm - (float) ($hours->get($module->id . ':CM')->heures ?? 0)),
                'td' => max(0, $module->volume_td - (float) ($hours->get($module->id . ':TD')->heures ?? 0)),
                'tp' => max(0, $module->volume_tp - $heuresTp),
            ];

            return $payload;
        })->values()->all();
    }

    public static function withWarning(Module $module, ?string $warning): array
    {
        $payload = $module->only([
            'id',
            'intitule',
            'volume_cm',
            'volume_td',
            'volume_tp',
            'duree_seance',
            'filiere_id',
        ]);
        if ($warning !== null) {
            $payload['avertissement'] = $warning;
        }

        return $payload;
    }

    /**
     * @return array{cm: float, td: float, tp: float}
     */
    public static function hoursScheduled(Module $module, int $promotionId): array
    {
        $hours = DB::table('occupation')
            ->selectRaw('type_seance, SUM(EXTRACT(EPOCH FROM (fin - debut)) / 3600.0) AS heures')
            ->where('module_id', $module->id)
            ->where('promotion_id', $promotionId)
            ->where('type', 'SEANCE')
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->groupBy('type_seance')
            ->get()
            ->keyBy('type_seance');

        return [
            'cm' => (float) ($hours->get('CM')->heures ?? 0),
            'td' => (float) ($hours->get('TD')->heures ?? 0),
            'tp' => self::hoursTpScheduled($module, $promotionId),
        ];
    }

    private static function hoursTpScheduled(Module $module, int $promotionId): float
    {
        $groupes = DB::table('groupe')->where('promotion_id', $promotionId)->pluck('id');
        $query = DB::table('occupation as o')
            ->where('o.module_id', $module->id)
            ->where('o.promotion_id', $promotionId)
            ->where('o.type', 'SEANCE')
            ->where('o.type_seance', 'TP')
            ->whereIn('o.statut', ['EN_ATTENTE', 'CONFIRMEE']);

        if ($groupes->isEmpty()) {
            return (float) $query->selectRaw(
                'COALESCE(SUM(EXTRACT(EPOCH FROM (o.fin - o.debut)) / 3600.0), 0) AS heures'
            )->value('heures');
        }

        $heuresRestantesParGroupe = $groupes->map(function ($groupeId) use ($query) {
            $groupeQuery = clone $query;
            $groupeQuery->where(function ($target) use ($groupeId) {
                $target->whereNotExists(function ($subquery) {
                    $subquery->selectRaw('1')
                        ->from('seance_groupe as sg')
                        ->whereColumn('sg.occupation_id', 'o.id');
                })->orWhereExists(function ($subquery) use ($groupeId) {
                    $subquery->selectRaw('1')
                        ->from('seance_groupe as sg')
                        ->whereColumn('sg.occupation_id', 'o.id')
                        ->where('sg.groupe_id', $groupeId);
                });
            });

            return (float) $groupeQuery->selectRaw(
                'COALESCE(SUM(EXTRACT(EPOCH FROM (o.fin - o.debut)) / 3600.0), 0) AS heures'
            )->value('heures');
        });

        return (float) $heuresRestantesParGroupe->max();
    }
}
