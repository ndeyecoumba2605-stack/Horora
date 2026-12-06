<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable([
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
    'salle_id',
])]
class Seance extends Model
{
    use HasFactory;

    protected $table = 'occupation';

    protected function casts(): array
    {
        return [
            'debut' => 'datetime',
            'fin' => 'datetime',
            'en_ligne' => 'boolean',
            'module_id' => 'integer',
            'promotion_id' => 'integer',
            'edt_id' => 'integer',
            'enseignant_id' => 'integer',
            'serie_id' => 'integer',
            'salle_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('seance', function ($query) {
            $query->where('type', 'SEANCE');
        });
    }

    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    public function emploiDuTemps(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class, 'edt_id');
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class, 'salle_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieSeance::class, 'serie_id');
    }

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
