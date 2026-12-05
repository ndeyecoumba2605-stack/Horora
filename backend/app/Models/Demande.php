<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Demande extends Model
{
    protected $table = 'demande';

    protected $fillable = [
        'type',
        'motif',
        'statut',
        'date_demande',
        'nouveau_debut',
        'nouvelle_fin',
        'justificatif',
        'occupation_id',
        'enseignant_id',
        'traite_par_id'
    ];

    protected $appends = ['seance_id'];

    protected $hidden = ['occupation_id'];

    protected function casts(): array
    {
        return [
            'date_demande' => 'datetime',
            'nouveau_debut' => 'datetime',
            'nouvelle_fin' => 'datetime',
            'occupation_id' => 'integer',
            'enseignant_id' => 'integer',
            'traite_par_id' => 'integer',
        ];
    }

    // Correspondance entre occupation_id (SQL) et seance_id (API)
    public function getSeanceIdAttribute(): int
    {
        return (int) $this->occupation_id;
    }

    // Séance concernée par la demande
    public function seance(): BelongsTo
    {
        return $this->belongsTo(Occupation::class, 'occupation_id');
    }

    // Enseignant qui a effectué la demande
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    // Responsable qui a traité la demande
    public function traitant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traite_par_id');
    }
}