<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Groupe extends Model
{
    protected $table = 'groupe';

    protected $fillable = [
        'nom',
        'effectif',
        'promotion_id',
        'module_id',
    ];

    protected $casts = [
        'effectif' => 'integer',
        'promotion_id' => 'integer',
        'module_id' => 'integer',
    ];

    /**
     * Promotion à laquelle appartient le groupe.
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class, 'promotion_id');
    }

    /**
     * Module associé au groupe.
     */
    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    /**
     * Étudiants affectés au groupe.
     */
    public function etudiants(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'etudiant_groupe',
            'groupe_id',
            'utilisateur_id'
        );
    }

    public function volumesModules(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ModuleGroupeVolume::class, 'groupe_id');
    }
}