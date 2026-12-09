<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    private function payload(Notification $notification): array
    {
        return [
            'id' => (int) $notification->id,
            'message' => $notification->message,
            'type' => $notification->type,
            'canal' => $notification->canal,
            'date_envoi' => $notification->date_envoi->utc()->toIso8601String(),
            'lue' => (bool) $notification->lue,
        ];
    }

    /**
     * Lister les notifications de l'utilisateur connecté
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Vérifier le rôle
        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT',
            'SCOLARITE'
        ])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        $query = Notification::where(
            'utilisateur_id',
            $user->id
        );

        // Filtrer selon l'état de lecture si le paramètre est fourni
        if ($request->has('lue')) {
            $request->validate([
                'lue' => 'required|boolean'
            ]);

            $query->where('lue', $request->boolean('lue'));
        }

        $notifications = $query
            ->orderByDesc('date_envoi')
            ->get();

        return response()->json(
            $notifications->map(fn (Notification $notification) => $this->payload($notification))->values(),
            200
        );
    }

    /**
     * Marquer une notification comme lue
     */
    public function marquerCommeLue(Request $request, int $id)
    {
        $user = $request->user();

        // Vérifier le rôle
        if (!in_array($user->role, [
            'ADMINISTRATEUR',
            'RESPONSABLE',
            'ENSEIGNANT',
            'ETUDIANT',
            'SCOLARITE'
        ])) {
            return response()->json([
                'message' => 'Accès non autorisé.'
            ], 403);
        }

        // Récupérer uniquement une notification appartenant à l'utilisateur connecté
        $notification = Notification::where('utilisateur_id', $user->id)
            ->where('id', $id)
            ->first();

        if (!$notification) {
            return response()->json([
                'message' => 'Notification introuvable.'
            ], 404);
        }

        $notification->lue = true;
        $notification->save();

        return response()->json($this->payload($notification), 200);
    }
}