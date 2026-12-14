<?php

namespace App\Support\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class TeacherAssignment
{
    public const MESSAGE = 'Cet enseignant n’est pas habilité à assurer ce type de séance pour ce module.';

    public static function allows(int $enseignantId, int $moduleId, string $typeSeance): bool
    {
        return DB::table('enseignant_module')
            ->where('enseignant_id', $enseignantId)
            ->where('module_id', $moduleId)
            ->where('type_seance', $typeSeance)
            ->exists();
    }

    public static function refus(): JsonResponse
    {
        return response()->json([
            'message' => self::MESSAGE,
            'code' => 'ENSEIGNANT_NON_HABILITE',
            'errors' => ['enseignant_id' => [self::MESSAGE]],
        ], 422);
    }
}
