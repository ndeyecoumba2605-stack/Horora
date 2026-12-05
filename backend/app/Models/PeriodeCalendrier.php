<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class PeriodeCalendrier extends Model
{
    protected $table = 'periode_calendrier';

    // La table ne possède pas de colonnes created_at et updated_at.
    public $timestamps = false;

    protected $fillable = [
        'type',
        'debut',
        'fin',
        'libelle',
        'administrateur_id'
    ];

    protected function casts(): array
    {
        return [
            'debut' => 'date',
            'fin' => 'date',
            'administrateur_id' => 'integer',
        ];
    }

    /**
     * Une période est créée par un administrateur.
     */
    public function administrateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'administrateur_id');
    }
}
