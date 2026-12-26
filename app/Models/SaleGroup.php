<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SaleGroup extends Model
{
    protected $fillable = ['name', 'type', 'code', 'description', 'regular_price', 'tax_rate_id', 'shortage_policy', 'status'];

    protected $hidden = ['attributes', 'dimensions'];

    public function dimensions(): HasMany
    {
        return $this->hasMany(SaleGroupAttribute::class)->orderBy('sort_order');
    }

    protected function casts(): array
    {
        return ['attributes' => 'array', 'regular_price' => 'decimal:4', 'legacy_live' => 'boolean'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleGroupItem::class)->where('excluded', false)->orderBy('sort_order');
    }

    public function entry(): HasOne
    {
        return $this->hasOne(CatalogEntry::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function legacyProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'legacy_product_id');
    }

    public function legacyGroup(): BelongsTo
    {
        return $this->belongsTo(ProductGroup::class, 'legacy_group_id');
    }
}
