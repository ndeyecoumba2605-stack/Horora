<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Module;
use App\Models\ModuleGroupeVolume;
use App\Support\Api\GroupVolumeAccounting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ModuleGroupeVolumeController extends Controller
{
    public function update(Request $request, int $moduleId, int $groupeId)
    {
        $user = $request->user();
        $module = Module::with('filiere')->findOrFail($moduleId);

        if (
            $user->role !== 'RESPONSABLE'
            || (int) $module->filiere->responsable_id !== (int) $user->id
        ) {
            return response()->json(['message' => 'Seul le responsable de cette filière peut modifier ces volumes.'], 403);
        }

        $data = $request->validate([
            'volume_cm' => ['required', 'integer', 'min:0'],
            'volume_td' => ['required', 'integer', 'min:0'],
            'volume_tp' => ['required', 'integer', 'min:0'],
        ]);

        $volume = ModuleGroupeVolume::with('groupe')->where('module_id', $module->id)
            ->where('groupe_id', $groupeId)
            ->firstOrFail();

        $result = DB::transaction(function () use ($module, $volume, $data, $groupeId) {
            $moduleVerrouille = Module::whereKey($module->id)->lockForUpdate()->firstOrFail();
            $volumeVerrouille = $volume->newQuery()
                ->whereKey($volume->id)
                ->lockForUpdate()
                ->firstOrFail();
            foreach (['cm' => 'volume_cm', 'td' => 'volume_td', 'tp' => 'volume_tp'] as $type => $column) {
                if ($data[$column] > $moduleVerrouille->{$column}) {
                    return response()->json(['message' => 'Un volume de groupe ne peut pas dépasser le volume de référence du module.'], 422);
                }
            }

            $summary = GroupVolumeAccounting::summaries(
                new Collection([$moduleVerrouille]),
                (int) $volumeVerrouille->groupe->promotion_id
            )[$module->id] ?? null;
            $groupSummary = collect($summary['volumes_par_groupe'] ?? [])
                ->firstWhere('groupe_id', (int) $groupeId);
            foreach (['cm' => 'volume_cm', 'td' => 'volume_td', 'tp' => 'volume_tp'] as $type => $column) {
                if ($groupSummary && $data[$column] < $groupSummary["volume_{$type}_programme"]) {
                    return response()->json(['message' => 'Un volume ne peut pas être inférieur aux heures déjà programmées pour ce groupe.'], 422);
                }
            }

            $volumeVerrouille->update($data);

            return null;
        });

        if ($result instanceof Response) {
            return $result;
        }

        return response()->json($volume->fresh(), 200);
    }
}
