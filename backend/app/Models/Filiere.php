<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Filiere extends Model
{
     protected $table = 'filiere';

    protected $fillable = [
        'code',
        'nom',
        'responsable_id',
    ];

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class, 'filiere_id');
    }

    public function labos()
    {
        return $this->belongsToMany(
            Salle::class,
            'acces_labo',
            'filiere_id',
            'salle_id'
        );
    }
}
