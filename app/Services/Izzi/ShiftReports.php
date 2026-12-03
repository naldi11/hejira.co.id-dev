<?php

namespace App\Services\Izzi;

use App\Models\CashierShift;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Izzi cash drawer (laci kasir) report. Every Izzi sale carries its shift_id, so a
 * shift's figures are simply its own sales; amounts are net of cancellations.
 */
class ShiftReports
{
    private const METHOD = "CASE WHEN payment_type = 'cash' THEN 'cash' ELSE COALESCE(payment_method, 'transfer') END";

    public function __construct(private Pricing $pricing, private Sales $sales) {}

    /** Shifts of a branch, filtered by opening date (WIB), cashier and note/cashier search. */
    public function query(int $branchId, array $f, ?int $onlyUserId = null): Builder
    {
        return CashierShift::where('entity', 'izzi')->where('branch_id', $branchId)
            ->when($onlyUserId, fn ($q) => $q->where('user_id', $onlyUserId))
            ->when(!empty($f['cashier_id']), fn ($q) => $q->where('user_id', $f['cashier_id']))
            ->when(!empty($f['date_from']), fn ($q) => $q->where('opened_at', '>=', $f['date_from'].' 00:00:00'))
            ->when(!empty($f['date_to']), fn ($q) => $q->where('opened_at', '<', Carbon::parse($f['date_to'])->addDay()->toDateString().' 00:00:00'))
            ->when(!empty($f['search']), fn ($q) => $q->where(fn ($w) => $w->where('note', 'like', '%'.$f['search'].'%')
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$f['search'].'%'))));
    }

    /** Sales totals for many shifts in one query, keyed by shift id. */
    public function totals(Collection $shiftIds): Collection
    {
        if ($shiftIds->isEmpty()) return collect();
        return DB::table('izzi_sales')->whereIn('shift_id', $shiftIds)->groupBy('shift_id')->select('shift_id')
            ->selectRaw("COUNT(*) as transactions, COALESCE(SUM(COALESCE(subtotal, total)), 0) as subtotal, COALESCE(SUM(discount), 0) as discount,
                COALESCE(SUM(total), 0) as total, COALESCE(SUM(net_total), 0) as net_total,
                COALESCE(SUM(CASE WHEN payment_type = 'cash' THEN net_total ELSE 0 END), 0) as cash,
                COALESCE(SUM(CASE WHEN payment_type = 'cash' THEN 0 ELSE net_total END), 0) as non_cash")
            ->get()->keyBy('shift_id')->map(fn ($r) => collect((array) $r)->except('shift_id')->map(fn ($v) => (int) $v)->all());
    }

    /** Net sales per payment method for many shifts: [shift_id => ['cash' => 15000, 'qris' => ...]]. */
    public function methods(Collection $shiftIds): Collection
    {
        if ($shiftIds->isEmpty()) return collect();
        return DB::table('izzi_sales')->whereIn('shift_id', $shiftIds)->groupBy('shift_id')->groupByRaw(self::METHOD)
            ->select('shift_id')->selectRaw(self::METHOD.' as method, SUM(net_total) as total')->get()
            ->groupBy('shift_id')->map(fn ($rows) => $rows->pluck('total', 'method')->map(fn ($v) => (int) $v)->all());
    }

    /** Totals over every shift a filtered query matches, in two aggregate queries. */
    public function summary(Builder $shifts): array
    {
        $ids = (clone $shifts)->select('id');
        $sales = DB::table('izzi_sales')->whereIn('shift_id', $ids->toBase())
            ->selectRaw("COUNT(*) as transactions, COALESCE(SUM(discount), 0) as discount, COALESCE(SUM(net_total), 0) as net_total,
                COALESCE(SUM(CASE WHEN payment_type = 'cash' THEN net_total ELSE 0 END), 0) as cash,
                COALESCE(SUM(CASE WHEN payment_type = 'cash' THEN 0 ELSE net_total END), 0) as non_cash")->first();
        $drawer = (clone $shifts)->toBase()->selectRaw("COUNT(*) as shifts, COALESCE(SUM(total_expenses), 0) as expenses,
            COALESCE(SUM(CASE WHEN status = 'closed' THEN discrepancy ELSE 0 END), 0) as discrepancy")->first();
        return array_map('intval', [...(array) $sales, ...(array) $drawer]);
    }

    /** One row of the shift list / export. */
    public function row(CashierShift $shift, array $totals): array
    {
        $empty = ['transactions' => 0, 'subtotal' => 0, 'discount' => 0, 'total' => 0, 'net_total' => 0, 'cash' => 0, 'non_cash' => 0];
        $t = $totals + $empty;
        $expenses = (int) $shift->total_expenses;
        $expected = $shift->status === 'open' ? (int) $shift->starting_cash + $t['cash'] - $expenses : (int) $shift->expected_cash;
        return [
            'id' => $shift->id, 'user_id' => $shift->user_id, 'cashier' => $shift->user?->name, 'status' => $shift->status,
            'opened_at' => $shift->opened_at?->toIso8601String(), 'closed_at' => $shift->closed_at?->toIso8601String(),
            'starting_cash' => (int) $shift->starting_cash, 'expenses' => $expenses, 'expected_cash' => $expected,
            'actual_cash' => $shift->actual_cash === null ? null : (int) $shift->actual_cash,
            'discrepancy' => $shift->discrepancy === null ? null : (int) $shift->discrepancy, 'note' => $shift->note,
            'transactions' => $t['transactions'], 'subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'total' => $t['total'],
            'cancelled' => $t['total'] - $t['net_total'], 'net_total' => $t['net_total'], 'cash' => $t['cash'], 'non_cash' => $t['non_cash'],
        ];
    }

    /** Everything about one shift, shared by the detail page and the printed report. */
    public function report(CashierShift $shift): array
    {
        $shift->loadMissing('user:id,name', 'branch');
        $labels = $this->pricing->methodLabels();
        $time = fn ($v) => Carbon::parse($v)->timezone('Asia/Jakarta')->format('d/m/Y H:i');
        $row = $this->row($shift, $this->totals(collect([$shift->id]))->get($shift->id, []));

        $transactions = DB::table('izzi_sales')->where('shift_id', $shift->id)->orderBy('id')->get()
            ->map(fn ($s) => ['id' => $s->id, 'number' => $s->number, 'time' => $time($s->created_at), 'customer' => $s->customer_name ?: 'Umum',
                'table_number' => $s->table_number, 'payment' => $this->pricing->labelFor($s->payment_method, $s->payment_type, $labels),
                'reference' => $s->payment_reference, 'subtotal' => (int) ($s->subtotal ?? $s->total), 'discount' => (int) $s->discount,
                'total' => (int) $s->total, 'net_total' => (int) $s->net_total, 'status' => $s->status]);

        $menus = DB::table('izzi_sale_lines as l')->join('izzi_sales as s', 's.id', '=', 'l.sale_id')->where('s.shift_id', $shift->id)
            ->groupBy('l.menu_id')->select('l.menu_id')
            ->selectRaw('MAX(l.menu_name) as name, MAX(l.menu_type) as menu_type, SUM(l.quantity) as quantity, SUM(l.cancelled_quantity) as cancelled,
                SUM(l.quantity - l.cancelled_quantity) as net_quantity, SUM((l.quantity - l.cancelled_quantity) * l.price) as revenue,
                SUM((l.quantity - l.cancelled_quantity) * l.incentive_per_unit) as incentive')
            ->orderByDesc('net_quantity')->orderBy('name')->get()
            ->map(fn ($m) => ['menu_id' => $m->menu_id, 'name' => $m->name, 'menu_type' => $m->menu_type, 'quantity' => (int) $m->quantity,
                'cancelled' => (int) $m->cancelled, 'net_quantity' => (int) $m->net_quantity, 'revenue' => (int) $m->revenue, 'incentive' => (int) $m->incentive]);

        $cancellations = DB::table('izzi_cancellations as c')->join('izzi_sales as s', 's.id', '=', 'c.sale_id')->where('s.shift_id', $shift->id)
            ->orderBy('c.id')->get(['c.id', 's.id as sale_id', 's.number', 'c.reason', 'c.items', 'c.refund_amount', 'c.actor_name', 'c.created_at'])
            ->map(fn ($c) => ['id' => $c->id, 'sale_id' => $c->sale_id, 'number' => $c->number, 'reason' => $c->reason, 'refund' => (int) $c->refund_amount,
                'actor' => $c->actor_name, 'time' => $time($c->created_at),
                'items' => collect(json_decode($c->items, true) ?: [])->map(fn ($i) => $i['menu_name'].' ×'.((int) $i['unused'] + (int) $i['wasted']))->implode(', ')]);

        return [
            'shift' => $row + ['branch' => $shift->branch?->name, 'opened' => $shift->opened_at ? $time($shift->opened_at) : null,
                'closed' => $shift->closed_at ? $time($shift->closed_at) : null],
            'methods' => $this->sales->methodSummary($shift),
            'transactions' => $transactions,
            'menus' => $menus,
            'heavy_quantity' => $menus->where('menu_type', 'berat')->sum('net_quantity'),
            'incentive' => $menus->sum('incentive'),
            'cancellations' => $cancellations,
            'expenses' => collect($shift->expenses_detail ?: [])->map(fn ($e) => ['description' => (string) ($e['description'] ?? ''), 'amount' => (int) ($e['amount'] ?? 0)])->values(),
        ];
    }
}
