<?php

namespace App\Http\Controllers\Izzi;

use App\Http\Controllers\Controller;
use App\Models\{Branch, CashierShift, User};
use App\Services\Izzi\{Access, Inventory, Pricing, ProductCatalogue, Quantity, Sales, ShiftReports};
use App\Services\StockOpname;
use App\Support\ListPage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};
use Inertia\Inertia;

class OperationsController extends Controller
{
    public function __construct(private Access $access, private Sales $salesService, private Inventory $inventory) {}

    private function context(Request $request): array
    {
        $request->validate(['branch_id' => 'nullable|integer|min:1']);
        $branch = $this->access->branch($request->user(), $request->filled('branch_id') ? (int) $request->branch_id : null, $request->isMethod('get'));
        $global = $request->user()->hasRole('owner') || $request->user()->hasRole('super_admin');
        return ['branch' => $branch->only(['id','name','is_active']), 'branches' => $global ? Branch::where('entity', 'izzi')->orderBy('name')->get(['id', 'name', 'is_active']) : [],
            'canManage' => !$request->user()->hasRole('owner') && $request->user()->hasAnyRole(['admin_izzi','super_admin'])];
    }

    private function time($value): string { return Carbon::parse($value)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB'; }

    public function dashboard(Request $request)
    {
        if (!Branch::where('entity', 'izzi')->exists()) {
            if (!$request->user()->hasRole('owner')) $this->access->manage($request->user());
            return Inertia::render('Izzi/Dashboard', ['branch' => null, 'branches' => [], 'canManage' => !$request->user()->hasRole('owner'), 'stats' => [], 'recent' => []]);
        }
        $context = $this->context($request); $id = $context['branch']['id'];
        $sales = DB::table('izzi_sales')->where('branch_id', $id)->where('created_at', '>=', now('Asia/Jakarta')->startOfDay());
        $cancelled = DB::table('izzi_cancellations as c')->join('izzi_sales as s', 's.id', '=', 'c.sale_id')->where('s.branch_id', $id);
        return Inertia::render('Izzi/Dashboard', $context + ['stats' => ['revenue_today' => (clone $sales)->sum('net_total'), 'sales_today' => (clone $sales)->count(),
            'cancelled_total' => $cancelled->sum('c.refund_amount'), 'active_menus' => DB::table('izzi_menus')->where('is_active', true)->count()],
            'recent' => DB::table('izzi_sales')->where('branch_id', $id)->orderByDesc('id')->limit(5)->get()->map(fn ($s) => [...(array) $s, 'time' => $this->time($s->created_at)])]);
    }

    private function stocks(int $branchId, ?string $search = null, bool $allProducts = false)
    {
        return app(ProductCatalogue::class)->query($search)
            ->leftJoin('izzi_stock as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->where('s.branch_id', $branchId))
            ->when(!$allProducts, fn ($q) => $q->where(fn ($w) => $w->whereNotNull('i.product_id')->orWhereNotNull('s.id')))
            ->addSelect(DB::raw('COALESCE(s.quantity, 0) as quantity'));
    }

    public function stock(Request $request)
    {
        $context = $this->context($request); $request->validate(['search' => 'nullable|string|max:100']);
        $rows = ListPage::paginate($this->stocks($context['branch']['id'], $request->search), $request);
        $rows->through(fn ($s) => [...(array) $s, 'quantity' => Quantity::display($s->quantity), 'purchase_factor' => Quantity::display($s->purchase_factor)]);
        return Inertia::render('Izzi/Stock', $context + ['stocks' => $rows, 'filters' => $request->only('search', 'per_page'),
            'opnameAccess' => app(StockOpname::class)->accessForStock($request->user(), 'branch-'.$context['branch']['id'])]);
    }

    public function movements(Request $request)
    {
        $context = $this->context($request);
        $request->validate(['search' => 'nullable|string|max:100']);
        $rows = ListPage::paginate(DB::table('izzi_stock_movements as m')->join('master_products as p', 'p.id', '=', 'm.product_id')->join('master_units as u', 'u.id', '=', 'm.unit_id')
            ->where('m.branch_id', $context['branch']['id'])->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', '%'.$request->search.'%')->orWhere('m.notes', 'like', '%'.$request->search.'%')->orWhere('m.actor_name', 'like', '%'.$request->search.'%')))
            ->select('m.*', 'p.name', 'p.code', 'u.abbreviation as unit')->orderByDesc('m.id'), $request);
        $rows->through(fn ($m) => [...(array) $m, 'quantity' => Quantity::display($m->quantity), 'before' => Quantity::display($m->quantity_before), 'after' => Quantity::display($m->quantity_after), 'time' => $this->time($m->created_at)]);
        return Inertia::render('Izzi/Movements', $context + ['movements' => $rows, 'filters' => $request->only('search', 'per_page')]);
    }

    public function receiveForm(Request $request)
    {
        $this->access->manage($request->user()); $context = $this->context($request);
        $page = $this->stocks($context['branch']['id'], null, true)->where('p.status', 'active')->simplePaginate(20);
        return Inertia::render('Izzi/Receive', $context + ['catalogue' => ['page' => 1, 'has_more' => $page->hasMorePages()], 'ingredients' => $page->getCollection()->map(fn ($s) => [...(array) $s, 'purchase_factor' => Quantity::display($s->purchase_factor)]),
            'today' => now('Asia/Jakarta')->toDateString(), 'currentTime' => now('Asia/Jakarta')->format('H:i')]);
    }

    public function receive(Request $request)
    {
        $this->access->manage($request->user());
        $data = $request->validate(['branch_id' => 'required|integer|min:1', 'request_key' => 'required|uuid', 'date' => 'required|date_format:Y-m-d|before_or_equal:'.now('Asia/Jakarta')->toDateString(),
            'time' => 'required|date_format:H:i', 'origin' => 'required|string|min:2|max:255', 'notes' => 'required|string|min:5|max:1000', 'evidence_reference' => 'nullable|string|max:255',
            'items' => 'required|array|min:1|max:100', 'items.*.product_id' => 'required|integer|distinct|exists:master_products,id', 'items.*.quantity' => 'required', 'items.*.mode' => 'required|in:base,purchase']);
        if (Carbon::parse($data['date'].' '.$data['time'], 'Asia/Jakarta')->gt(now())) throw ValidationException::withMessages(['time' => 'Waktu penerimaan tidak boleh di masa depan.']);
        $this->inventory->receipt($data, $request->user());
        return redirect()->route('izzi.receipts', ['branch_id' => $data['branch_id']])->with('success', 'Penerimaan tersimpan dan stok bahan bertambah.');
    }

    public function receipts(Request $request)
    {
        $context = $this->context($request); $request->validate(['search' => 'nullable|string|max:100']);
        $rows = ListPage::paginate(DB::table('izzi_receipts')->where('branch_id', $context['branch']['id'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$request->search.'%')->orWhere('origin', 'like', '%'.$request->search.'%')->orWhere('notes', 'like', '%'.$request->search.'%')->orWhere('actor_name', 'like', '%'.$request->search.'%')))->orderByDesc('id'), $request);
        $rows->through(fn ($r) => [...(array) $r, 'items' => json_decode($r->items, true), 'time' => $this->time($r->occurred_at), 'recorded' => $this->time($r->created_at)]);
        return Inertia::render('Izzi/Receipts', $context + ['receipts' => $rows, 'filters' => $request->only('search', 'per_page')]);
    }

    public function pos(Request $request)
    {
        $this->access->cashier($request->user()); $context = $this->context($request);
        $shift = CashierShift::where('user_id', $request->user()->id)->where('branch_id', $context['branch']['id'])->where('entity', 'izzi')->where('status', 'open')->first();
        if (!$shift) return redirect()->route('izzi.shifts')->with('error', 'Buka laci kasir cabang aktif terlebih dahulu.');
        $request->validate(['q' => 'nullable|string|max:100', 'catalog_page' => 'nullable|integer|min:1']);
        $page = DB::table('izzi_menus')->where('is_active', true)->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$request->q.'%')->orWhere('code', 'like', '%'.$request->q.'%')))->orderBy('name')->simplePaginate(20, ['*'], 'catalog_page');
        $ids = $page->getCollection()->flatMap(fn ($m) => array_column(json_decode($m->recipe, true), 'product_id'))->unique();
        $stocks = $this->stocks($context['branch']['id'])->whereIn('p.id', $ids)->get()->keyBy('id');
        $pricing = app(Pricing::class); $overrides = $pricing->overrides($page->getCollection()->pluck('id'));
        $normal = $pricing->channel(Pricing::NORMAL_CHANNEL); $platforms = $pricing->channels()->where('is_platform', true)->values();
        $products = $page->getCollection()->map(function ($menu) use ($stocks, $pricing, $normal, $platforms, $overrides) {
            $available = 1000000;
            foreach (json_decode($menu->recipe, true) as $ingredient) {
                $stock = $stocks->get($ingredient['product_id']);
                $available = min($available, $stock && $stock->status === 'active' ? intdiv((int) $stock->quantity, $ingredient['quantity']) : 0);
            }
            return ['id' => $menu->id, 'name' => $menu->name, 'code' => $menu->code, 'category' => $menu->category, 'menu_type' => $menu->menu_type,
                // `price` is the normal price (cash/transfer/QRIS); `prices` holds each platform's price keyed by its payment code.
                'price' => $normal ? $pricing->price($menu, $normal, $overrides) : (int) $menu->price, 'base_price' => (int) $menu->price,
                'prices' => $pricing->prices($menu, $platforms, $overrides), 'available' => $available];
        });
        $catalogue = ['page' => $page->currentPage(), 'has_more' => $page->hasMorePages()];
        if ($request->query('lookup') === 'products') return response()->json(['products' => $products, 'catalogue' => $catalogue, 'branch_id' => $context['branch']['id']]);
        return Inertia::render('Izzi/Pos', $context + ['products' => $products, 'catalogue' => $catalogue,
            'paymentMethods' => collect($pricing->paymentMethods())->map(fn ($name, $code) => ['code' => $code, 'name' => $name, 'is_platform' => !array_key_exists($code, Pricing::BASE_PAYMENTS)])->values()]);
    }

    public function checkout(Request $request)
    {
        $this->access->cashier($request->user());
        $data = $request->validate(['checkout_key' => 'required|uuid', 'branch_id' => 'required|integer|min:1', 'customer_name' => 'nullable|string|max:150',
            'payment_method' => ['required_without:payment_type', 'nullable', 'string', Rule::in(array_keys(app(Pricing::class)->paymentMethods()))],
            'payment_type' => 'nullable|in:cash,transfer', 'amount_paid' => 'required|integer|min:0|max:1000000000000', 'payment_reference' => 'nullable|string|max:255',
            'table_number' => 'nullable|string|max:20', 'discount' => 'nullable|integer|min:0|max:1000000000',
            'items' => 'required|array|min:1|max:100', 'items.*.menu_id' => 'required|integer|distinct|exists:izzi_menus,id', 'items.*.quantity' => 'required|integer|min:1|max:1000', 'items.*.price' => 'required|integer|min:0|max:1000000000']);
        // Older clients only send cash/transfer; the payment method decides everything else.
        $data['payment_method'] ??= $data['payment_type'];
        $data['payment_type'] = $data['payment_method'] === 'cash' ? 'cash' : 'transfer';
        $sale = $this->salesService->record($data, $request->user());
        return redirect()->route('izzi.sales.show', ['sale' => $sale->id, 'branch_id' => $sale->branch_id])->with('success', 'Penjualan tersimpan; seluruh bahan sudah dikurangi sesuai resep.');
    }

    public function sales(Request $request)
    {
        $context = $this->context($request); $request->validate(['search' => 'nullable|string|max:100', 'date_from' => 'nullable|date_format:Y-m-d', 'date_to' => 'nullable|date_format:Y-m-d',
            'order_type' => 'nullable|string|max:30', 'payment' => 'nullable|string|max:30', 'cashier_id' => 'nullable|integer']);
        $query = DB::table('izzi_sales')->where('branch_id', $context['branch']['id'])
            ->when($request->filled('order_type'), fn ($q) => $q->where('order_type', $request->order_type))
            // Older cash sales have no payment_method; payment_type still identifies them.
            ->when($request->filled('payment'), fn ($q) => $request->payment === 'cash' ? $q->where('payment_type', 'cash') : $q->where('payment_method', $request->payment))
            ->when($request->filled('cashier_id'), fn ($q) => $q->where('created_by', $request->cashier_id))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('number', 'like', '%'.$request->search.'%')->orWhere('customer_name', 'like', '%'.$request->search.'%')->orWhere('actor_name', 'like', '%'.$request->search.'%')))
            ->when($request->filled('date_from'), fn ($q) => $q->where('created_at', '>=', $request->date_from.' 00:00:00'))
            ->when($request->filled('date_to'), fn ($q) => $q->where('created_at', '<', Carbon::parse($request->date_to)->addDay()->startOfDay()));
        $summary = (clone $query)->selectRaw('COUNT(*) as transactions, SUM(total) as original_total, SUM(net_total) as net_total')->first();
        $rows = ListPage::paginate($query->orderByDesc('id'), $request); $rows->through(fn ($s) => [...(array) $s, 'time' => $this->time($s->created_at)]);
        $channels = app(Pricing::class)->channels(false)->pluck('name', 'code');
        $pricing = app(Pricing::class); $labels = $pricing->methodLabels();
        $rows->through(fn ($s) => [...$s, 'order_label' => $channels[$s['order_type']] ?? $s['order_type'], 'payment_label' => $pricing->labelFor($s['payment_method'], $s['payment_type'], $labels)]);
        // Offer the current methods plus any retired method that still has sales in this branch.
        $used = DB::table('izzi_sales')->where('branch_id', $context['branch']['id'])->whereIn('payment_method', array_keys(Pricing::LEGACY_METHODS))->distinct()->pluck('payment_method')->all();
        return Inertia::render('Izzi/Sales', $context + ['sales' => $rows, 'summary' => $summary, 'filters' => $request->only('search','date_from','date_to','per_page','order_type','payment','cashier_id'),
            'channels' => $channels, 'paymentMethods' => $pricing->paymentMethods() + array_intersect_key($labels, array_flip($used)),
            'cashiers' => DB::table('izzi_sales')->where('branch_id', $context['branch']['id'])->select('created_by as id', DB::raw('MAX(actor_name) as name'))->groupBy('created_by')->orderBy('name')->get()]);
    }

    public function show(Request $request, int $sale)
    {
        $context = $this->context($request); $row = DB::table('izzi_sales')->where('id', $sale)->first(); abort_unless($row, 404); abort_unless((int) $row->branch_id === (int) $context['branch']['id'], 403);
        $lines = DB::table('izzi_sale_lines')->where('sale_id', $sale)->get();
        $ingredients = DB::table('izzi_sale_ingredients')->whereIn('line_id', $lines->pluck('id'))->get()->groupBy('line_id');
        $lines = $lines->map(fn ($l) => [...(array) $l, 'ingredients' => $ingredients->get($l->id, collect())->map(fn ($i) => [...(array) $i, 'per_menu' => Quantity::display($i->per_menu), 'quantity' => Quantity::display($i->quantity), 'restored_quantity' => Quantity::display($i->restored_quantity), 'wasted_quantity' => Quantity::display($i->wasted_quantity)])]);
        $events = DB::table('izzi_cancellations')->where('sale_id', $sale)->orderBy('id')->get()->map(fn ($c) => [...(array) $c, 'items' => json_decode($c->items, true), 'time' => $this->time($c->created_at)]);
        $channel = DB::table('izzi_price_channels')->where('code', $row->order_type)->value('name') ?? $row->order_type;
        $paymentLabel = app(Pricing::class)->labelFor($row->payment_method, $row->payment_type);
        if ($request->routeIs('izzi.sales.receipt')) return view('izzi.receipt', ['sale' => $row, 'lines' => $lines, 'channel' => $channel, 'paymentLabel' => $paymentLabel,
            'title' => app(Pricing::class)->setting('receipt_title', 'IZZI KEBAB CAFE'), 'footer' => app(Pricing::class)->setting('receipt_footer', 'TERIMA KASIH'),
            'branch' => Branch::find($row->branch_id), 'printedAt' => Carbon::parse($row->created_at)->timezone('Asia/Jakarta')->format('d-m-Y  H:i')]);
        return Inertia::render('Izzi/Sale', $context + ['sale' => [...(array) $row, 'time' => $this->time($row->created_at), 'order_label' => $channel, 'payment_label' => $paymentLabel], 'lines' => $lines, 'cancellations' => $events,
            'canCancel' => $context['canManage'] && CashierShift::whereKey($row->shift_id)->where('status','open')->exists()]);
    }

    public function cancel(Request $request, int $sale)
    {
        $this->access->manage($request->user());
        $data = $request->validate(['request_key' => 'required|uuid', 'branch_id' => 'required|integer|min:1', 'reason' => 'required|string|min:5|max:1000', 'confirmed' => 'accepted',
            'items' => 'required|array|min:1|max:100', 'items.*.line_id' => 'required|integer|distinct', 'items.*.unused' => 'required|integer|min:0|max:1000', 'items.*.wasted' => 'required|integer|min:0|max:1000']);
        $this->salesService->cancel($sale, $data, $request->user());
        return back()->with('success', 'Pembatalan dicatat. Bahan yang belum dipakai dikembalikan; bahan makanan terbuang tidak dipotong lagi.');
    }

    private function shiftFilters(Request $request): array
    {
        return $request->validate(['search' => 'nullable|string|max:100', 'date_from' => 'nullable|date_format:Y-m-d',
            'date_to' => 'nullable|date_format:Y-m-d|after_or_equal:date_from', 'cashier_id' => 'nullable|integer']);
    }

    public function shifts(Request $request)
    {
        $context = $this->context($request); $user = $request->user(); $f = $this->shiftFilters($request);
        $reports = app(ShiftReports::class); $isCashier = $user->hasRole('kasir_izzi');
        $query = $reports->query($context['branch']['id'], $f, $isCashier ? $user->id : null);
        $rows = ListPage::paginate((clone $query)->with('user:id,name')->orderByDesc('id'), $request);
        $totals = $reports->totals($rows->getCollection()->pluck('id'));
        $rows->through(fn ($shift) => $reports->row($shift, $totals->get($shift->id, [])));
        // Period summary over every shift matching the filters, not only this page.
        $sum = $reports->summary($query);
        $active = $isCashier ? CashierShift::with('branch:id,name')->where('user_id', $user->id)->where('entity','izzi')->where('status','open')->first() : null;
        return Inertia::render('Izzi/Shifts', $context + ['shifts' => $rows, 'active' => $active, 'filters' => $request->only('search','per_page','date_from','date_to','cashier_id'),
            'summary' => $sum,
            'cashiers' => $isCashier ? [] : DB::table('master_cashier_shifts as s')->join('master_users as u', 'u.id', '=', 's.user_id')
                ->where('s.entity', 'izzi')->where('s.branch_id', $context['branch']['id'])->select('u.id', 'u.name')->distinct()->orderBy('u.name')->get(),
            'cash_sales' => $active ? $this->salesService->shiftSummary($active)['tunai'] : 0,
            'payment_breakdown' => $active ? $this->salesService->methodSummary($active) : []]);
    }

    /** A shift of the active branch; cashiers may only open their own. */
    private function visibleShift(Request $request, int $id, array $context): CashierShift
    {
        $shift = CashierShift::where('entity', 'izzi')->whereKey($id)->first(); abort_unless($shift, 404);
        abort_unless((int) $shift->branch_id === (int) $context['branch']['id'], 403);
        if ($request->user()->hasRole('kasir_izzi')) abort_unless((int) $shift->user_id === (int) $request->user()->id, 403);
        return $shift;
    }

    public function shiftShow(Request $request, int $shift)
    {
        $context = $this->context($request); $row = $this->visibleShift($request, $shift, $context);
        return Inertia::render('Izzi/ShiftDetail', $context + ['report' => app(ShiftReports::class)->report($row)]);
    }

    public function shiftPrint(Request $request, int $shift)
    {
        $context = $this->context($request); $row = $this->visibleShift($request, $shift, $context); $pricing = app(Pricing::class);
        return view('izzi.shift_report', ['report' => app(ShiftReports::class)->report($row), 'branch' => Branch::find($row->branch_id),
            'title' => $pricing->setting('receipt_title', 'IZZI KEBAB CAFE'), 'printedAt' => now('Asia/Jakarta')->format('d-m-Y  H:i')]);
    }

    public function shiftsExport(Request $request)
    {
        $context = $this->context($request); $user = $request->user(); $f = $this->shiftFilters($request);
        $request->validate(['format' => 'nullable|in:xlsx,csv']);
        $reports = app(ShiftReports::class); $pricing = app(Pricing::class);
        $shifts = $reports->query($context['branch']['id'], $f, $user->hasRole('kasir_izzi') ? $user->id : null)->with('user:id,name')->orderBy('opened_at')->get();
        $totals = $reports->totals($shifts->pluck('id')); $methods = $reports->methods($shifts->pluck('id'));
        $rows = $shifts->map(fn ($s) => $reports->row($s, $totals->get($s->id, [])) + ['methods' => $methods->get($s->id, [])]);
        // Columns: the current methods, plus any retired method that appears in these shifts.
        $labels = $pricing->methodLabels(); $used = $rows->flatMap(fn ($r) => array_keys($r['methods']))->unique()->all();
        $columns = array_intersect_key($labels, array_flip(array_unique([...array_keys($pricing->paymentMethods()), ...$used])));
        $stamp = now('Asia/Jakarta')->format('Ymd_His'); $name = 'Laporan_Laci_Izzi_'.$stamp;
        if ($request->input('format', 'xlsx') === 'csv') {
            return response()->streamDownload(function () use ($rows, $columns) {
                $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['Shift', 'Kasir', 'Buka (WIB)', 'Tutup (WIB)', 'Status', 'Transaksi', 'Modal Awal', ...array_values($columns), 'Omset Bersih', 'Diskon', 'Pembatalan',
                    'Pengeluaran', 'Perkiraan Uang Laci', 'Uang Fisik', 'Selisih', 'Catatan'], escape: '');
                foreach ($rows as $r) fputcsv($out, ['#'.$r['id'], $r['cashier'], self::wib($r['opened_at']), self::wib($r['closed_at']), $r['status'] === 'open' ? 'Aktif' : 'Ditutup',
                    $r['transactions'], $r['starting_cash'], ...array_map(fn ($m) => $r['methods'][$m] ?? 0, array_keys($columns)), $r['net_total'], $r['discount'], $r['cancelled'],
                    $r['expenses'], $r['expected_cash'], $r['actual_cash'], $r['discrepancy'], $r['note']], escape: '');
                fclose($out);
            }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\Izzi\ShiftReportExport($rows, $columns, $context['branch']['name'], $f['date_from'] ?? null, $f['date_to'] ?? null, now()), $name.'.xlsx');
    }

    private static function wib(?string $value): string
    {
        return $value ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('Y-m-d H:i') : '';
    }

    public function openShift(Request $request)
    {
        $this->access->cashier($request->user()); $branch = $this->access->branch($request->user()); $data = $request->validate(['starting_cash' => 'required|integer|min:0|max:1000000000']);
        DB::transaction(function () use ($request, $branch, $data) {
            User::whereKey($request->user()->id)->lockForUpdate()->first();
            if (CashierShift::where('user_id', $request->user()->id)->where('status','open')->exists()) throw ValidationException::withMessages(['starting_cash' => 'Masih ada laci aktif. Tutup terlebih dahulu sebelum pindah cabang atau membuka laci baru.']);
            $shift = CashierShift::create(['user_id' => $request->user()->id, 'branch_id' => $branch->id, 'entity' => 'izzi', 'status' => 'open', 'opened_at' => now(), 'starting_cash' => $data['starting_cash']]);
            app(\App\Services\ActivityLogService::class)->log('create', 'izzi_shift', 'Buka laci #'.$shift->id.' · '.$branch->name, $shift);
        });
        return back()->with('success', 'Laci Izzi Kebab dibuka.');
    }

    public function closeShift(Request $request)
    {
        $this->access->cashier($request->user());
        $data = $request->validate(['actual_cash' => 'required|integer|min:0|max:1000000000000', 'note' => 'nullable|string|max:1000',
            'expenses' => 'nullable|array|max:20', 'expenses.*.amount' => 'required|integer|min:1|max:1000000000', 'expenses.*.description' => 'required|string|min:2|max:200']);
        $expenses = collect($data['expenses'] ?? [])->map(fn ($e) => ['description' => trim($e['description']), 'amount' => (int) $e['amount']])->values()->all();
        $totalExpenses = array_sum(array_column($expenses, 'amount'));
        DB::transaction(function () use ($request, $data, $expenses, $totalExpenses) {
            User::whereKey($request->user()->id)->lockForUpdate()->first();
            $shift = CashierShift::where('user_id', $request->user()->id)->where('entity','izzi')->where('status','open')->lockForUpdate()->first();
            if (!$shift) throw ValidationException::withMessages(['actual_cash' => 'Laci aktif tidak ditemukan.']);
            // Cash paid out of the drawer during the shift (es batu, parkir, ...) is no longer in it.
            $expected = $shift->starting_cash + $this->salesService->shiftSummary($shift)['tunai'] - $totalExpenses;
            $shift->update(['status' => 'closed', 'closed_at' => now(), 'expected_cash' => $expected, 'actual_cash' => $data['actual_cash'], 'discrepancy' => $data['actual_cash'] - $expected,
                'total_expenses' => $totalExpenses, 'expenses_detail' => $expenses, 'note' => $data['note'] ?? null]);
            app(\App\Services\ActivityLogService::class)->log('update', 'izzi_shift', 'Tutup laci #'.$shift->id, $shift, null, ['expected_cash' => $expected, 'actual_cash' => $data['actual_cash'], 'expenses' => $totalExpenses]);
        });
        return back()->with('success', 'Laci ditutup dan rekap uang tersimpan.');
    }
}
