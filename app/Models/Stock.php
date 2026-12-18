<?php

namespace App\Models;

use App\Traits\HasAuditLogs;
use App\Traits\InteractsWithQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Stock extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    /** Only explicit stock-row deletions are audited; movements audit balance changes. */
    protected static $recordEvents = ['deleted'];

    protected $fillable = [
        'product_id',
        'quantity',
    ];

    protected $casts = [];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
