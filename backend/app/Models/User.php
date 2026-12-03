<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable(['nom', 'email', 'mot_de_passe','role','actif','matricule','est_chef_departement','promotion_id'])]
#[Hidden(['mot_de_passe', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */

    protected $table = 'utilisateur';

    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'hashed',
            'actif' => 'boolean',
            'est_chef_departement' => 'boolean',
        ];
    }

    public function disponibilites(): HasMany
    {
        return $this->hasMany(Disponibilite::class, 'enseignant_id');
    }

    public function seances(): HasMany
    {
        return $this->hasMany(Seance::class, 'enseignant_id');
    }

    public function autorisations(): BelongsToMany
    {
        return $this->belongsToMany(
            Autorisation::class,
            'utilisateur_autorisation',
            'utilisateur_id',
            'autorisation_id'
        );
    }
}
