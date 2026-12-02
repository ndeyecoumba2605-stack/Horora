<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['module_id', 'enseignant_id', 'groupe_id','salle_id','jour','heure_debut','heure_fin','recurrent','verrouille'])]
class Seance extends Model
{
    use HasFactory;

    protected $table = 'serie_seances';

    protected function  casts(): array
    {
        return [
            'recurrent' => 'boolean',
            'verrouille' => 'boolean',
        ];
    }

    public function enseignant():BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }
}
