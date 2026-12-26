<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SaleGroupItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['product_id', 'quantity', 'sort_order'];

    protected $hidden = ['selections', 'assignedOptions'];

    public function assignedOptions(): BelongsToMany
    {
        return $this->belongsToMany(SaleGroupAttributeOption::class, 'sale_group_item_attribute_options');
    }

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'selections' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
