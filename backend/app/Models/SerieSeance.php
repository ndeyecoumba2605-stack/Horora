<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SerieSeance extends Model
{
    protected $table = 'serie_seances';

    public $timestamps = false;

    protected $fillable = [
        'jour_semaine',
        'heure_debut',
        'heure_fin',
        'date_debut',
        'type_seance',
        'module_id',
        'promotion_id',
        'groupe_id',
    ];

    protected $casts = [
        'jour_semaine' => 'integer',
        'date_debut' => 'date',
        'module_id' => 'integer',
        'promotion_id' => 'integer',
        'groupe_id' => 'integer',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    public function groupe(): BelongsTo
    {
        return $this->belongsTo(Groupe::class, 'groupe_id');
    }

    public function groupes(): BelongsToMany
    {
        return $this->belongsToMany(
            Groupe::class,
            'serie_seance_groupe',
            'serie_id',
            'groupe_id'
        );
    }

    public function occupations(): HasMany
    {
        return $this->hasMany(Occupation::class, 'serie_id')
            ->where('type', 'SEANCE');
    }
}