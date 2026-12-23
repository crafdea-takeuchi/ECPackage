<?php

use App\Actions\Products\ListShopCategories;
use App\Http\Controllers\Account\AccountWithdrawalController;
use App\Http\Controllers\Admin\AdminRoleController;
use App\Http\Controllers\Admin\BackorderController;
use App\Http\Controllers\Admin\BankTransferSettingController;
use App\Http\Controllers\Admin\CatalogEntryController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CategoryImageManagementController;
use App\Http\Controllers\Admin\CsvImportController;
use App\Http\Controllers\Admin\FeeSettingController;
use App\Http\Controllers\Admin\GoogleAnalyticsSettingController;
use App\Http\Controllers\Admin\InventoryLotController;
use App\Http\Controllers\Admin\MemberPricingController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OrderSettingController;
use App\Http\Controllers\Admin\PostalCodeShippingGroupController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductGroupController;
use App\Http\Controllers\Admin\ProductImageManagementController;
use App\Http\Controllers\Admin\PurchaseReceiptController;
use App\Http\Controllers\Admin\SaleGroupController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ShipmentController;
use App\Http\Controllers\Admin\ShippingSettingController;
use App\Http\Controllers\Admin\StockOperationController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\SystemNameSettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegistrationController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\ProductImageController;
use App\Http\Controllers\Shop\CartController;
use App\Http\Controllers\Shop\CheckoutController;
use App\Http\Controllers\Shop\CustomerOrderController;
use App\Http\Controllers\Shop\ShopController;
use App\Http\Middleware\AuthorizeAdminScreen;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/product-images/{productImage}/{variant}', [ProductImageController::class, 'show'])
    ->where('variant', 'full|thumbnail')->name('product-images.show');
Route::get('/', fn (ListShopCategories $categories) => Inertia::render('Home', [
    'categories' => $categories->handle(),
]))->name('home');
Route::get('/shop', [ShopController::class, 'index'])->name('shop.index');
Route::get('/shop/{product}', [ShopController::class, 'show'])->name('shop.show');
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart', [CartController::class, 'store'])->name('cart.store');
Route::patch('/cart/{product}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/{product}', [CartController::class, 'destroy'])->name('cart.destroy');
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::get('/admin/login', [SessionController::class, 'create'])->name('admin.login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::post('/admin/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('admin.login.store');
    Route::inertia('/register', 'Auth/Register')->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:6,1')->name('register.store');
    Route::inertia('/forgot-password', 'Auth/ForgotPassword')->name('password.request');
    Route::post('/forgot-password', [PasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', fn (Request $request, string $token) => Inertia::render('Auth/ResetPassword', ['token' => $token, 'email' => (string) $request->query('email', '')]))->name('password.reset');
    Route::post('/reset-password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('password.update');
});
Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/account/withdrawal', [AccountWithdrawalController::class, 'create'])->name('account.withdrawal.create');
    Route::get('/account/withdrawal/confirm', [AccountWithdrawalController::class, 'confirm'])->name('account.withdrawal.confirm');
    Route::delete('/account/withdrawal', [AccountWithdrawalController::class, 'destroy'])->middleware('throttle:3,1')->name('account.withdrawal.destroy');
    Route::get('/email/verify', fn (Request $request) => $request->user()->hasVerifiedEmail()
        ? redirect()->route($request->user()->canAccessAdmin() ? 'admin.dashboard' : 'home')
        : Inertia::render('Auth/VerifyEmail'))->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'update'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [VerificationController::class, 'store'])->middleware('throttle:6,1')->name('verification.send');
    Route::middleware('verified')->group(function (): void {
        Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
        Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:10,1')->name('checkout.store');
        Route::get('/orders', [CustomerOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [CustomerOrderController::class, 'show'])->name('orders.show');
    });
});
Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin', 'verified', AuthorizeAdminScreen::class])->group(function (): void {
    Route::get('/', [UserController::class, 'index'])->name('dashboard');
    $registerCsvImportRoutes = function (string $prefix, string $name, string $type): void {
        Route::prefix($prefix.'/csv-imports')->name($name.'.csv-imports.')->group(function () use ($type): void {
            Route::get('/', [CsvImportController::class, 'index'])->name('index')->defaults('csv_import_type', $type);
            Route::get('create', [CsvImportController::class, 'create'])->name('create')->defaults('csv_import_type', $type);
            Route::post('/', [CsvImportController::class, 'store'])->name('store')->defaults('csv_import_type', $type);
            Route::get('template', [CsvImportController::class, 'template'])->name('template')->defaults('csv_import_type', $type);
            Route::get('{csvImport}', [CsvImportController::class, 'show'])->name('show')->defaults('csv_import_type', $type);
            Route::post('{csvImport}/execute', [CsvImportController::class, 'execute'])->name('execute')->defaults('csv_import_type', $type);
            Route::get('{csvImport}/errors.csv', [CsvImportController::class, 'errors'])->name('errors')->defaults('csv_import_type', $type);
        });
    };
    $registerCsvImportRoutes('products', 'products', 'products');
    $registerCsvImportRoutes('products/display-orders', 'products.display-orders', 'product_display_orders');
    $registerCsvImportRoutes('purchase-receipts', 'purchase-receipts', 'purchase_receipts');
    $registerCsvImportRoutes('stock-operations', 'stock-operations', 'stock_operations');
    $registerCsvImportRoutes('shipments', 'shipments', 'shipments');
    Route::resource('categories', CategoryController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::scopeBindings()->controller(CategoryImageManagementController::class)->group(function (): void {
        Route::post('categories/{category}/images', 'store')->middleware('throttle:60,1')->name('categories.images.store');
        Route::post('categories/{category}/images/{image}/replace', 'replace')->middleware('throttle:60,1')->name('categories.images.replace');
        Route::patch('categories/{category}/images/{image}', 'update')->name('categories.images.update');
        Route::delete('categories/{category}/images/{image}', 'destroy')->name('categories.images.destroy');
    });
    Route::resource('product-groups', ProductGroupController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::scopeBindings()->controller(ProductImageManagementController::class)->group(function (): void {
        Route::post('products/{product}/images', 'store')->middleware('throttle:60,1')->name('products.images.store');
        Route::put('products/{product}/images/order', 'reorder')->name('products.images.reorder');
        Route::post('products/{product}/images/{image}/replace', 'replace')->middleware('throttle:60,1')->name('products.images.replace');
        Route::patch('products/{product}/images/{image}', 'update')->name('products.images.update');
        Route::delete('products/{product}/images/{image}', 'destroy')->name('products.images.destroy');
    });
    Route::resource('products', ProductController::class)->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    Route::resource('suppliers', SupplierController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('purchase-receipts', PurchaseReceiptController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::get('inventory-lots', [InventoryLotController::class, 'index'])->name('inventory-lots.index');
    Route::post('inventory-lots/dispose', [InventoryLotController::class, 'dispose'])->name('inventory-lots.dispose');
    Route::resource('stock-operations', StockOperationController::class)->only(['index', 'create', 'store', 'show']);
    Route::resource('orders', OrderController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::resource('shipments', ShipmentController::class)->only(['index', 'create', 'store', 'edit', 'update']);
    Route::post('shipments/{shipment}/cancel', [ShipmentController::class, 'cancel'])->name('shipments.cancel');
    Route::get('backorders', [BackorderController::class, 'index'])->name('backorders.index');
    Route::post('backorders/{orderBackorder}/mark-requested', [BackorderController::class, 'markRequested'])->name('backorders.mark-requested');
    Route::post('backorders/allocate', [BackorderController::class, 'allocate'])->name('backorders.allocate');
    Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('products/{product}/resume', [ProductController::class, 'resume'])->name('products.resume');
    Route::post('products/{product}/stop', [ProductController::class, 'stop'])->name('products.stop');
    Route::get('sale-groups/candidates', [SaleGroupController::class, 'candidates'])->name('sale-groups.candidates');
    Route::resource('sale-groups', SaleGroupController::class)->except(['show']);
    Route::resource('catalog-entries', CatalogEntryController::class)->only(['index', 'update']);
    Route::get('member-pricing', [MemberPricingController::class, 'index'])->name('member-pricing.index');
    Route::put('member-pricing', [MemberPricingController::class, 'settings'])->name('member-pricing.settings');
    Route::post('member-pricing/ranks/{rank?}', [MemberPricingController::class, 'save'])->name('member-pricing.rank');
    Route::put('member-pricing/users/{user}', [MemberPricingController::class, 'assign'])->name('member-pricing.assign');
    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::get('settings/system-name', [SystemNameSettingController::class, 'edit'])->name('settings.system-name.edit');
    Route::put('settings/system-name', [SystemNameSettingController::class, 'update'])->name('settings.system-name.update');
    Route::get('settings/google-analytics', [GoogleAnalyticsSettingController::class, 'edit'])->name('settings.google-analytics.edit');
    Route::put('settings/google-analytics', [GoogleAnalyticsSettingController::class, 'update'])->name('settings.google-analytics.update');
    Route::get('settings/shipping', [ShippingSettingController::class, 'edit'])->name('settings.shipping.edit');
    Route::put('settings/shipping', [ShippingSettingController::class, 'update'])->name('settings.shipping.update');
    Route::post('settings/shipping/postal-code-groups', [PostalCodeShippingGroupController::class, 'store'])->name('settings.shipping.postal-code-groups.store');
    Route::put('settings/shipping/postal-code-groups/{postalCodeGroup}', [PostalCodeShippingGroupController::class, 'update'])->name('settings.shipping.postal-code-groups.update');
    Route::delete('settings/shipping/postal-code-groups/{postalCodeGroup}', [PostalCodeShippingGroupController::class, 'destroy'])->name('settings.shipping.postal-code-groups.destroy');
    Route::get('settings/fees', [FeeSettingController::class, 'edit'])->name('settings.fees.edit');
    Route::put('settings/fees', [FeeSettingController::class, 'update'])->name('settings.fees.update');
    Route::get('settings/bank-transfer', [BankTransferSettingController::class, 'edit'])->name('settings.bank-transfer.edit');
    Route::put('settings/bank-transfer', [BankTransferSettingController::class, 'update'])->name('settings.bank-transfer.update');
    Route::resource('settings/roles', AdminRoleController::class)->except(['show'])->parameters(['roles' => 'role'])->names('settings.roles');
    Route::get('order-settings', [OrderSettingController::class, 'edit'])->name('order-settings.edit');
    Route::put('order-settings', [OrderSettingController::class, 'update'])->name('order-settings.update');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->middleware('throttle:10,1')->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('throttle:10,1')->name('users.update');
    Route::post('/users/{user}/password-reset', [UserController::class, 'sendPasswordResetLink'])->middleware('throttle:6,1')->name('users.password-reset');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('throttle:10,1')->name('users.destroy');
});
