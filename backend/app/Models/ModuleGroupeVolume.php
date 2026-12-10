<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModuleGroupeVolume extends Model
{
    protected $table = 'module_groupe_volume';

    protected $fillable = [
        'module_id',
        'groupe_id',
        'volume_cm',
        'volume_td',
        'volume_tp',
    ];

    protected function casts(): array
    {
        return [
            'module_id' => 'integer',
            'groupe_id' => 'integer',
            'volume_cm' => 'integer',
            'volume_td' => 'integer',
            'volume_tp' => 'integer',
        ];
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class, 'module_id');
    }

    public function groupe(): BelongsTo
    {
        return $this->belongsTo(Groupe::class, 'groupe_id');
    }
}
