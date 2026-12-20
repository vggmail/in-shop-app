<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\AdminController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ExpenseController;

use App\Http\Controllers\HomeController;
use App\Http\Controllers\UserAdminController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CustomerOrderController;
use App\Http\Controllers\ModifierGroupController;
use App\Http\Controllers\PayUController;
use App\Http\Controllers\CustomerAuthController;
use App\Http\Controllers\KdsController;
use App\Http\Controllers\CdsController;
use App\Http\Controllers\ExpressPosController;
use App\Http\Controllers\TableBookingController;
use App\Http\Controllers\TableScanController;
use App\Http\Controllers\RestaurantTableController;

Route::get('/', [HomeController::class, 'index'])->name('home');

// Storefront: only on a cafe host (cafe1.ovinfinity.com)
Route::middleware('host:tenant')->group(function () {
    Route::get('/t/{token}', [TableScanController::class, 'open'])->name('table.scan'); // QR code on a table
    Route::post('/table/leave', [TableScanController::class, 'leave'])->name('table.leave');
    Route::post('/place-order', [HomeController::class, 'placeOrder'])->name('home.store')->middleware('throttle:storefront-orders');
    // The customer's own order (App\Services\Orders\OrderAccess); changes only within 60 seconds
    Route::get('/order/{order_number}/success', [CustomerOrderController::class, 'show'])->name('home.orderSuccess')->middleware('throttle:customer-order');
    Route::get('/order/{order_number}/check-status', [CustomerOrderController::class, 'status'])->name('home.checkStatus')->middleware('throttle:customer-order');
    Route::post('/order/{order_number}/items', [CustomerOrderController::class, 'update'])->name('home.order.update')->middleware('throttle:customer-order');
    Route::post('/order/{order_number}/cancel', [CustomerOrderController::class, 'cancel'])->name('home.order.cancel')->middleware('throttle:customer-order');
    Route::match(['get', 'post'], '/payu/pay/{order_number}', [PayUController::class, 'pay'])->name('payu.pay')->middleware('throttle:storefront-orders');
    Route::match(['get', 'post'], '/payu/success', [PayUController::class, 'success'])->name('payu.success');
    Route::match(['get', 'post'], '/payu/failure', [PayUController::class, 'failure'])->name('payu.failure');

    // Customer Auth & History
    Route::post('/customer/check-phone', [CustomerAuthController::class, 'checkPhone'])->name('customer.checkPhone')->middleware('throttle:customer-auth');
    Route::post('/customer/login', [CustomerAuthController::class, 'login'])->name('customer.login')->middleware('throttle:customer-auth');
    Route::post('/customer/auto-login', [CustomerAuthController::class, 'autoLogin'])->name('customer.autoLogin')->middleware('throttle:customer-auth');
    Route::get('/customer/reorder/{order_number}', [CustomerAuthController::class, 'reorder'])->name('customer.reorder');
    Route::get('/customer/orders', [CustomerAuthController::class, 'myOrders'])->name('customer.orders');
    Route::get('/customer/profile', [CustomerAuthController::class, 'profile'])->name('customer.profile');
    Route::post('/customer/address/save', [CustomerAuthController::class, 'saveAddress'])->name('customer.address.save');
    Route::delete('/customer/address/{id}', [CustomerAuthController::class, 'deleteAddress'])->name('customer.address.delete');
    Route::post('/customer/address/{id}/default', [CustomerAuthController::class, 'setDefaultAddress'])->name('customer.address.default');
    Route::post('/customer/update-pin', [CustomerAuthController::class, 'updatePin'])->name('customer.update-pin')->middleware('throttle:customer-auth');
    Route::post('/customer/update-profile', [CustomerAuthController::class, 'updateProfile'])->name('customer.update-profile');
    Route::post('/customer/forgot-pin/send-otp', [CustomerAuthController::class, 'sendForgotPinOtp'])->name('customer.forgot-pin.send-otp')->middleware('throttle:customer-auth');
    Route::post('/customer/forgot-pin/verify-otp', [CustomerAuthController::class, 'verifyForgotOtp'])->name('customer.forgot-pin.verify-otp')->middleware('throttle:customer-auth');
    Route::post('/customer/forgot-pin/reset', [CustomerAuthController::class, 'resetForgotPin'])->name('customer.forgot-pin.reset')->middleware('throttle:customer-auth');
    Route::post('/customer/logout', [CustomerAuthController::class, 'logout'])->name('customer.logout');
});

// Admin panel: on cafe hosts, and on the Super Admin host (admin.ovinfinity.com). Not on posapp.*
Route::middleware(['host:tenant,admin', 'auth', 'throttle:panel'])->prefix('cp')->group(function () {
    Route::redirect('/', '/cp/dashboard');
    // Dashboard: users without dashboard.view are sent to their own landing page (see AdminController)
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

    // Every route below is limited by a permission (catalogue: app/Authorization/Permissions.php).
    // "a|b" = any of. Admin / Super Admin pass every check (AuthServiceProvider Gate::before).

    // "menu:orders" = closed when the Super Admin has switched this menu off for the cafe (Tenant::MENUS).
    // With several menus one of them is enough: the page is also needed by those screens.

    // Cafe pages: only on a cafe host
    Route::middleware('host:tenant')->group(function () {
        // Menu
        Route::middleware(['menu:catalog', 'permission:menu.manage'])->group(function () {
            Route::post('items/bulk-upload', [ItemController::class, 'bulkUpload'])->name('items.bulkUpload');
            Route::get('items/sample-csv', [ItemController::class, 'sampleCsv'])->name('items.sampleCsv');
            Route::get('items/export', [ItemController::class, 'export'])->name('items.export');
            Route::post('items/bulk', [ItemController::class, 'bulk'])->name('items.bulk');
            Route::post('items/reorder', [ItemController::class, 'reorder'])->name('items.reorder');
            Route::post('items/{item}/availability', [ItemController::class, 'availability'])->name('items.availability');
            Route::post('items/{item}/duplicate', [ItemController::class, 'duplicate'])->name('items.duplicate');
            Route::post('categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
            Route::post('modifier-groups/reorder', [ModifierGroupController::class, 'reorder'])->name('modifier-groups.reorder');
            Route::resource('modifier-groups', ModifierGroupController::class)->except(['create', 'show', 'edit']);
            Route::resource('items', ItemController::class)->except(['create', 'show', 'edit']);
            Route::resource('categories', CategoryController::class)->except(['create', 'show', 'edit']);
        });

        // Customers & coupons (search and coupon check are also used by the POS screen)
        Route::get('customers/search', [CustomerController::class, 'search'])->name('customers.search')->middleware(['menu:relationships,pos,express_pos', 'permission:customers.manage|pos.use']);
        Route::post('coupons/check', [CouponController::class, 'check'])->name('coupons.check')->middleware(['menu:relationships,pos,express_pos', 'permission:coupons.manage|pos.use']);
        Route::middleware(['menu:relationships', 'permission:customers.manage'])->group(function () {
            Route::post('customers/{id}/reset-pin', [CustomerController::class, 'resetPin'])->name('customers.reset-pin');
            Route::resource('customers', CustomerController::class)->except(['create', 'show', 'edit']);
        });
        Route::resource('coupons', CouponController::class)->except(['create', 'show', 'edit'])->middleware(['menu:relationships', 'permission:coupons.manage']);

        // Expenses
        Route::middleware(['menu:financials', 'permission:expenses.manage'])->group(function () {
            Route::resource('expenses', ExpenseController::class)->except(['create', 'show', 'edit']);
            Route::post('expenses/{id}/restore', [ExpenseController::class, 'restore'])->name('expenses.restore');
        });

        // POS (permission first, then the open-shift requirement)
        Route::middleware(['permission:pos.use', 'check.shift'])->group(function () {
            Route::get('pos', [OrderController::class, 'create'])->name('pos.index')->middleware('menu:pos');
            Route::get('pos/express', [ExpressPosController::class, 'index'])->name('pos.express')->middleware('menu:express_pos');
            Route::post('pos/store', [OrderController::class, 'store'])->name('pos.store')->middleware('menu:pos,express_pos');
        });

        // Kitchen Display System (KDS)
        Route::get('kds', [KdsController::class, 'index'])->name('kds.index')->middleware(['menu:kds', 'permission:kds.view']);
        Route::get('kds/poll', [KdsController::class, 'poll'])->name('kds.poll')->middleware(['menu:kds', 'permission:kds.view']);
        Route::get('kds/history', [KdsController::class, 'history'])->name('kds.history')->middleware(['menu:kds', 'permission:kds.view']);
        Route::post('kds/{id}/status', [KdsController::class, 'updateStatus'])->name('kds.updateStatus')->middleware(['menu:kds', 'permission:kds.update']);

        // Counter Display System (CDS)
        Route::get('/cds', [App\Http\Controllers\CdsController::class, 'index'])->name('cds.index')->middleware(['menu:cds', 'permission:cds.view']);
        Route::get('/cds/poll', [App\Http\Controllers\CdsController::class, 'poll'])->name('cds.poll')->middleware(['menu:cds', 'permission:cds.view']);
        Route::post('/cds/handover/{id}', [App\Http\Controllers\CdsController::class, 'handover'])->name('cds.handover')->middleware(['menu:cds', 'permission:orders.update_status']);
        Route::post('/cds/pay/{id}', [App\Http\Controllers\CdsController::class, 'markPaid'])->name('cds.pay')->middleware(['menu:cds', 'permission:payments.collect']);
        Route::post('/cds/table-pay', [App\Http\Controllers\CdsController::class, 'tablePay'])->name('cds.table.pay')->middleware(['menu:cds', 'permission:payments.collect']);
        Route::get('/cds/table-bill', [App\Http\Controllers\CdsController::class, 'tableBill'])->name('cds.table.bill')->middleware(['menu:cds', 'permission:orders.view']);

        // Inventory
        Route::middleware(['menu:inventory', 'permission:inventory.manage'])->group(function () {
            Route::resource('inventory/ingredients', App\Http\Controllers\IngredientController::class)->names('ingredients');
            Route::get('inventory/ingredients/{ingredient}/history', [App\Http\Controllers\IngredientController::class, 'history'])->name('ingredients.history');
            Route::post('inventory/ingredients/{ingredient}/stock-in', [App\Http\Controllers\IngredientController::class, 'stockIn'])->name('ingredients.stock_in');
            Route::post('inventory/ingredients/{ingredient}/wastage', [App\Http\Controllers\IngredientController::class, 'wastage'])->name('ingredients.wastage');
            Route::post('inventory/ingredients/{ingredient}/count', [App\Http\Controllers\IngredientController::class, 'count'])->name('ingredients.count');
            Route::get('inventory/report', App\Http\Controllers\StockReportController::class)->name('inventory.report');
            Route::get('inventory/recipes', [App\Http\Controllers\RecipeController::class, 'index'])->name('recipes.index');
            Route::get('inventory/recipes/{item}/edit', [App\Http\Controllers\RecipeController::class, 'edit'])->name('recipes.edit');
            Route::put('inventory/recipes/{item}', [App\Http\Controllers\RecipeController::class, 'update'])->name('recipes.update');
        });

        // Suppliers and their bills
        Route::middleware(['menu:inventory', 'permission:suppliers.manage'])->group(function () {
            Route::resource('suppliers', App\Http\Controllers\SupplierController::class)->only(['index', 'store', 'show', 'update'])->names('suppliers');
            Route::get('purchases', [App\Http\Controllers\PurchaseController::class, 'index'])->name('purchases.index');
            Route::get('purchases/create', [App\Http\Controllers\PurchaseController::class, 'create'])->name('purchases.create');
            Route::post('purchases', [App\Http\Controllers\PurchaseController::class, 'store'])->name('purchases.store');
            Route::get('purchases/{purchase}', [App\Http\Controllers\PurchaseController::class, 'show'])->name('purchases.show');
            Route::post('purchases/{purchase}/payments', [App\Http\Controllers\PurchaseController::class, 'pay'])->name('purchases.pay');
            Route::delete('purchases/{purchase}/payments/{payment}', [App\Http\Controllers\PurchaseController::class, 'removePayment'])->name('purchases.payments.remove');
            Route::post('purchases/{purchase}/cancel', [App\Http\Controllers\PurchaseController::class, 'cancel'])->name('purchases.cancel');
        });

        // Bar Management
        Route::middleware(['menu:bar', 'permission:bar.manage'])->group(function () {
            Route::get('bar/wastage', [App\Http\Controllers\BarController::class, 'wastageIndex'])->name('bar.wastage.index');
            Route::post('bar/wastage', [App\Http\Controllers\BarController::class, 'storeWastage'])->name('bar.wastage.store');
            Route::post('bar/happy-hours', [App\Http\Controllers\BarController::class, 'storeHappyHour'])->name('bar.happy_hours.store');
            Route::post('bar/happy-hours/{id}/toggle', [App\Http\Controllers\BarController::class, 'toggleHappyHour'])->name('bar.happy_hours.toggle');
            Route::delete('bar/happy-hours/{id}', [App\Http\Controllers\BarController::class, 'destroyHappyHour'])->name('bar.happy_hours.destroy');
            Route::get('bar/excise', [App\Http\Controllers\BarController::class, 'exciseReport'])->name('bar.excise');
        });

        // Shift Management
        // (the POS needs an open shift, so these also work while only the POS is on)
        Route::middleware(['menu:shifts,pos,express_pos', 'permission:shifts.use'])->group(function () {
            Route::get('shifts', [App\Http\Controllers\ShiftController::class, 'index'])->name('shifts.index');
            Route::post('shifts/open', [App\Http\Controllers\ShiftController::class, 'open'])->name('shifts.open');
            Route::get('shifts/close', [App\Http\Controllers\ShiftController::class, 'showCloseForm'])->name('shifts.close.form');
            Route::post('shifts/close', [App\Http\Controllers\ShiftController::class, 'close'])->name('shifts.close');
            Route::post('shifts/petty-cash', [App\Http\Controllers\ShiftController::class, 'storePettyCash'])->name('shifts.petty_cash');
        });

        // Orders
        Route::middleware('permission:orders.view')->group(function () {
            Route::get('orders', [OrderController::class, 'index'])->name('orders.index')->middleware('menu:orders');
            Route::get('orders/check-pending', [OrderController::class, 'checkPending'])->name('orders.check-pending');
            Route::get('orders/{id}/invoice', [OrderController::class, 'printInvoice'])->name('orders.invoice')->middleware('menu:orders,pos,express_pos,table_view,cds,financials');
            Route::get('orders/{id}', [OrderController::class, 'show'])->name('orders.show')->middleware('menu:orders,pos,express_pos,table_view,cds,financials');
        });
        Route::post('orders/{id}/status', [OrderController::class, 'updateStatus'])->name('orders.updateStatus')->middleware(['menu:orders,pos,express_pos,table_view,cds,financials', 'permission:orders.update_status']);
        Route::post('orders/{id}/cancel', [OrderController::class, 'cancelOrder'])->name('orders.cancelOrder')->middleware(['menu:orders,pos,express_pos,table_view,cds,financials', 'permission:orders.cancel']);
        Route::post('orders/{id}/items', [OrderController::class, 'updateItems'])->name('orders.items')->middleware(['menu:orders,pos,express_pos,table_view,cds,financials', 'permission:orders.edit']);

        // Staff & salary. Each menu can be switched off per cafe by the Super Admin (menu:...)
        Route::middleware(['menu:staff', 'permission:staff.manage'])->group(function () {
            Route::resource('staff', App\Http\Controllers\Staff\EmployeeController::class)->except('destroy')->parameters(['staff' => 'employee'])->names('staff');
        });
        Route::middleware('menu:attendance')->group(function () {
            Route::middleware('permission:attendance.manage')->group(function () {
                Route::get('attendance', [App\Http\Controllers\Staff\AttendanceController::class, 'index'])->name('attendance.index');
                Route::post('attendance', [App\Http\Controllers\Staff\AttendanceController::class, 'store'])->name('attendance.store');
                Route::get('attendance/month', [App\Http\Controllers\Staff\AttendanceController::class, 'month'])->name('attendance.month');
            });
            Route::middleware('permission:leaves.manage')->group(function () {
                Route::get('leaves', [App\Http\Controllers\Staff\LeaveController::class, 'index'])->name('leaves.index');
                Route::post('leaves', [App\Http\Controllers\Staff\LeaveController::class, 'store'])->name('leaves.store');
                Route::post('leaves/{leave}/decide', [App\Http\Controllers\Staff\LeaveController::class, 'decide'])->name('leaves.decide');
                Route::post('holidays', [App\Http\Controllers\Staff\LeaveController::class, 'storeHoliday'])->name('holidays.store');
                Route::delete('holidays/{holiday}', [App\Http\Controllers\Staff\LeaveController::class, 'destroyHoliday'])->name('holidays.destroy');
                Route::post('leave-types', [App\Http\Controllers\Staff\LeaveController::class, 'storeType'])->name('leave-types.store');
                Route::put('leave-types/{type}', [App\Http\Controllers\Staff\LeaveController::class, 'updateType'])->name('leave-types.update');
            });
        });
        // Own data only: no permission needed, the login must be linked to a staff profile
        Route::middleware('menu:my_work')->group(function () {
            Route::get('my-work', [App\Http\Controllers\Staff\MyWorkController::class, 'index'])->name('my-work.index');
            Route::post('my-work/leaves', [App\Http\Controllers\Staff\MyWorkController::class, 'applyLeave'])->name('my-work.leaves.store');
            Route::post('my-work/leaves/{leave}/withdraw', [App\Http\Controllers\Staff\MyWorkController::class, 'withdraw'])->name('my-work.leaves.withdraw');
            Route::get('my-work/slips/{slip}', [App\Http\Controllers\Staff\MyWorkController::class, 'slip'])->name('my-work.slip');
        });
        Route::middleware(['menu:payroll', 'permission:payroll.manage'])->group(function () {
            Route::get('salary', [App\Http\Controllers\Staff\PayrollController::class, 'index'])->name('payroll.index');
            Route::post('salary/rules', [App\Http\Controllers\Staff\PayrollController::class, 'settings'])->name('payroll.settings');
            Route::get('salary/slips/{slip}', [App\Http\Controllers\Staff\PayrollController::class, 'slip'])->name('payroll.slip');
            Route::post('salary/slips/{slip}/reopen', [App\Http\Controllers\Staff\PayrollController::class, 'reopen'])->name('payroll.reopen');
            Route::post('salary/slips/{slip}/payments', [App\Http\Controllers\Staff\PayrollController::class, 'pay'])->name('payroll.pay');
            Route::delete('salary/payments/{payment}', [App\Http\Controllers\Staff\PayrollController::class, 'removePayment'])->name('payroll.payments.remove');
            Route::delete('salary/adjustments/{adjustment}', [App\Http\Controllers\Staff\PayrollController::class, 'removeAdjustment'])->name('payroll.adjustments.remove');
            Route::get('salary/{employee}/{month}', [App\Http\Controllers\Staff\PayrollController::class, 'show'])->whereNumber('employee')->name('payroll.show');
            Route::post('salary/{employee}/{month}/approve', [App\Http\Controllers\Staff\PayrollController::class, 'approve'])->whereNumber('employee')->name('payroll.approve');
            Route::post('salary/{employee}/{month}/adjustments', [App\Http\Controllers\Staff\PayrollController::class, 'adjust'])->whereNumber('employee')->name('payroll.adjust');
            Route::get('extra-duty', [App\Http\Controllers\Staff\PayrollController::class, 'duties'])->name('duties.index');
            Route::post('extra-duty', [App\Http\Controllers\Staff\PayrollController::class, 'storeDuty'])->name('duties.store');
            Route::post('extra-duty/{duty}/status', [App\Http\Controllers\Staff\PayrollController::class, 'dutyStatus'])->name('duties.status');
        });

        // Payments & reports
        Route::get('live-income', [App\Http\Controllers\SalesReportController::class, 'live'])->name('income.live')->middleware(['menu:dashboard,financials', 'permission:dashboard.view']);
        Route::get('reports/daily', [App\Http\Controllers\SalesReportController::class, 'daily'])->name('reports.daily')->middleware(['menu:financials', 'permission:reports.view']);
        Route::get('reports/weekly', [App\Http\Controllers\SalesReportController::class, 'weekly'])->name('reports.weekly')->middleware(['menu:financials', 'permission:reports.view']);
        Route::get('payments', [OrderController::class, 'payments'])->name('payments.index')->middleware(['menu:financials', 'permission:payments.view']);
        // export must be registered before payments/{id}, otherwise {id} swallows "export"
        Route::get('payments/export', [OrderController::class, 'exportPayments'])->name('payments.export')->middleware(['menu:financials', 'permission:payments.export']);
        Route::get('payments/{id}', [OrderController::class, 'paymentShow'])->name('payments.show')->middleware(['menu:financials', 'permission:payments.view']);
        Route::get('reports', [OrderController::class, 'reports'])->name('reports.index')->middleware(['menu:financials', 'permission:reports.view']);

        // Administration
        Route::get('logs', [App\Http\Controllers\ActivityLogController::class, 'index'])->name('logs.index')->middleware(['menu:settings', 'permission:logs.view']);
        Route::resource('users', UserAdminController::class)->except(['create', 'show', 'edit'])->middleware(['menu:settings', 'permission:users.manage']);
        Route::resource('roles', \App\Http\Controllers\RoleController::class)->only(['index', 'store', 'update', 'destroy'])->middleware(['menu:settings', 'permission:roles.manage']);

        Route::middleware(['menu:settings', 'permission:settings.manage'])->group(function () {
            Route::get('/settings', [\App\Http\Controllers\TenantSettingsController::class, 'index'])->name('settings.index');
            Route::post('/settings', [\App\Http\Controllers\TenantSettingsController::class, 'update'])->name('settings.update');

            Route::get('/settings/payments', [\App\Http\Controllers\PaymentSettingsController::class, 'index'])->name('settings.payments');
            Route::post('/settings/payments', [\App\Http\Controllers\PaymentSettingsController::class, 'update'])->name('settings.payments.update');
        });

        // Table Booking
        Route::middleware(['menu:table_view', 'permission:tables.view'])->group(function () {
            Route::get('tables', [TableBookingController::class, 'index'])->name('tables.index');
            Route::get('tables/poll', [TableBookingController::class, 'poll'])->name('tables.poll');
        });
        Route::post('tables/{table}/reserve', [TableBookingController::class, 'reserve'])->name('tables.reserve')->middleware(['menu:table_view,tables', 'permission:pos.use|tables.manage']);

        // Tables and their QR codes
        Route::middleware(['menu:tables', 'permission:tables.manage'])->group(function () {
            Route::get('tables/manage', [RestaurantTableController::class, 'index'])->name('tables.manage');
            Route::get('tables/print', [RestaurantTableController::class, 'print'])->name('tables.print');
            Route::post('tables', [RestaurantTableController::class, 'store'])->name('tables.store');
            Route::post('tables/bulk', [RestaurantTableController::class, 'bulk'])->name('tables.bulk');
            Route::post('tables/reorder', [RestaurantTableController::class, 'reorder'])->name('tables.reorder');
            Route::put('tables/{table}', [RestaurantTableController::class, 'update'])->name('tables.update');
            Route::delete('tables/{table}', [RestaurantTableController::class, 'destroy'])->name('tables.destroy');
            Route::get('tables/{table}/qr.{format}', [RestaurantTableController::class, 'qr'])->name('tables.qr')->where('format', 'png|svg');
            Route::post('tables/{table}/new-qr', [RestaurantTableController::class, 'newQr'])->name('tables.newQr');
        });
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/password', [\App\Http\Controllers\AdminProfileController::class, 'editPassword'])->name('admin.password');

    // Super Admin - Tenant Management (admin.ovinfinity.com only)
    Route::prefix('super-admin')->middleware(['host:admin', 'super.admin'])->group(function() {
        Route::get('/tenants', [\App\Http\Controllers\SuperAdminController::class, 'index'])->name('super-admin.tenants.index');
        Route::get('/tenants/create', [\App\Http\Controllers\SuperAdminController::class, 'create'])->name('super-admin.tenants.create');
        Route::post('/tenants', [\App\Http\Controllers\SuperAdminController::class, 'store'])->name('super-admin.tenants.store')->middleware('throttle:provisioning');
        Route::get('/tenants/{id}/edit', [\App\Http\Controllers\SuperAdminController::class, 'edit'])->name('super-admin.tenants.edit');
        Route::put('/tenants/{id}', [\App\Http\Controllers\SuperAdminController::class, 'update'])->name('super-admin.tenants.update');
        Route::post('/tenants/{id}/toggle', [\App\Http\Controllers\SuperAdminController::class, 'toggleStatus'])->name('super-admin.tenants.toggle');
        Route::delete('/tenants/{id}', [\App\Http\Controllers\SuperAdminController::class, 'destroy'])->name('super-admin.tenants.destroy');
        Route::post('/tenants/{id}/restore', [\App\Http\Controllers\SuperAdminController::class, 'restore'])->name('super-admin.tenants.restore');
    });
});

// Signup of new stores, only with a link from the Super Admin panel (App\Tenancy\SignupLink)
Route::middleware('host:central')->group(function () {
    Route::get('/store-signup/{token}', [App\Http\Controllers\CentralRegistrationController::class, 'showSignupForm'])->name('central.signup');
    Route::post('/auth/signup/send-otp', [App\Http\Controllers\CentralRegistrationController::class, 'sendOtp'])->name('central.signup.send-otp')->middleware(['signup.link', 'throttle:signup-otp']);
    Route::post('/auth/signup/verify-otp', [App\Http\Controllers\CentralRegistrationController::class, 'verifyOtp'])->name('central.signup.verify-otp')->middleware(['signup.link', 'throttle:signup-verify']);
    Route::post('/auth/signup/register', [App\Http\Controllers\CentralRegistrationController::class, 'register'])->name('central.signup.register')->middleware(['signup.link', 'throttle:signup-register']);
});

// Cross-Subdomain Auto-Login
Route::get('/autologin/{user_id}', [App\Http\Controllers\AutologinController::class, 'autologin'])->name('central.autologin')->middleware(['host:tenant', 'signed']);



// Maintenance & debug helpers: kept for emergencies, but only for a logged-in platform Super Admin.
// Prefer the artisan commands over SSH: tenants:migrate, mail:test, optimize, optimize:clear, storage:link.
Route::middleware(['host:admin', 'auth', 'super.admin'])->group(function () {

Route::get('/fix-storage', function () {
    \Illuminate\Support\Facades\Artisan::call('storage:link');
    return 'Storage link created! You can now check your images.';
});

Route::get('/run-migrate', function () {
    // 1. Explicitly migrate the main/central database (mysql)
    // This is crucial for updating the 'tenants' table itself.
    \Illuminate\Support\Facades\Artisan::call('migrate', ["--database" => "mysql", "--force" => true]);
    $mainOutput = \Illuminate\Support\Facades\Artisan::output();

    // 2. Also migrate the tenant database if we are currently connected to one
    $tenantOutput = "";
    if (\Illuminate\Support\Facades\DB::getDefaultConnection() === 'tenant') {
        \Illuminate\Support\Facades\Artisan::call('migrate', ["--database" => "tenant", "--force" => true]);
        $tenantOutput = \Illuminate\Support\Facades\Artisan::output();
    }
    
    return "<h3>Main Database Migrations:</h3><pre>{$mainOutput}</pre>" . 
           ($tenantOutput ? "<h3>Tenant Database Migrations:</h3><pre>{$tenantOutput}</pre>" : "");
});

Route::get('/optimize', function () {
    \Illuminate\Support\Facades\Artisan::call('config:cache');
    \Illuminate\Support\Facades\Artisan::call('route:cache');
    \Illuminate\Support\Facades\Artisan::call('view:cache');
    return 'Application optimized successfully! (Config, Route, and View cache created)';
});

Route::get('/clear-cache', function () {
    \Illuminate\Support\Facades\Artisan::call('optimize:clear');
    return 'All cache cleared successfully!';
});
// Helper route to view logs in browser for production troubleshooting
Route::get('/view-logs', function () {
    $logPath = storage_path('logs/laravel.log');
    if (!file_exists($logPath)) {
        return 'No log file found.';
    }
    $lines = file($logPath);
    $lastLines = array_slice($lines, -100);
    return '<h3>Last 100 lines of laravel.log</h3><pre>' . implode('', array_map('htmlspecialchars', $lastLines)) . '</pre>';
});

// Helper route to test email sending and print SMTP connection/auth errors
Route::get('/test-email', function () {
    $to = request('email');
    $mailer = config('mail.default');
    $host = config("mail.mailers.{$mailer}.host", 'N/A');
    $username = config("mail.mailers.{$mailer}.username", 'N/A');
    $fromAddress = config('mail.from.address', 'N/A');

    if (!$to) {
        return 'Please provide an email address in the URL query, e.g., /test-email?email=your-email@example.com' .
               '<br><br><strong>Current Config:</strong>' .
               '<ul>' .
               '<li>Active Mailer: ' . htmlspecialchars($mailer) . '</li>' .
               '<li>Host: ' . htmlspecialchars($host) . '</li>' .
               '<li>Username: ' . htmlspecialchars($username) . '</li>' .
               '<li>From Address: ' . htmlspecialchars($fromAddress) . '</li>' .
               '</ul>';
    }
    try {
        \Illuminate\Support\Facades\Mail::raw('This is a debug test email from ' . config('app.url'), function($message) use ($to) {
            $message->to($to)->subject('SMTP Debug Test Email');
        });
        return '<h3>Email sent successfully!</h3>' .
               '<ul>' .
               '<li>Recipient: ' . htmlspecialchars($to) . '</li>' .
               '<li>Active Mailer: ' . htmlspecialchars($mailer) . '</li>' .
               '<li>Host: ' . htmlspecialchars($host) . '</li>' .
               '<li>Username: ' . htmlspecialchars($username) . '</li>' .
               '<li>From Address: ' . htmlspecialchars($fromAddress) . '</li>' .
               '</ul>';
    } catch (\Exception $e) {
        return '<h3>Failed to send email</h3>' .
               '<p><strong>Error Message:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>' .
               '<ul>' .
               '<li>Active Mailer: ' . htmlspecialchars($mailer) . '</li>' .
               '<li>Host: ' . htmlspecialchars($host) . '</li>' .
               '<li>Username: ' . htmlspecialchars($username) . '</li>' .
               '<li>From Address: ' . htmlspecialchars($fromAddress) . '</li>' .
               '</ul>';
    }
});
});

// Staff login, logout and password reset: cafe hosts and the Super Admin host
Route::middleware('host:tenant,admin')->group(__DIR__.'/auth.php');