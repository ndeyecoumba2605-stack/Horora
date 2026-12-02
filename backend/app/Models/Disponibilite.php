<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
#[Fillable(['enseignant_id', 'jour', 'heure_debut', 'heure_fin','nature','date_debut','date_fin'])]
class Disponibilite extends Model
{
    use HasFactory;

    protected $table = 'disponibilite';

    public function enseignant()
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }


}
