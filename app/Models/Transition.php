<?php

namespace App\Models;

use App\Traits\InteractsWithQueries;
use App\Traits\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use \Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transition extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    protected $fillable = [
        'type',
        'supplier_id',
        'notes',
        'subtotal'
    ];

    protected $casts = [
        'subtotal' => 'decimal:2'
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Supplier::class, 'supplier_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(\App\Models\TransitionItem::class);
    }
}