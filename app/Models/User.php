<?php

namespace App\Models;

use App\Enums\AdminScreen;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'name_kana', 'email', 'password'])]
#[Hidden(['customer_rank_id', 'password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            if (($user->role ?? 'customer') === 'customer') {
                $user->customer_rank_id ??= OrderSetting::whereKey(1)->sharedLock()->value('default_customer_rank_id');
            } else {
                $user->customer_rank_id = null;
            }
        });
    }

    /**
     * すべての管理画面と権限設定を使える管理者。
     */
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * 権限設定で作成したロールを割り当てたスタッフ。
     */
    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    /**
     * 管理画面を利用できるアカウント（管理者、またはロールを割り当てたスタッフ）。
     */
    public function canAccessAdmin(): bool
    {
        return $this->isAdmin() || ($this->isStaff() && $this->adminRole !== null);
    }

    public function canAccessAdminScreen(AdminScreen $screen): bool
    {
        return $this->isAdmin() || ($this->isStaff() && $this->adminRole?->allows($screen) === true);
    }

    /**
     * @return list<AdminScreen>
     */
    public function accessibleAdminScreens(): array
    {
        if ($this->isAdmin()) {
            return AdminScreen::cases();
        }

        return $this->isStaff() ? ($this->adminRole?->allowedScreens() ?? []) : [];
    }

    /**
     * ログイン直後などに開く管理画面。アクセスできる画面がなければ null。
     */
    public function adminHomeUrl(): ?string
    {
        return ($this->accessibleAdminScreens()[0] ?? null)?->url();
    }

    public function roleLabel(): string
    {
        return match (true) {
            $this->isAdmin() => '管理者',
            $this->isStaff() => $this->adminRole?->name ?? '権限なし',
            default => 'お客様',
        };
    }

    /**
     * @return BelongsTo<AdminRole, $this>
     */
    public function adminRole(): BelongsTo
    {
        return $this->belongsTo(AdminRole::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'admin_password_reset_sent_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
