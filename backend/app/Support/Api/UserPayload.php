<?php

namespace App\Support\Api;

use App\Models\User;

final class UserPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function make(User $user, bool $includeAutorisations = false): array
    {
        $payload = [
            'id' => (int) $user->id,
            'nom' => $user->nom,
            'email' => $user->email,
            'role' => $user->role,
            'actif' => (bool) $user->actif,
            'est_chef_departement' => (bool) $user->est_chef_departement,
            'groupe_ids' => $user->relationLoaded('groupes')
                ? $user->groupes->modelKeys()
                : $user->groupes()->pluck('groupe.id')->map(fn ($id) => (int) $id)->all(),
        ];

        if ($user->prenom !== null) {
            $payload['prenom'] = $user->prenom;
        }
        if ($user->matricule !== null) {
            $payload['matricule'] = $user->matricule;
        }
        if ($user->promotion_id !== null) {
            $payload['promotion_id'] = (int) $user->promotion_id;
            $promotion = $user->relationLoaded('promotion')
                ? $user->promotion
                : $user->promotion()->with('filiere')->first();
            if ($promotion) {
                $payload['filiere_id'] = (int) $promotion->filiere_id;
            }
        }
        if ($includeAutorisations) {
            $autorisations = $user->relationLoaded('autorisations')
                ? $user->autorisations
                : $user->autorisations()->get();
            $payload['autorisations'] = $autorisations->map(fn ($autorisation) => [
                'id' => (int) $autorisation->id,
                'code' => $autorisation->code,
                'libelle' => $autorisation->libelle,
            ])->values()->all();
        }

        return $payload;
    }
}
