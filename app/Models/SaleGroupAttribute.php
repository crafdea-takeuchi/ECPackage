<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaleGroupAttribute extends Model
{
    protected $fillable = ['code', 'name', 'sort_order'];

    public function options(): HasMany
    {
        return $this->hasMany(SaleGroupAttributeOption::class)->orderBy('sort_order');
    }
}
