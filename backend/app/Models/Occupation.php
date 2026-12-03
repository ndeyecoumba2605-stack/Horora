<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany; 
class Occupation extends Model
{
    protected $table = 'occupation';

    protected $fillable = [
        'type',
        'debut',
        'fin',
        'statut',
        'type_seance',
        'en_ligne',
        'module_id',
        'promotion_id',
        'edt_id',
        'enseignant_id',
        'serie_id',
        'motif',
        'effectif',
        'demandeur_id',
        'valide_par_id',
        'salle_id',
    ];

    protected $casts = [
        'debut' => 'datetime',
        'fin' => 'datetime',
        'en_ligne' => 'boolean',
        'effectif' => 'integer',
    ];

    // Salle associée à l'occupation
    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class, 'salle_id');
    }

    // Module concerné par la séance
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    // Promotion concernée
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    // Emploi du temps associé
    public function emploiDuTemps(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class, 'edt_id');
    }

    // Enseignant responsable de la séance
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    // Série de séances
    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieSeance::class, 'serie_id');
    }

    // Demandeur d'une réservation
    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    // Administrateur ayant validé la réservation
    public function validePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }

    // Groupes concernés par une séance
    public function groupes(): BelongsToMany
    {
        return $this->belongsToMany(
            Groupe::class,
            'seance_groupe',
            'occupation_id',
            'groupe_id'
        );
    }
}
