<?php

namespace App\Http\Controllers;

use App\Realtime\Etag;
use App\Services\Reports\SalesReport;
use App\Support\Csv;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SalesReportController extends Controller
{
    private const HEAD = ['Orders', 'Order value', 'Discount', 'Net sales', 'Still to collect', 'Cancelled orders', 'Cancelled value', 'Cash', 'UPI', 'Other', 'Collected', 'Refunded', 'GST on orders'];

    public function __construct(private SalesReport $sales)
    {
    }

    /** Today's figures for the dashboard, asked for every few seconds. */
    public function live(Request $request)
    {
        $data = ['date' => now()->toDateString()] + $this->sales->today();

        return Etag::json($request, json_encode($data), fn () => $data);
    }

    public function daily(Request $request)
    {
        $data = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from']);
        $to = isset($data['to']) ? Carbon::parse($data['to']) : now()->startOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->subDays(29);
        if ($from->gt($to)) {
            $to = $from->copy();
        }
        if ($from->diffInDays($to) > 366) {
            return back()->withErrors('Choose a period of at most one year.');
        }

        $days = $this->sales->days($from, $to);
        $total = $this->sales->total($days);
        if ($request->query('export') === 'csv') {
            return $this->csv("sales-{$from->toDateString()}-to-{$to->toDateString()}.csv", 'Date', $days, $total);
        }

        return view('admin.reports.daily', ['tab' => 'daily', 'from' => $from, 'to' => $to, 'days' => $days->reverse(), 'total' => $total]);
    }

    public function weekly(Request $request)
    {
        $data = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
        $start = Carbon::parse($data['date'] ?? now())->min(now())->startOfWeek(Carbon::MONDAY)->startOfDay();
        $end = $start->copy()->addDays(6);

        $before = $start->copy()->subWeeks(7); // this week and the 7 before it, in one go
        $weeks = $this->sales->days($before, $end)->groupBy(fn ($day, $date) => Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString(), true);
        $totals = $weeks->map(fn ($days) => $this->sales->total($days));
        $days = $weeks[$start->toDateString()];

        if ($request->query('export') === 'csv') {
            return $this->csv("week-{$start->toDateString()}.csv", 'Date', $days, $totals[$start->toDateString()]);
        }

        // A week that is still running is compared with the same days of the week before, not with all of it
        $running = $end->isFuture();
        $lastDays = $weeks[$start->copy()->subWeek()->toDateString()];
        $last = $this->sales->total($running ? $lastDays->take(now()->startOfDay()->diffInDays($start) + 1) : $lastDays);

        return view('admin.reports.weekly', [
            'tab' => 'weekly', 'start' => $start, 'end' => $end, 'days' => $days, 'total' => $totals[$start->toDateString()], 'last' => $last, 'running' => $running,
            'weeks' => $totals->reverse(), 'items' => $this->sales->bestSellers($start, $end), 'methods' => $this->sales->paymentMethods($start, $end),
        ]);
    }

    private function csv(string $name, string $first, $days, array $total)
    {
        $rows = $days->map(fn ($day, $date) => [$date, ...array_values($day)])->values()->push(['Total', ...array_values($total)]);

        return Csv::download($name, [$first, ...self::HEAD], $rows);
    }
}
