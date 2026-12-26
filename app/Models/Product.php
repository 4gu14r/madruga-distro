<?php

namespace App\Models;

use App\Traits\InteractsWithQueries;
use App\Traits\HasAuditLogs;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, SoftDeletes, InteractsWithQueries, HasAuditLogs;

    protected $fillable = [
        'name',
        'sale_price',
        'category_id',
        'pack_product_id',
        'units_per_pack'
    ];

    protected $casts = [
        'sale_price' => 'decimal:2',
        'units_per_pack' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** Product that contains this product's individual units. */
    public function packProduct(): BelongsTo
    {
        return $this->belongsTo(self::class, 'pack_product_id');
    }

    /** Individual product supplied by this package, when configured. */
    public function unitProduct(): HasOne
    {
        return $this->hasOne(self::class, 'pack_product_id');
    }

    /**
     * Um produto pode ter mais de um registro de estoque; o catálogo soma os registros ativos.
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(Stock::class, 'product_id');
    }

    /**
     * Nomes de categoria (já normalizados) que identificam um produto como combo.
     */
    public const COMBO_CATEGORY_NAMES = ['combo', 'combos'];

    public function components(): HasMany
    {
        return $this->hasMany(ProductComponent::class, 'product_id');
    }

    /**
     * Normaliza um nome de categoria: sem acento, minúsculo e sem espaços nas pontas.
     */
    public static function normalizeCategoryName(?string $name): string
    {
        return mb_strtolower(trim(Str::ascii((string) $name)));
    }

    public static function isComboCategoryName(?string $name): bool
    {
        return in_array(self::normalizeCategoryName($name), self::COMBO_CATEGORY_NAMES, true);
    }

    /**
     * IDs das categorias que representam combos.
     *
     * @return int[]
     */
    public static function comboCategoryIds(): array
    {
        return Category::query()
            ->get(['id', 'name'])
            ->filter(fn (Category $category) => self::isComboCategoryName($category->name))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function categoryIsCombo(int|string|null $categoryId): bool
    {
        if ($categoryId === null || $categoryId === '') {
            return false;
        }

        return in_array((int) $categoryId, self::comboCategoryIds(), true);
    }

    /**
     * Um produto é combo quando sua categoria é "Combo"/"Combos".
     */
    public function isCombo(): bool
    {
        return self::categoryIsCombo($this->category_id);
    }
}
