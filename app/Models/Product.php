<?php

namespace App\Models;

use App\Traits\InteractsWithQueries;
use App\Traits\HasAuditLogs;
use \App\Models\Category;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    protected $fillable = [
        'name',
        'sale_price',
        'category_id'
    ];

    protected $casts = [
        'sale_price' => 'float',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }
}