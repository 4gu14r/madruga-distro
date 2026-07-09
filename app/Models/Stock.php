<?php

namespace App\Models;

use App\Traits\InteractsWithQueries;
use App\Traits\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use \Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stock extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    protected $fillable = [
        'product_id',
        'quantity'
    ];

    protected $casts = [
        
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Product::class, 'product_id');
    }
}