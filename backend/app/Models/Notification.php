<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    protected $table = 'notification';

    protected $primaryKey = 'id';

    // La table ne possède pas created_at et updated_at
    public $timestamps = false;

    protected $fillable = [
        'message',
        'type',
        'canal',
        'date_envoi',
        'lue',
        'utilisateur_id',
    ];

    protected $casts = [
        'date_envoi' => 'datetime',
        'lue' => 'boolean',
        'utilisateur_id' => 'integer',
    ];

    /**
     * Utilisateur destinataire de la notification
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}