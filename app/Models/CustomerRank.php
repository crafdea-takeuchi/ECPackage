<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class CustomerRank extends Model
{
    protected $fillable = ['name', 'code', 'sort_order', 'status'];

    protected static function booted(): void
    {
        static::creating(function (CustomerRank $rank): void {
            if ($rank->code === null || $rank->code === '') {
                $rank->code = 'R-'.Str::ulid();
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')->orderBy('sort_order')->orderBy('id');
    }
}
