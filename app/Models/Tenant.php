<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\SoftDeletes;

class Tenant extends Model
{
    use HasFactory, SoftDeletes;
    protected $connection = 'mysql';
    protected $fillable = ['subdomain', 'custom_domain', 'name', 'upi_id', 'is_active', 'expires_at', 'logo', 'tagline', 'address', 'city', 'state', 'pincode', 'phone', 'whatsapp_number', 'gst_number', 'gst_mode', 'gst_rate', 'dine_in_enabled', 'takeaway_enabled', 'home_delivery_enabled', 'cash_enabled', 'online_enabled', 'disable_home_page', 'starting_token', 'floor_plans', 'enabled_menus', 'item_loader', 'item_placeholder'];

    protected $casts = [
        'dine_in_enabled' => 'boolean',
        'takeaway_enabled' => 'boolean',
        'home_delivery_enabled' => 'boolean',
        'cash_enabled' => 'boolean',
        'online_enabled' => 'boolean',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
        'disable_home_page' => 'boolean',
        'floor_plans' => 'array',
        'enabled_menus' => 'array',
    ];

    /** Home page pictures a cafe can choose, besides 'random'. Drawn in partials/item-art. */
    public const ITEM_LOADERS = ['cloche' => 'Cloche', 'pan' => 'Tadka Pan', 'burger' => 'Burger Stack'];
    public const ITEM_PLACEHOLDERS = ['plate' => 'Plate', 'hat' => 'Chef Hat', 'bowl' => 'Bowl'];

    /** Menus the Super Admin can switch on and off for a cafe. Every new sidebar menu is added here. */
    public const MENUS = [
        'dashboard'     => ['label' => 'Dashboard',         'icon' => 'fa-home',               'desc' => 'Main dashboard & analytics'],
        'pos'           => ['label' => 'POS Screen',        'icon' => 'fa-cash-register',      'desc' => 'Point of sale terminal'],
        'express_pos'   => ['label' => 'Express POS',       'icon' => 'fa-bolt',               'desc' => 'Quick-order express POS'],
        'table_view'    => ['label' => 'Table View',        'icon' => 'fa-th-large',           'desc' => 'Floor & table layout'],
        'kds'           => ['label' => 'Kitchen Display',   'icon' => 'fa-fire-alt',           'desc' => 'Live kitchen order screen'],
        'cds'           => ['label' => 'Counter Display',   'icon' => 'fa-desktop',            'desc' => 'Customer counter screen'],
        'tables'        => ['label' => 'Tables & QR Codes', 'icon' => 'fa-qrcode',             'desc' => 'Add tables, print QR codes'],
        'catalog'       => ['label' => 'Catalog',           'icon' => 'fa-list',               'desc' => 'Menu items & categories'],
        'orders'        => ['label' => 'Orders',            'icon' => 'fa-shopping-cart',      'desc' => 'View & manage orders'],
        'relationships' => ['label' => 'Relationships',     'icon' => 'fa-user-friends',       'desc' => 'Customers & coupons'],
        'inventory'     => ['label' => 'Inventory',         'icon' => 'fa-boxes',              'desc' => 'Ingredients & recipes'],
        'bar'           => ['label' => 'Bar Console',       'icon' => 'fa-glass-martini-alt',  'desc' => 'Bar wastage & excise'],
        'shifts'        => ['label' => 'Shift History',     'icon' => 'fa-history',            'desc' => 'Open/close shift records'],
        'financials'    => ['label' => 'Financials',        'icon' => 'fa-file-invoice-dollar','desc' => 'Expenses, payments, reports'],
        'staff'         => ['label' => 'Staff Profiles',    'icon' => 'fa-id-badge',           'desc' => 'Staff details, joining, working hours'],
        'attendance'    => ['label' => 'Attendance & Leave', 'icon' => 'fa-calendar-check',    'desc' => 'Attendance, leaves and holidays'],
        'payroll'       => ['label' => 'Salary',            'icon' => 'fa-money-check-alt',    'desc' => 'Salary, overtime and extra duty'],
        'my_work'       => ['label' => 'My Work',           'icon' => 'fa-calendar-day',       'desc' => 'Staff see their own attendance, leaves, slips'],
        'settings'      => ['label' => 'System Settings',   'icon' => 'fa-cog',                'desc' => 'Store, payments, logins, roles, logs. Off: only you can change them'],
    ];

    /** Menus that had no switch of their own before: until they get one they follow the menu they belonged to. */
    private const SPLIT_FROM = ['tables' => 'table_view', 'my_work' => 'attendance'];

    /** Lists saved before switched-off menus were written down ("-bar") only knew these. */
    private const FIRST_MENUS = [
        'dashboard', 'pos', 'express_pos', 'table_view', 'kds', 'cds', 'catalog', 'orders',
        'relationships', 'inventory', 'bar', 'shifts', 'financials',
    ];

    /** @return string[] what a customer can choose in the online menu */
    public function orderTypes(): array
    {
        $types = array_keys(array_filter([
            'Dine-in' => $this->dine_in_enabled,
            'Takeaway' => $this->takeaway_enabled,
            'Home Delivery' => $this->home_delivery_enabled,
        ]));

        return $types ?: ['Takeaway']; // nothing switched on: the checkout shows no choice and sends this
    }

    /** @return string[] only methods that can really be paid with */
    public function onlineMenuPaymentMethods(bool $payuActive): array
    {
        $methods = array_keys(array_filter([
            'Cash' => $this->cash_enabled,
            'UPI' => $this->online_enabled && ($payuActive || $this->upi_id),
            'PayU' => $this->online_enabled && $payuActive,
        ]));

        return $methods ?: ['Cash'];
    }

    /**
     * Is this menu on for the cafe? null = all on. A list holds the menus that are on, and
     * "-key" for each one switched off. A menu in neither is newer than the list: it is on
     * until the Super Admin switches it off, so a new menu never goes missing by itself.
     *
     * Super Admins see every menu, see menuOpen().
     */
    public function isMenuEnabled(string $key): bool
    {
        $saved = $this->enabled_menus;
        if ($saved === null || in_array($key, $saved, true)) {
            return true;
        }

        if (in_array('-'.$key, $saved, true) || in_array($key, self::FIRST_MENUS, true)) {
            return false;
        }

        return ! isset(self::SPLIT_FROM[$key]) || $this->isMenuEnabled(self::SPLIT_FROM[$key]);
    }

    /** May the logged-in user use one of these menus in the current cafe? Also in views: @menu('orders') */
    public static function menuOpen(string ...$keys): bool
    {
        $cafe = app()->bound('tenant') ? app('tenant') : null;
        if (! $cafe || auth()->user()?->isSuperAdmin()) {
            return true;
        }

        return collect($keys)->contains(fn ($key) => $cafe->isMenuEnabled($key));
    }

    /** @param  string[]  $ticked  from the Super Admin screen; null when everything is on */
    public static function menusFromForm(array $ticked): ?array
    {
        $on = array_values(array_intersect(array_keys(self::MENUS), $ticked));
        $off = array_values(array_diff(array_keys(self::MENUS), $on));

        return $off ? array_merge($on, array_map(fn ($key) => '-'.$key, $off)) : null;
    }
}
