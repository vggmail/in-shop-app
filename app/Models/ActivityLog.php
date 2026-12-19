<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Who did what, when, and what it was before. `details` is JSON:
 * {"_name": "Burger", "price": {"old": 50, "new": 60}}. Rows written before this
 * format hold only the new values ({"price": 60}); both are readable.
 */
class ActivityLog extends Model
{
    /** model_type => [name on the screen, tab] */
    public const TYPES = [
        'Order' => ['Order', 'orders'],
        'Item' => ['Menu item', 'menu'],
        'ItemVariant' => ['Size', 'menu'],
        'ItemExtra' => ['Add-on', 'menu'],
        'ModifierGroup' => ['Add-on group', 'menu'],
        'ModifierOption' => ['Add-on option', 'menu'],
        'Category' => ['Category', 'menu'],
        'RestaurantTable' => ['Table', 'menu'],
        'Ingredient' => ['Ingredient', 'stock'],
        'Recipe' => ['Recipe', 'stock'],
        'Supplier' => ['Supplier', 'stock'],
        'SupplierInvoice' => ['Purchase bill', 'stock'],
        'SupplierPayment' => ['Supplier payment', 'stock'],
        'User' => ['Staff account', 'staff'],
        'Role' => ['Role', 'staff'],
        'Employee' => ['Staff profile', 'staff'],
        'StaffAttendance' => ['Attendance', 'staff'],
        'LeaveRequest' => ['Leave', 'staff'],
        'LeaveType' => ['Leave type', 'staff'],
        'Holiday' => ['Holiday', 'staff'],
        'HrSettings' => ['Staff rules', 'staff'],
        'SalarySlip' => ['Salary', 'staff'],
        'Coupon' => ['Coupon', 'money'],
        'HappyHour' => ['Happy hour', 'money'],
        'Expense' => ['Expense', 'money'],
        'Customer' => ['Customer', 'money'],
        'StoreSettings' => ['Store settings', 'settings'],
        'PaymentSettings' => ['Payment settings', 'settings'],
    ];

    /** Tabs of the screen. */
    public const AREAS = [
        'orders' => 'Orders',
        'menu' => 'Menu & tables',
        'stock' => 'Stock & suppliers',
        'staff' => 'Staff & access',
        'money' => 'Offers, customers & expenses',
        'settings' => 'Settings',
    ];

    /** Never written down: secrets, and fields that say nothing to a reader. */
    private const HIDDEN = [
        'id', 'created_at', 'updated_at', 'deleted_at', 'email_verified_at', 'sort_order', 'slug',
        'password', 'remember_token', 'pin', 'device_token', 'qr_token', 'settings', 'delivery_address',
        'idempotency_key', 'idempotency_hash', 'basic_salary', 'overtime_rate', // salaries are for payroll.manage only
        'created_by', 'marked_by', 'decided_by', 'decided_at', 'overtime_manual',
    ];

    protected $fillable = ['user_id', 'action', 'model_type', 'model_id', 'details', 'ip_address'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** @param  array<string, array{old: mixed, new: mixed}>  $changes */
    public static function record(string $action, string $type, int $id, ?string $name, array $changes = [], ?int $userId = null): self
    {
        $short = fn ($value) => is_string($value) ? Str::limit($value, 200) : $value;

        return self::create([
            'user_id' => $userId ?? auth()->id(),
            'action' => $action,
            'model_type' => $type,
            'model_id' => $id,
            'details' => json_encode(['_name' => $short($name)] + array_map(fn ($c) => ['old' => $short($c['old']), 'new' => $short($c['new'])], $changes), JSON_UNESCAPED_UNICODE),
            'ip_address' => request()->ip(),
        ]);
    }

    /** What a save changes or just changed on a model, without secrets and noise. */
    public static function changesOf(Model $model): array
    {
        $changes = [];
        foreach ($model->getChanges() ?: $model->getDirty() as $field => $new) {
            $old = $model->getRawOriginal($field);
            $same = $old == $new && is_numeric($old) && is_numeric($new); // 50 and "50.00"
            if ($same || in_array($field, self::HIDDEN, true) || (str_ends_with($field, '_id') && $field !== 'category_id')) {
                continue;
            }
            if ($field === 'category_id') {
                $names = Category::withTrashed()->whereIn('id', [$old, $new])->pluck('name', 'id');
                [$field, $old, $new] = ['category', $names[$old] ?? null, $names[$new] ?? null];
            }
            $changes[$field] = ['old' => $old, 'new' => $new];
        }

        return $changes;
    }

    /** Name of the thing at that moment ("Burger"), or null for old rows that did not keep it. */
    public function getSubjectAttribute(): ?string
    {
        $details = $this->decoded();

        return $details['_name'] ?? $details['customer_name'] ?? null;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::TYPES[$this->model_type][0] ?? Str::headline($this->model_type);
    }

    /** @return array<int, array{field: string, old: ?string, new: ?string}> ready to print */
    public function getChangeListAttribute(): array
    {
        $list = [];
        foreach ($this->decoded() as $field => $value) {
            if (in_array($field, ['_name', 'customer_name', 'customer_phone'], true) || in_array($field, self::HIDDEN, true)) {
                continue;
            }
            $isPair = is_array($value) && array_key_exists('new', $value);
            $list[] = [
                'field' => Str::ucfirst(str_replace('_', ' ', Str::snake($field))),
                'old' => $isPair ? self::printable($field, $value['old'] ?? null) : null,
                'new' => self::printable($field, $isPair ? $value['new'] : $value),
            ];
        }

        return $list;
    }

    /** Things an owner wants to see first: deletions, cancelled orders, prices, stock corrections, access, settings. */
    public function scopeImportant(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q
            ->whereIn('action', ['deleted', 'wastage', 'stock corrected', 'PIN Reset'])
            ->orWhere(fn ($q) => $q->where('model_type', 'Order')->where('action', 'updated')->where('details', 'like', '%Cancelled%'))
            ->orWhere(fn ($q) => $q->where('action', 'updated')->where('details', 'like', '%"price":%'))
            ->orWhere(fn ($q) => $q->whereIn('model_type', ['Role', 'User', 'StoreSettings', 'PaymentSettings'])->where('action', '!=', 'login')));
    }

    private function decoded(): array
    {
        $details = json_decode((string) $this->details, true);

        return is_array($details) ? $details : [];
    }

    private static function printable(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_bool($value) || (preg_match('/^(is_|show_)|_enabled$/', $field) && in_array((string) $value, ['0', '1'], true))) {
            return $value ? 'Yes' : 'No';
        }

        return is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value;
    }
}
