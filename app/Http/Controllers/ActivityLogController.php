<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** cp/logs: who changed what, with the old and new values. */
class ActivityLogController extends Controller
{
    /** model_type => [route of its page, permission to open it] */
    private const PAGES = [
        'Employee' => ['staff.show', 'staff.manage'],
        'Order' => ['orders.show', 'orders.view'],
        'Ingredient' => ['ingredients.history', 'inventory.manage'],
        'Supplier' => ['suppliers.show', 'suppliers.manage'],
        'SupplierInvoice' => ['purchases.show', 'suppliers.manage'],
    ];

    public function index(Request $request)
    {
        $filters = $request->validate([
            'tab' => 'nullable|in:important,'.implode(',', array_keys(ActivityLog::AREAS)),
            'staff' => ['nullable', 'regex:/^(system|\d+)$/'],
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
            'q' => 'nullable|string|max:100',
        ]);
        $tab = $filters['tab'] ?? null;

        $logs = ActivityLog::with(['user' => fn ($q) => $q->withTrashed()])
            ->when($tab === 'important', fn ($q) => $q->important())
            ->when($tab && $tab !== 'important', fn ($q) => $q->whereIn('model_type', array_keys(array_filter(ActivityLog::TYPES, fn ($type) => $type[1] === $tab))))
            ->when($filters['staff'] ?? null, fn ($q, $staff) => $staff === 'system' ? $q->whereNull('user_id') : $q->where('user_id', $staff))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($filters['q'] ?? null, fn ($q, $text) => $q->where('details', 'like', '%'.addcslashes($text, '%_\\').'%'))
            ->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('admin.logs.index', [
            'logs' => $logs,
            'names' => $this->namesOf($logs->getCollection()),
            'tab' => $tab,
            'pages' => array_filter(self::PAGES, fn ($page) => $request->user()->can($page[1])),
            'staff' => User::withTrashed()->orderBy('name')->get(['id', 'name', 'deleted_at']),
        ]);
    }

    /** Names for rows written before names were kept. @return array<string, string> "Item-5" => "Burger" */
    private function namesOf(Collection $logs): array
    {
        $names = [];
        foreach ($logs->filter(fn ($log) => $log->subject === null)->groupBy('model_type') as $type => $rows) {
            $class = 'App\\Models\\'.$type;
            if (! isset(ActivityLog::TYPES[$type]) || ! class_exists($class) || ! method_exists($class, 'activityName')) {
                continue;
            }
            $query = in_array(SoftDeletes::class, class_uses_recursive($class), true) ? $class::withTrashed() : $class::query();
            foreach ($query->whereIn('id', $rows->pluck('model_id')->unique())->get() as $model) {
                $names[$type.'-'.$model->id] = $model->activityName();
            }
        }

        return $names;
    }
}
