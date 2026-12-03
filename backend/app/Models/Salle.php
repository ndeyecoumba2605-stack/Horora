<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Salle extends Model
{
    protected $table = 'salle';

    protected $fillable = [
        'numero',
        'type',
        'capacite',
        'batiment',
        'etage',
        'indication_access',
        'accessible_pmr',
        'actif',
    ];

    protected $casts = [
        'capacite' => 'integer',
        'etage'  => 'integer',
        'accessible_pmr' => 'boolean',
        'actif' => 'boolean',
    ];

    public function equipements(): BelongsToMany
    {
        return $this->belongsToMany(
            Equipement::class,
            'salle_equipement',
            'salle_id', 
            'equipement_id'
        );
    }

    public function occupations(): HasMany
    {
        return $this->hasMany(Occupation::class, 'salle_id');
    }

    public function filieres()
    {
        return $this->belongsToMany(
            Filiere::class,
            'acces_labo',
            'salle_id',
            'filiere_id'
        );
    }

}
