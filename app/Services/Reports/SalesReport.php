<?php

namespace App\Services\Reports;

use App\Services\Orders\OrderStatus;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sales and money, day by day. Two things that are easily mixed up are kept apart:
 *
 *  - orders belong to the day they were PLACED: order value, discount, net sales, still to collect, cancelled;
 *  - money belongs to the day it MOVED: collected (cash, UPI, other) and refunded.
 *
 * So net sales and collected of a day differ when an order is paid on another day.
 * Net sales = what the customers were billed less the GST in it, so the cafe's own money;
 * without GST that is order value - discount. Cancelled and refunded orders do not count.
 */
class SalesReport
{
    public const COLUMNS = ['orders', 'gross', 'discount', 'net', 'pending', 'cancelled', 'cancelled_value', 'cash', 'upi', 'other', 'collected', 'refunded', 'tax'];

    /** @return Collection<string, array<string, float|int>> every day of the period, also the empty ones */
    public function days(Carbon $from, Carbon $to): Collection
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();
        $days = collect(CarbonPeriod::create($start, $to->copy()->startOfDay()))
            ->mapWithKeys(fn ($day) => [$day->toDateString() => array_fill_keys(self::COLUMNS, 0)])->all();

        $orders = DB::table('orders')->whereBetween('created_at', [$start, $end])->where('status', '!=', OrderStatus::PENDING_PAYMENT)
            ->selectRaw('DATE(created_at) as day, status, payment_status, COUNT(*) as n, SUM(total_amount) as gross, SUM(discount_amount) as discount, SUM(grand_total) as billed, SUM(tax_amount) as tax')
            ->groupByRaw('DATE(created_at), status, payment_status')->get();
        foreach ($orders as $row) {
            if (! isset($days[$row->day]) || $row->status === OrderStatus::PAYMENT_FAILED) {
                continue;
            }
            $day = &$days[$row->day];
            if ($row->status === OrderStatus::CANCELLED) {
                $day['cancelled'] += (int) $row->n;
                $day['cancelled_value'] += (float) $row->billed;
            } elseif ($row->payment_status !== 'Refunded') {
                $day['orders'] += (int) $row->n;
                $day['gross'] += (float) $row->gross;
                $day['discount'] += (float) $row->discount;
                $day['net'] += (float) $row->billed - (float) $row->tax;
                $day['tax'] += (float) $row->tax;
                $day['pending'] += $row->payment_status === 'Paid' ? 0 : (float) $row->billed;
            }
            unset($day);
        }

        // Money in, also if it was given back later: that is in "refunded" on its own day
        $paid = DB::table('payments')->whereBetween('paid_at', [$start, $end])->whereIn('status', ['Paid', 'Refunded'])
            ->selectRaw('DATE(paid_at) as day, method, SUM(amount) as amount')->groupByRaw('DATE(paid_at), method')->get();
        foreach ($paid as $row) {
            if (isset($days[$row->day])) {
                $days[$row->day][self::bucket($row->method)] += (float) $row->amount;
                $days[$row->day]['collected'] += (float) $row->amount;
            }
        }
        $refunds = DB::table('payments')->whereBetween('refunded_at', [$start, $end])->where('status', 'Refunded')
            ->selectRaw('DATE(refunded_at) as day, SUM(COALESCE(refund_amount, amount)) as amount')->groupByRaw('DATE(refunded_at)')->get();
        foreach ($refunds as $row) {
            if (isset($days[$row->day])) {
                $days[$row->day]['refunded'] += (float) $row->amount;
            }
        }

        return collect($days)->map(fn ($day) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $day));
    }

    /** @param  Collection<string, array<string, float|int>>  $days */
    public function total(Collection $days): array
    {
        return collect(self::COLUMNS)->mapWithKeys(fn ($c) => [$c => round($days->sum($c), 2)])->all();
    }

    public function today(): array
    {
        return $this->total($this->days(now(), now()));
    }

    /** @return Collection<int, object{method: string, count: int, amount: float}> */
    public function paymentMethods(Carbon $from, Carbon $to): Collection
    {
        return DB::table('payments')->whereBetween('paid_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->whereIn('status', ['Paid', 'Refunded'])
            ->selectRaw('method, COUNT(*) as count, SUM(amount) as amount')->groupBy('method')->orderByDesc('amount')->get();
    }

    /** @return Collection<int, object{name: string, quantity: int, amount: float}> */
    public function bestSellers(Carbon $from, Carbon $to, int $limit = 10): Collection
    {
        $name = "COALESCE(order_items.item_name, items.name, 'Deleted item')";

        return DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->leftJoin('items', 'items.id', '=', 'order_items.item_id')
            ->whereBetween('orders.created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->whereNotIn('orders.status', [OrderStatus::PENDING_PAYMENT, ...OrderStatus::VOID])->where('orders.payment_status', '!=', 'Refunded')
            ->selectRaw("{$name} as name, SUM(order_items.quantity) as quantity, SUM(order_items.total) as amount")
            ->groupByRaw($name)->orderByDesc('quantity')->orderByDesc('amount')->limit($limit)->get();
    }

    private static function bucket(?string $method): string
    {
        return match (strtolower((string) $method)) {
            'cash' => 'cash',
            'upi' => 'upi',
            default => 'other',
        };
    }
}
