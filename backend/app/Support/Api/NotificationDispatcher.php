<?php

namespace App\Support\Api;

use App\Models\Occupation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class NotificationDispatcher
{
    public static function send(
        iterable $userIds,
        string $message,
        string $type = 'CHANGEMENT',
        iterable $excludeUserIds = []
    ): void
    {
        $excluded = collect($excludeUserIds)->map(fn ($userId) => (int) $userId);
        $rows = collect($userIds)
            ->filter()
            ->map(fn ($userId) => (int) $userId)
            ->reject(fn (int $userId) => $excluded->contains($userId))
            ->unique()
            ->map(fn (int $userId) => [
                'message' => $message,
                'type' => $type,
                'canal' => 'APPLICATION',
                'date_envoi' => now(),
                'lue' => false,
                'utilisateur_id' => $userId,
            ])
            ->values()
            ->all();

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('notification')->insert($chunk);
        }
    }

    public static function sessionRecipients(Occupation $session, bool $includeScolarite = true): Collection
    {
        $session->loadMissing(['groupes', 'emploiDuTemps.filiere']);

        $recipients = collect([
            $session->enseignant_id,
            $session->emploiDuTemps?->filiere?->responsable_id,
        ])->filter();

        $students = DB::table('utilisateur')
            ->where('role', 'ETUDIANT')
            ->where('promotion_id', $session->promotion_id);

        $groupIds = $session->groupes->modelKeys();
        if ($groupIds !== []) {
            $students->whereIn('id', DB::table('etudiant_groupe')
                ->whereIn('groupe_id', $groupIds)
                ->select('utilisateur_id'));
        }

        $recipients = $recipients->merge($students->pluck('id'));

        if ($includeScolarite && $session->salle_id !== null) {
            $recipients = $recipients->merge(
                DB::table('utilisateur')
                    ->where('role', 'SCOLARITE')
                    ->where('actif', true)
                    ->pluck('id')
            );
        }

        return $recipients->map(fn ($id) => (int) $id)->unique()->values();
    }

    public static function teacherRecipients(Occupation $session): Collection
    {
        return collect([$session->enseignant_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    public static function responsableRecipients(Occupation $session): Collection
    {
        $session->loadMissing('emploiDuTemps.filiere');

        return collect([$session->emploiDuTemps?->filiere?->responsable_id])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
    }

    public static function finalSessionRecipients(Occupation $session, iterable $excludeUserIds = []): Collection
    {
        $excluded = collect($excludeUserIds)->map(fn ($id) => (int) $id);

        return self::sessionRecipients($session)
            ->reject(fn (int $id) => $excluded->contains($id))
            ->values();
    }
}
