<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Autorisation extends Model
{
    protected $table = 'autorisation';

    public $timestamps = false;

    protected $fillable = [
        'code',
        'libelle',
    ];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'utilisateur_autorisation',
            'autorisation_id',
            'utilisateur_id'
        );
    }
    
}
