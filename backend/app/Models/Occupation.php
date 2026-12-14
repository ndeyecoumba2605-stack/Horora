<?php

namespace App\Models;

use App\Support\Api\CalendrierScolaire;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Occupation extends Model
{
    /** Toute séance créée ou déplacée doit tomber un jour ouvré de l'année scolaire. */
    protected static function booted(): void
    {
        static::saving(function (Occupation $o): void {
            if ($o->type === 'SEANCE' && $o->statut !== 'ANNULEE' && $o->isDirty('debut')) {
                CalendrierScolaire::pour((int) $o->promotion_id)->verifier(Carbon::parse($o->debut));
            }
        });
    }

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
            'effectif' => 'integer',
            'demandeur_id' => 'integer',
            'valide_par_id' => 'integer',
            'salle_id' => 'integer',
        ];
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

    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class, 'salle_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(SerieSeance::class, 'serie_id');
    }

    public function groupes()
    {
        return $this->belongsToMany(
            Groupe::class,
            'seance_groupe',
            'occupation_id',
            'groupe_id'
        );
    }

    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    /**
     * Utilisateur ayant validé la réservation.
     */
    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }

}