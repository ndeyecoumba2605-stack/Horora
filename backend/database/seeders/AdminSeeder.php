<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('role', 'ADMINISTRATEUR')->exists()) {
            return;
        }

        $motDePasse = env('ADMIN_PASSWORD');
        if (! $motDePasse && app()->environment('production')) {
            throw new RuntimeException('Définissez ADMIN_PASSWORD avant de créer l’administrateur.');
        }

        User::create([
            'nom' => 'Admin',
            'prenom' => 'Kronos',
            'email' => 'admin@kronos.test',
            'mot_de_passe' => $motDePasse ?: 'KronosTest2026!',
            'role' => 'ADMINISTRATEUR',
            'actif' => true,
        ]);
    }
}