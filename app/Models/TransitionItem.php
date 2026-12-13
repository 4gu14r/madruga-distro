<?php

namespace App\Models;

use App\Traits\InteractsWithQueries;
use App\Traits\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use \Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $transition_id
 * @property int $product_id
 * @property int $quantity
 * @property-read Transition $transition
 */
class TransitionItem extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    protected $fillable = [
        'transition_id',
        'parent_item_id',
        'product_id',
        'quantity',
        'direction',
        'unit_price',
        'affects_stock'
    ];

    /**
     * Valores padrão em memória (espelham os defaults do banco). Sem isso, um item criado sem informar
     * estas colunas chegaria ao observer com affects_stock = null e não movimentaria o estoque.
     */
    protected $attributes = [
        'direction' => 'IN',
        'affects_stock' => true,
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'quantity' => 'integer',
        'affects_stock' => 'boolean',
    ];

    /**
     * Linha do combo que gerou este item (quando é um componente).
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_item_id');
    }

    /**
     * Componentes gerados por esta linha (quando é uma linha de combo).
     */
    public function components(): HasMany
    {
        return $this->hasMany(self::class, 'parent_item_id');
    }

    public function transition(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Transition::class, 'transition_id');
    }
    public function product(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Product::class, 'product_id');
    }
}