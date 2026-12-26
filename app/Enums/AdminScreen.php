<?php

namespace App\Enums;

/**
 * 権限設定でロールごとにアクセス可否を選べる管理画面。
 * 通常はルート名の「admin.」に続く最初の区切りで判定する。
 */
enum AdminScreen: string
{
    case Products = 'products';
    case SaleGroups = 'sale-groups';
    case CatalogEntries = 'catalog-entries';
    case Categories = 'categories';
    case Suppliers = 'suppliers';
    case PurchaseReceipts = 'purchase-receipts';
    case InventoryLots = 'inventory-lots';
    case StockOperations = 'stock-operations';
    case Orders = 'orders';
    case Shipments = 'shipments';
    case Backorders = 'backorders';
    case OrderSettings = 'order-settings';
    case Users = 'users';
    case Accounts = 'accounts';
    case Settings = 'settings';

    public function label(): string
    {
        return match ($this) {
            self::SaleGroups => '販売形態管理',
            self::CatalogEntries => '掲載管理',
            self::Products => '販売商品',
            self::Categories => '商品分類',
            self::Suppliers => '仕入先',
            self::PurchaseReceipts => '入庫',
            self::InventoryLots => 'ロット在庫',
            self::StockOperations => '出庫・在庫調整',
            self::Orders => '注文',
            self::Shipments => '発送',
            self::Backorders => '取り寄せ',
            self::OrderSettings => '注文設定',
            self::Users => '顧客管理',
            self::Accounts => 'アカウント',
            self::Settings => '各種設定（権限設定を除く）',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::SaleGroups, self::CatalogEntries, self::Products, self::Categories => '商品登録・管理',
            self::Suppliers, self::PurchaseReceipts, self::InventoryLots, self::StockOperations => '仕入・在庫管理',
            self::Orders, self::Shipments, self::Backorders, self::OrderSettings, self::Users => '注文・顧客管理',
            self::Settings, self::Accounts => '設定',
        };
    }

    public function url(): string
    {
        return match ($this) {
            self::Users => '/admin',
            self::Accounts => '/admin/settings/accounts',
            default => '/admin/'.$this->value,
        };
    }

    /**
     * ルート名から画面を判定する。権限設定や決済代行設定のように管理者だけが使う画面は null を返す。
     */
    public static function forRouteName(?string $routeName): ?self
    {
        if ($routeName === null || ! str_starts_with($routeName, 'admin.') || str_starts_with($routeName, 'admin.settings.roles.') || str_starts_with($routeName, 'admin.settings.stripe.')) {
            return null;
        }
        $segment = explode('.', substr($routeName, 6))[0];

        return match (true) {
            $segment === 'dashboard', str_starts_with($routeName, 'admin.users.customers.') => self::Users,
            $segment === 'users' => self::Accounts,
            default => self::tryFrom($segment),
        };
    }

    /**
     * @return list<array{value: string, label: string, group: string}>
     */
    public static function options(): array
    {
        return array_map(fn (self $screen): array => ['value' => $screen->value, 'label' => $screen->label(), 'group' => $screen->group()], self::cases());
    }
}
