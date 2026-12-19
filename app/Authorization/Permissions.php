<?php

namespace App\Authorization;

use App\Models\Tenant;

/**
 * Catalogue of tenant-level permissions and the default access of each role.
 *
 * - Permissions are stored per tenant database (Spatie laravel-permission).
 * - "Admin" is the cafe owner: always has every permission (Gate::before).
 * - "Super Admin" is the platform owner: bypasses everything; never seeded
 *   into tenant databases by this catalogue.
 * - Store admins can change what the other roles may do on the Roles screen;
 *   RolePermissionSync never undoes those changes (see its docblock).
 *
 * When a phase adds a module, add its permissions here and ship a migration
 * that calls RolePermissionSync::run().
 */
final class Permissions
{
    public const SUPER_ADMIN = 'Super Admin';
    public const ADMIN = 'Admin';

    /**
     * Permission name => label, grouped by module (group = heading on the Roles screen).
     */
    public const GROUPS = [
        'Dashboard' => [
            'dashboard.view' => 'View sales dashboard',
        ],
        'POS & Orders' => [
            'pos.use' => 'Use POS / Express POS (take orders at counter)',
            'orders.view' => 'View orders and print invoices',
            'orders.update_status' => 'Change order status / hand over orders',
            'orders.cancel' => 'Cancel orders',
            'orders.edit' => 'Change items of an unpaid order, also after 60 seconds',
            'tables.view' => 'View table status',
            'tables.manage' => 'Manage tables and print QR codes',
        ],
        'Kitchen & Counter Display' => [
            'kds.view' => 'Open Kitchen Display (KDS)',
            'kds.update' => 'Update preparation status on KDS',
            'cds.view' => 'Open Counter Display (CDS)',
        ],
        'Payments & Accounts' => [
            'payments.view' => 'View payments',
            'payments.collect' => 'Collect / mark payments as paid',
            'payments.export' => 'Export payments',
            'reports.view' => 'View business reports',
            'expenses.manage' => 'Manage expenses',
        ],
        'Shifts' => [
            'shifts.use' => 'Open / close shift and record petty cash',
        ],
        'Menu' => [
            'menu.manage' => 'Manage menu items and categories',
        ],
        'Customers & Coupons' => [
            'customers.manage' => 'Manage customers',
            'coupons.manage' => 'Manage coupons',
        ],
        'Inventory & Bar' => [
            'inventory.manage' => 'Manage ingredients and recipes',
            'bar.manage' => 'Bar console (wastage, happy hours, excise)',
            'suppliers.manage' => 'Suppliers, purchase bills and payments to suppliers',
        ],
        'Staff & Salary' => [
            'staff.manage' => 'Staff profiles (without the salary)',
            'attendance.manage' => 'Mark attendance and see attendance reports',
            'leaves.manage' => 'Approve leaves, manage holidays and leave types',
            'payroll.manage' => 'See and change salaries, overtime, extra duty and salary payments',
        ],
        'Administration' => [
            'users.manage' => 'Manage staff login accounts',
            'roles.manage' => 'Manage roles and permissions',
            'settings.manage' => 'Store and payment settings',
            'logs.view' => 'View activity logs',
        ],
    ];

    /**
     * Default permissions of each built-in role ("*" = every permission).
     * Applied when a role or a permission is first created; afterwards the
     * store admin is in control.
     */
    public const DEFAULT_ROLES = [
        self::ADMIN => ['*'],
        'Manager' => [
            'dashboard.view', 'pos.use', 'orders.view', 'orders.update_status', 'orders.cancel', 'orders.edit', 'tables.view', 'tables.manage',
            'kds.view', 'kds.update', 'cds.view',
            'payments.view', 'payments.collect', 'payments.export', 'reports.view', 'expenses.manage',
            'shifts.use', 'menu.manage', 'customers.manage', 'coupons.manage', 'inventory.manage', 'bar.manage', 'suppliers.manage',
            'attendance.manage', 'leaves.manage',
            'logs.view',
        ],
        'Cashier' => [
            'pos.use', 'orders.view', 'orders.update_status', 'tables.view', 'cds.view',
            'payments.view', 'payments.collect', 'shifts.use', 'customers.manage',
        ],
        'Kitchen' => [
            'kds.view', 'kds.update',
        ],
        'Accountant' => [
            'dashboard.view', 'orders.view', 'payments.view', 'payments.export', 'reports.view', 'expenses.manage',
        ],
        'HR' => [
            'staff.manage', 'attendance.manage', 'leaves.manage', 'payroll.manage',
        ],
        'Waiter' => [
            'pos.use', 'orders.view', 'tables.view', 'cds.view', 'shifts.use',
        ],
    ];

    /**
     * Where a user lands after login, in order of preference: the first page
     * they are allowed to open. route name => [permission, menu of the cafe].
     */
    public const LANDING_PAGES = [
        'dashboard' => ['dashboard.view', 'dashboard'],
        'pos.index' => ['pos.use', 'pos'],
        'pos.express' => ['pos.use', 'express_pos'],
        'kds.index' => ['kds.view', 'kds'],
        'cds.index' => ['cds.view', 'cds'],
        'orders.index' => ['orders.view', 'orders'],
        'tables.index' => ['tables.view', 'table_view'],
        'reports.index' => ['reports.view', 'financials'],
        'payments.index' => ['payments.view', 'financials'],
        'expenses.index' => ['expenses.manage', 'financials'],
        'items.index' => ['menu.manage', 'catalog'],
        'tables.manage' => ['tables.manage', 'tables'],
        'customers.index' => ['customers.manage', 'relationships'],
        'coupons.index' => ['coupons.manage', 'relationships'],
        'ingredients.index' => ['inventory.manage', 'inventory'],
        'suppliers.index' => ['suppliers.manage', 'inventory'],
        'bar.wastage.index' => ['bar.manage', 'bar'],
        'shifts.index' => ['shifts.use', 'shifts'],
        'staff.index' => ['staff.manage', 'staff'],
        'attendance.index' => ['attendance.manage', 'attendance'],
        'leaves.index' => ['leaves.manage', 'attendance'],
        'payroll.index' => ['payroll.manage', 'payroll'],
        'settings.index' => ['settings.manage', 'settings'],
        'users.index' => ['users.manage', 'settings'],
    ];

    /**
     * Route name of the first page this user may open (used after login and
     * by /cp/dashboard for users without dashboard access).
     */
    public static function landingRouteFor($user): string
    {
        foreach (self::LANDING_PAGES as $route => [$permission, $menu]) {
            if ($user->can($permission) && Tenant::menuOpen($menu)) {
                return $route;
            }
        }

        return 'profile.edit';
    }

    /** @return string[] every permission name */
    public static function all(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::GROUPS)));
    }

    /** @return string[] default permissions for a built-in role */
    public static function defaultsFor(string $role): array
    {
        $defaults = self::DEFAULT_ROLES[$role] ?? [];

        return $defaults === ['*'] ? self::all() : $defaults;
    }

    /** Roles whose name and existence the store admin cannot change. */
    public static function isProtectedRole(string $role): bool
    {
        return in_array($role, [self::SUPER_ADMIN, self::ADMIN], true);
    }
}
