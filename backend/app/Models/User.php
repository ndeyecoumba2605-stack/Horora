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

#[Fillable(['nom', 'prenom', 'email', 'mot_de_passe','role','actif','matricule','est_chef_departement','promotion_id'])]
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

      /**
     * Indique à Laravel le nom de la colonne contenant le mot de passe.
     */
    public function getAuthPasswordName(): string
    {
        return 'mot_de_passe';
    }

    public function disponibilites(): HasMany
    {
        return $this->hasMany(Disponibilite::class, 'enseignant_id');
    }

    public function occupations(): HasMany
    {
        return $this->hasMany(Occupation::class, 'enseignant_id');
    }

    public function seances(): HasMany
    {
        return $this->hasMany(Occupation::class, 'enseignant_id')
            ->where('type', 'SEANCE');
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

    public function promotion()
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    public function filieresResponsable(): HasMany
    {
        return $this->hasMany(Filiere::class, 'responsable_id');
    }

    public function groupes()
    {
        return $this->belongsToMany(
            Groupe::class,
            'etudiant_groupe',
            'utilisateur_id',
            'groupe_id'
        );
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class, 'utilisateur_id');
    }
}
