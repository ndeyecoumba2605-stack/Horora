<?php

namespace App\Support\Api;

use Illuminate\Support\Facades\DB;

class StudentScheduleConflict
{
    public static function exists(
        int $promotionId,
        array $groupIds,
        string $startsAt,
        string $endsAt,
        ?int $excludeOccupationId = null,
        array $additionalExcludedOccupationIds = []
    ): bool {
        $postgresGroupIds = '{' . implode(',', array_map('intval', $groupIds)) . '}';
        $excludedIds = array_map('intval', $additionalExcludedOccupationIds);
        if ($excludeOccupationId !== null) {
            $excludedIds[] = $excludeOccupationId;
        }

        foreach (DB::select(
            'SELECT t.id FROM etudiants_en_conflit(?, ?::bigint[], ?, ?, ?) AS t(id)',
            [$promotionId, $postgresGroupIds, $startsAt, $endsAt, $excludeOccupationId]
        ) as $conflict) {
            if (!in_array((int) $conflict->id, $excludedIds, true)) {
                return true;
            }
        }

        return false;
    }
}
