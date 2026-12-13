<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SmartAppOrder extends Model
{
    protected $fillable = [
        'public_id',
        'payment_description',
        'personal_access_token_id',
        'idempotency_key',
        'status',
        'amount',
        'items',
        'expires_at',
        'transition_id',
        'payment_id',
        'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'items' => 'array',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function transition(): BelongsTo
    {
        return $this->belongsTo(Transition::class);
    }
}
