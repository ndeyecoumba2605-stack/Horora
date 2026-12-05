<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    protected $table = 'promotion';

    protected $primaryKey = 'id';

    protected $fillable = [
        'filiere_id',
        'nom',
        'annee',
        'effectif',
        'groupes_tp_fixes',
    ];

    protected $casts = [
        'filiere_id' => 'integer',
        'effectif' => 'integer',
        'groupes_tp_fixes' => 'boolean',
    ];

    public function filiere(): BelongsTo
    {
        return $this->belongsTo(Filiere::class, 'filiere_id');
    }

    public function groupes(): HasMany
    {
        return $this->hasMany(Groupe::class, 'promotion_id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class, 'filiere_id', 'filiere_id');
    }


    public function etudiants(): HasMany
    {
        return $this->hasMany(User::class, 'promotion_id')
            ->where('role', 'ETUDIANT');
    }


    public function occupations(): HasMany
    {
        return $this->hasMany(Occupation::class, 'promotion_id')
            ->where('type', 'SEANCE');
    }
}