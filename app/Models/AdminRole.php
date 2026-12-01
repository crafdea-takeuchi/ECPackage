<?php

namespace App\Models;

use App\Enums\AdminScreen;
use Database\Factories\AdminRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'screens'])]
class AdminRole extends Model
{
    /** @use HasFactory<AdminRoleFactory> */
    use HasFactory;

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function allows(AdminScreen $screen): bool
    {
        return in_array($screen->value, $this->screens ?? [], true);
    }

    /**
     * 画面の定義順に並べた、アクセスできる画面。
     *
     * @return list<AdminScreen>
     */
    public function allowedScreens(): array
    {
        return array_values(array_filter(AdminScreen::cases(), fn (AdminScreen $screen): bool => $this->allows($screen)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'screens' => 'array',
        ];
    }
}
