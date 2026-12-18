<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockLowStockAlertState extends Model
{
    protected $primaryKey = 'stock_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = [
        'stock_id',
        'is_low_stock',
    ];

    protected function casts(): array
    {
        return [
            'is_low_stock' => 'boolean',
        ];
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class, 'stock_id');
    }
}
