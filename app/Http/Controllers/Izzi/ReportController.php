<?php

namespace App\Http\Controllers\Izzi;

use App\Exports\Izzi\MenuSalesReportExport;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\Izzi\{Access, Pricing};
use App\Support\ListPage;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Izzi menu sales & "menu berat" incentive report. Every figure is read from the
 * per-line snapshot taken at checkout, so later price/incentive changes never
 * rewrite history. Cancelled portions are excluded from the net quantity.
 */
class ReportController extends Controller
{
    private const NET = '(l.quantity - l.cancelled_quantity)';

    public function __construct(private Access $access) {}

    private function filters(Request $request): array
    {
        $user = $request->user();
        $global = $user->hasRole('owner') || $user->hasRole('super_admin');
        $data = $request->validate([
            'branch_id' => ['nullable', $global ? 'regex:/^(all|\d+)$/' : 'integer'],
            'date_from' => 'nullable|date_format:Y-m-d', 'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from',
            'cashier_id' => 'nullable|integer', 'menu_id' => 'nullable|integer',
            'menu_type' => ['nullable', Rule::in(array_keys(Pricing::MENU_TYPES))], 'order_type' => 'nullable|string|max:30', 'payment' => 'nullable|string|max:30',
            'search' => 'nullable|string|max:100', 'tab' => 'nullable|in:detail,cashier,menu,daily',
        ]);
        $allBranches = $global && ($data['branch_id'] ?? null) === 'all';
        $branch = $this->access->branch($user, $allBranches || empty($data['branch_id']) ? null : (int) $data['branch_id'], true);
        $today = now('Asia/Jakarta');
        $data['date_from'] ??= $today->copy()->startOfMonth()->toDateString();
        $data['date_to'] ??= $today->toDateString();
        $data['tab'] ??= 'detail';
        // Cashiers only ever see their own sales and incentive.
        if ($user->hasRole('kasir_izzi')) $data['cashier_id'] = $user->id;
        return [$data, $branch, $allBranches, $global];
    }

    private function base(array $f, Branch $branch, bool $allBranches): Builder
    {
        return DB::table('izzi_sale_lines as l')->join('izzi_sales as s', 's.id', '=', 'l.sale_id')
            ->when(!$allBranches, fn ($q) => $q->where('s.branch_id', $branch->id))
            ->where('s.created_at', '>=', $f['date_from'].' 00:00:00')
            ->where('s.created_at', '<', Carbon::parse($f['date_to'])->addDay()->toDateString().' 00:00:00')
            ->when(!empty($f['cashier_id']), fn ($q) => $q->where('s.created_by', $f['cashier_id']))
            ->when(!empty($f['menu_id']), fn ($q) => $q->where('l.menu_id', $f['menu_id']))
            ->when(!empty($f['menu_type']), fn ($q) => $q->where('l.menu_type', $f['menu_type']))
            ->when(!empty($f['order_type']), fn ($q) => $q->where('s.order_type', $f['order_type']))
            // Older cash sales have no payment_method; payment_type still identifies them.
            ->when(!empty($f['payment']), fn ($q) => $f['payment'] === 'cash' ? $q->where('s.payment_type', 'cash') : $q->where('s.payment_method', $f['payment']))
            ->when(!empty($f['search']), fn ($q) => $q->where(fn ($w) => $w->where('s.number', 'like', '%'.$f['search'].'%')
                ->orWhere('l.menu_name', 'like', '%'.$f['search'].'%')->orWhere('l.menu_code', 'like', '%'.$f['search'].'%')
                ->orWhere('s.actor_name', 'like', '%'.$f['search'].'%')->orWhere('s.customer_name', 'like', '%'.$f['search'].'%')));
    }

    private function detail(Builder $q): Builder
    {
        return (clone $q)->select('l.id', 's.id as sale_id', 's.branch_id', 's.number', 's.created_at', 's.branch_name', 's.actor_name', 's.created_by', 's.order_type', 's.status',
            's.customer_name', 's.table_number', 's.payment_type', 's.payment_method', 'l.menu_id', 'l.menu_code', 'l.menu_name', 'l.menu_type', 'l.quantity', 'l.cancelled_quantity', 'l.price', 'l.base_price', 'l.incentive_per_unit')
            ->selectRaw(self::NET.' as net_quantity, '.self::NET.' * l.price as revenue, '.self::NET.' * l.incentive_per_unit as incentive')
            ->orderByDesc('s.created_at')->orderByDesc('l.id');
    }

    private function byCashier(Builder $q)
    {
        return (clone $q)->groupBy('s.created_by')->select('s.created_by as id')->selectRaw('MAX(s.actor_name) as name, COUNT(DISTINCT s.id) as transactions,
            SUM('.self::NET.') as net_quantity, SUM(CASE WHEN l.menu_type = \'berat\' THEN '.self::NET.' ELSE 0 END) as heavy_quantity,
            SUM('.self::NET.' * l.incentive_per_unit) as incentive, SUM('.self::NET.' * l.price) as revenue')->orderByDesc('incentive')->orderBy('name')->get();
    }

    private function byMenu(Builder $q)
    {
        return (clone $q)->groupBy('l.menu_id')->select('l.menu_id as id')->selectRaw('MAX(l.menu_name) as name, MAX(l.menu_code) as code, MAX(l.menu_type) as menu_type,
            SUM(l.quantity) as quantity, SUM(l.cancelled_quantity) as cancelled_quantity, SUM('.self::NET.') as net_quantity,
            SUM('.self::NET.' * l.price) as revenue, SUM('.self::NET.' * l.incentive_per_unit) as incentive')->orderByDesc('net_quantity')->orderBy('name')->get();
    }

    private function byDay(Builder $q)
    {
        return (clone $q)->groupByRaw('DATE(s.created_at)')->selectRaw('DATE(s.created_at) as date, COUNT(DISTINCT s.id) as transactions, SUM('.self::NET.') as net_quantity,
            SUM(CASE WHEN l.menu_type = \'berat\' THEN '.self::NET.' ELSE 0 END) as heavy_quantity, SUM('.self::NET.' * l.price) as revenue,
            SUM('.self::NET.' * l.incentive_per_unit) as incentive')->orderByDesc('date')->get();
    }

    private function summary(Builder $q): array
    {
        $row = (clone $q)->selectRaw('COUNT(DISTINCT s.id) as transactions, COALESCE(SUM(l.quantity), 0) as quantity, COALESCE(SUM(l.cancelled_quantity), 0) as cancelled_quantity,
            COALESCE(SUM('.self::NET.'), 0) as net_quantity, COALESCE(SUM(CASE WHEN l.menu_type = \'berat\' THEN '.self::NET.' ELSE 0 END), 0) as heavy_quantity,
            COALESCE(SUM(CASE WHEN l.menu_type <> \'berat\' THEN '.self::NET.' ELSE 0 END), 0) as snack_quantity,
            COALESCE(SUM('.self::NET.' * l.price), 0) as revenue, COALESCE(SUM('.self::NET.' * l.incentive_per_unit), 0) as incentive')->first();
        $channels = (clone $q)->groupBy('s.order_type')->select('s.order_type')->selectRaw('SUM('.self::NET.') as net_quantity, SUM('.self::NET.' * l.price) as revenue')->get();
        $method = "CASE WHEN s.payment_type = 'cash' THEN 'cash' ELSE COALESCE(s.payment_method, 'transfer') END";
        $payments = (clone $q)->groupByRaw($method)->selectRaw($method.' as method, COUNT(DISTINCT s.id) as transactions, SUM('.self::NET.' * l.price) as revenue')->orderBy('method')->get();
        return [...array_map('intval', (array) $row), 'channels' => $channels, 'payments' => $payments];
    }

    public function index(Request $request)
    {
        [$f, $branch, $allBranches, $global] = $this->filters($request);
        $q = $this->base($f, $branch, $allBranches);
        $time = fn ($v) => Carbon::parse($v)->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB';
        $rows = null;
        if ($f['tab'] === 'detail') {
            $rows = ListPage::paginate($this->detail($q), $request);
            $rows->through(fn ($r) => [...(array) $r, 'time' => $time($r->created_at)]);
        }
        $scope = fn ($query) => $query->when(!$allBranches, fn ($w) => $w->where('branch_id', $branch->id));
        return Inertia::render('Izzi/MenuSalesReport', [
            'branch' => $branch->only(['id', 'name', 'is_active']),
            'branches' => $global ? Branch::where('entity', 'izzi')->orderBy('name')->get(['id', 'name', 'is_active']) : [],
            'allBranches' => $allBranches,
            'filters' => [...$f, 'branch_id' => $allBranches ? 'all' : $branch->id, 'per_page' => $request->input('per_page', '20')],
            'summary' => $this->summary($q),
            'rows' => $rows,
            'cashierRows' => $f['tab'] === 'cashier' ? $this->byCashier($q) : [],
            'menuRows' => $f['tab'] === 'menu' ? $this->byMenu($q) : [],
            'dailyRows' => $f['tab'] === 'daily' ? $this->byDay($q) : [],
            'channels' => app(Pricing::class)->channels(false)->pluck('name', 'code'),
            'menuTypes' => Pricing::MENU_TYPES,
            'paymentLabels' => app(Pricing::class)->methodLabels(),
            'cashiers' => $request->user()->hasRole('kasir_izzi') ? [] : $scope(DB::table('izzi_sales'))->select('created_by as id', DB::raw('MAX(actor_name) as name'))->groupBy('created_by')->orderBy('name')->get(),
            'menus' => DB::table('izzi_menus')->orderBy('name')->get(['id', 'name', 'code', 'menu_type']),
            'isCashier' => $request->user()->hasRole('kasir_izzi'),
        ]);
    }

    public function export(Request $request)
    {
        $request->validate(['format' => 'nullable|in:xlsx,csv']);
        [$f, $branch, $allBranches] = $this->filters($request);
        $q = $this->base($f, $branch, $allBranches);
        $pricing = app(Pricing::class); $channels = $pricing->channels(false)->pluck('name', 'code'); $labels = $pricing->methodLabels();
        $detail = $this->detail($q)->get();
        $branchName = $allBranches ? 'Semua cabang' : $branch->name;
        $stamp = now('Asia/Jakarta')->format('Ymd_His');
        if ($request->input('format', 'xlsx') === 'csv') {
            return response()->streamDownload(function () use ($detail, $channels, $pricing, $labels) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Waktu (WIB)', 'No Struk', 'Cabang', 'Kasir', 'Jenis Pesanan', 'Pembayaran', 'Kode Menu', 'Menu', 'Jenis Menu', 'Qty', 'Batal', 'Qty Bersih', 'Harga', 'Omzet', 'Insentif/Porsi', 'Total Insentif'], escape: '');
                foreach ($detail as $r) fputcsv($out, [Carbon::parse($r->created_at)->timezone('Asia/Jakarta')->format('Y-m-d H:i:s'), $r->number, $r->branch_name, $r->actor_name,
                    $channels[$r->order_type] ?? $r->order_type, $pricing->labelFor($r->payment_method, $r->payment_type, $labels), $r->menu_code, $r->menu_name, Pricing::MENU_TYPES[$r->menu_type] ?? $r->menu_type,
                    $r->quantity, $r->cancelled_quantity, $r->net_quantity, $r->price, $r->revenue, $r->incentive_per_unit, $r->incentive], escape: '');
                fclose($out);
            }, 'Laporan_Menu_Insentif_Izzi_'.$stamp.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        return Excel::download(new MenuSalesReportExport($detail, $this->byCashier($q), $this->byMenu($q), $this->byDay($q), $this->summary($q), $channels,
            $branchName, $f['date_from'], $f['date_to'], now(), $labels), 'Laporan_Menu_Insentif_Izzi_'.$stamp.'.xlsx');
    }
}
