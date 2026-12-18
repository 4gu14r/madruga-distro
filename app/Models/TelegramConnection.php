<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TelegramConnection extends Model
{
    public const PRIMARY_CONNECTION = 'primary';

    protected $fillable = [
        'connection_key',
        'chat_id',
        'linked_by_user_id',
        'connected_at',
    ];

    protected function casts(): array
    {
        return [
            'chat_id' => 'encrypted',
            'connected_at' => 'datetime',
        ];
    }

    public function linkedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'linked_by_user_id');
    }
}
