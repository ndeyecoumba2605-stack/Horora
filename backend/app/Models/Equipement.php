<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
class Equipement extends Model
{
    protected $table = 'equipement';

    public $timestamps = false;

    protected $fillable = [
        'nom',
    ];

    public function salles(): BelongsToMany
    {
        return $this->belongsToMany(
            Salle::class,
            'salle_equipement',
            'equipement_id', 
            'salle_id'
        );
    }

}
