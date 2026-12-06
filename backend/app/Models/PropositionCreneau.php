<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PropositionCreneau extends Model
{
    protected $table = 'proposition_creneau';

    protected $fillable = [
        'debut',
        'fin',
        'statut',
        'delai_reponse',
        'occupation_id',
        'enseignant_id'
    ];

    protected $appends = ['seance_id'];

    protected $hidden = ['occupation_id'];

    protected function casts(): array
    {
        return [
            'debut' => 'datetime',
            'fin' => 'datetime',
            'delai_reponse' => 'datetime',
            'occupation_id' => 'integer',
            'enseignant_id' => 'integer',
        ];
    }

    public function getSeanceIdAttribute(): int
    {
        return (int) $this->occupation_id;
    }

    // Séance concernée par la proposition
    public function seance(): BelongsTo
    {
        return $this->belongsTo(Occupation::class, 'occupation_id');
    }

    // Enseignant destinataire de la proposition
    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }
}