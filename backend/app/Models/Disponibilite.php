<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
#[Fillable(['enseignant_id', 'jour_semaine', 'heure_debut', 'heure_fin','nature','date_debut','date_fin','modalite', 'motif'])]
class Disponibilite extends Model
{
    use HasFactory;

    protected $table = 'disponibilite';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'enseignant_id' => 'integer',
            'jour_semaine' => 'integer',
            'date_debut' => 'date',
            'date_fin' => 'date',
        ];
    }

    public function enseignant()
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }


}
