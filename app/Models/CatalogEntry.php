<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CatalogEntry extends Model
{
    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['is_visible' => 'boolean', 'publication_starts_at' => 'immutable_datetime', 'publication_ends_at' => 'immutable_datetime', 'sale_starts_at' => 'immutable_datetime', 'sale_ends_at' => 'immutable_datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function saleGroup(): BelongsTo
    {
        return $this->belongsTo(SaleGroup::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'catalog_entry_categories');
    }

    public function scopeVisibleGroups(Builder $query): Builder
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');

        return $query->where('is_visible', true)
            ->where(fn ($q) => $q->whereNull('publication_starts_at')->orWhere('publication_starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('publication_ends_at')->orWhere('publication_ends_at', '>', $now))
            ->whereHas('saleGroup', fn ($q) => $q->where('status', 'active')->where('legacy_live', false)->has('items')
                ->whereDoesntHave('items.product', fn ($p) => $p->where('registration_status', '!=', 'confirmed')->orWhere('kind', '!=', 'single')->orWhere('sale_stopped', true)->orWhereNull('default_sale_price')));
    }
}
