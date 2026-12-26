<?php

namespace App\Models;

use App\Actions\Products\ImportLegacyCatalog;
use App\Actions\Products\ProductSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $fillable = ['sku', 'name', 'description', 'kind', 'product_group_id', 'display_order', 'unit_id', 'registration_status', 'publication_status', 'shortage_policy', 'default_sale_price', 'tax_rate_id', 'publication_starts_at', 'publication_ends_at', 'sale_starts_at', 'sale_ends_at'];

    protected $appends = ['sale_state', 'sale_status', 'purchase_unavailable_reason'];

    protected function casts(): array
    {
        return ['sale_stopped' => 'boolean', 'default_sale_price' => 'decimal:4', 'attributes' => 'array', 'confirmed_at' => 'datetime', 'lock_version' => 'integer', 'display_order' => 'integer', 'publication_starts_at' => 'immutable_datetime', 'publication_ends_at' => 'immutable_datetime', 'sale_starts_at' => 'immutable_datetime', 'sale_ends_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saved(function (Product $product): void {
            if (($product->kind ?? 'single') !== 'single') {
                return;
            }
            if ($product->wasRecentlyCreated || $product->wasChanged(['publication_status', 'display_order', 'product_group_id', ...array_keys(ProductSchedule::FIELDS)])) {
                $entry = $product->catalogEntry()->firstOrNew();
                $entry->fill(ImportLegacyCatalog::fields($product));
                if ($entry->exists) {
                    $entry->lock_version++;
                }
                $entry->save();
            }
        });
    }

    public function saleGroups(): BelongsToMany
    {
        return $this->belongsToMany(SaleGroup::class, 'sale_group_items')->wherePivot('excluded', false);
    }

    public function catalogEntry(): HasOne
    {
        return $this->hasOne(CatalogEntry::class);
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return ProductSchedule::visibleQuery($query);
    }

    public function getSaleStateAttribute(): string
    {
        return ProductSchedule::state($this);
    }

    public function getSaleStatusAttribute(): string
    {
        return ProductSchedule::LABELS[$this->sale_state];
    }

    public function getPurchaseUnavailableReasonAttribute(): ?string
    {
        return ProductSchedule::reason($this);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ProductGroup::class, 'product_group_id');
    }

    public function supplierSettings(): HasMany
    {
        return $this->hasMany(ProductSupplier::class);
    }

    public function bundleComponents(): HasMany
    {
        return $this->hasMany(ProductBundleComponent::class, 'bundle_product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function usedInBundles(): HasMany
    {
        return $this->hasMany(ProductBundleComponent::class, 'component_product_id');
    }

    public function availableQuantity(): int|float
    {
        if ($this->kind !== 'bundle') {
            return $this->inventoryLots()->where('current_quantity', '>', 0)->sum('current_quantity');
        }
        $this->loadMissing('bundleComponents.componentProduct.inventoryLots');
        if ($this->bundleComponents->isEmpty()) {
            return 0;
        }
        $available = $this->bundleComponents->map(function (ProductBundleComponent $component): string {
            $stock = (string) $component->componentProduct->inventoryLots->sum('current_quantity');

            return bcdiv($stock, (string) $component->quantity, 4);
        })->min();

        return (int) floor((float) $available);
    }

    public function inventoryLots(): HasMany
    {
        return $this->hasMany(InventoryLot::class);
    }

    public function orderLines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class, 'product_suppliers')
            ->using(ProductSupplier::class)
            ->withPivot(['id', 'supplier_product_code', 'default_purchase_price', 'minimum_order_quantity', 'lead_time_days', 'is_primary', 'status'])
            ->withTimestamps();
    }

    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }
}
