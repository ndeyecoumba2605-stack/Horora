<?php

namespace App\Support\Api;

use Illuminate\Support\Facades\DB;

final class ScheduleConflict
{
    public static function roomExists(
        int $roomId,
        string $startsAt,
        string $endsAt,
        array $excludedOccupationIds = []
    ): bool {
        return self::overlapping($startsAt, $endsAt, $excludedOccupationIds)
            ->where('salle_id', $roomId)
            ->exists();
    }

    public static function teacherExists(
        int $teacherId,
        string $startsAt,
        string $endsAt,
        array $excludedOccupationIds = []
    ): bool {
        return self::overlapping($startsAt, $endsAt, $excludedOccupationIds)
            ->where('type', 'SEANCE')
            ->where('enseignant_id', $teacherId)
            ->exists();
    }

    private static function overlapping(string $startsAt, string $endsAt, array $excludedOccupationIds)
    {
        $query = DB::table('occupation')
            ->whereIn('statut', ['EN_ATTENTE', 'CONFIRMEE'])
            ->where('debut', '<', $endsAt)
            ->where('fin', '>', $startsAt);
        if ($excludedOccupationIds !== []) {
            $query->whereNotIn('id', array_map('intval', $excludedOccupationIds));
        }

        return $query;
    }
}
