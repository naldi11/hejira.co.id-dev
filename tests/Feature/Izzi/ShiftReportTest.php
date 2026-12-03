<?php
namespace Tests\Feature\Izzi;

use App\Models\{Branch, CashierShift, Product, ProductCategory, Unit, User};
use App\Services\Izzi\Pricing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Izzi cash drawer report: list, detail, print, export and drawer expenses. */
class ShiftReportTest extends TestCase
{
    use RefreshDatabase;
    private Branch $branch;
    private User $admin;
    private User $cashier;
    private User $owner;
    private int $ingredient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-03 10:00', 'Asia/Jakarta'));
        $this->branch = Branch::create(['code' => Str::random(6), 'name' => 'Izzi Letda', 'type' => 'cabang', 'entity' => 'izzi', 'is_active' => true,
            'address' => 'Jl. Letda Sujono No.89 Medan', 'phone' => '08116301683']);
        $this->admin = $this->user('admin_izzi', 'izzi', $this->branch);
        $this->cashier = $this->user('kasir_izzi', 'izzi', $this->branch, 'inka');
        $this->owner = $this->user('owner', 'all');
        $unit = Unit::firstOrCreate(['name' => 'Master gram'], ['abbreviation' => 'gram', 'entity_scope' => 'all']);
        $category = ProductCategory::firstOrCreate(['name' => 'Bahan bersama'], ['entity_scope' => 'all']);
        $this->ingredient = Product::create(['code' => Str::random(8), 'name' => 'Tepung', 'unit_id' => $unit->id, 'category_id' => $category->id,
            'entity_scope' => 'all', 'status' => 'active', 'source_type' => 'purchased', 'product_type' => 'INV'])->id;
        $this->as($this->admin)->post(route('izzi.ingredients.store'), ['product_id' => $this->ingredient, 'purchase_unit' => 'Sak', 'purchase_factor' => '100000'])->assertSessionHasNoErrors();
        $this->as($this->admin)->post(route('izzi.receipts.store'), ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'date' => '2026-12-03', 'time' => '08:00',
            'origin' => 'Pemasok', 'notes' => 'Penerimaan awal bahan', 'items' => [['product_id' => $this->ingredient, 'quantity' => '1', 'mode' => 'purchase']]])->assertSessionHasNoErrors();
    }

    private function user(string $role, string $entity, ?Branch $b = null, ?string $name = null): User
    {
        Role::findOrCreate($role, 'web');
        $u = User::factory()->create(['entity' => $entity, 'branch_id' => $b?->id, ...($name ? ['name' => $name] : [])]);
        $u->assignRole($role);
        return $u;
    }

    private function as(User $user) { return $this->actingAs($user)->withSession(['active_branch_id' => $user->branch_id]); }

    private function menu(string $name, int $price, string $type = 'snack'): int
    {
        $code = Str::upper(Str::random(6));
        $this->as($this->admin)->post(route('izzi.menus.store'), ['code' => $code, 'name' => $name, 'category' => 'Menu', 'price' => $price, 'is_active' => true,
            'menu_type' => $type, 'recipe' => [['product_id' => $this->ingredient, 'quantity' => '10']]])->assertSessionHasNoErrors();
        return (int) DB::table('izzi_menus')->where('code', $code)->value('id');
    }

    private function sell(User $cashier, int $menu, int $qty, string $method, int $discount = 0): object
    {
        $pricing = app(Pricing::class);
        $price = $pricing->price(DB::table('izzi_menus')->find($menu), $pricing->channelForPayment($method));
        $total = $price * $qty - $discount;
        $this->as($cashier)->post(route('izzi.checkout'), ['checkout_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => $method,
            'amount_paid' => $method === 'cash' ? $total + 5000 : $total, 'discount' => $discount,
            'items' => [['menu_id' => $menu, 'quantity' => $qty, 'price' => $price]]])->assertSessionHasNoErrors();
        return DB::table('izzi_sales')->orderByDesc('id')->first();
    }

    private function open(User $cashier, int $cash = 100000): CashierShift
    {
        $this->as($cashier)->post(route('izzi.shifts.open'), ['starting_cash' => $cash])->assertSessionHasNoErrors();
        return CashierShift::where('user_id', $cashier->id)->where('status', 'open')->firstOrFail();
    }

    /** Shift with: cash 2×18.000 nasi (berat), QRIS kebab 20.000 − 2.000 diskon, GoFood nasi 22.600, then 1 nasi cancelled. */
    private function busyShift(): CashierShift
    {
        $nasi = $this->menu('Nasi Goreng', 18000, 'berat'); $kebab = $this->menu('Jumbo Kebab', 20000);
        $shift = $this->open($this->cashier);
        $cashSale = $this->sell($this->cashier, $nasi, 2, 'cash');
        $this->sell($this->cashier, $kebab, 1, 'qris', 2000);
        $this->sell($this->cashier, $nasi, 1, 'gofood');
        $line = DB::table('izzi_sale_lines')->where('sale_id', $cashSale->id)->value('id');
        $this->as($this->admin)->post(route('izzi.sales.cancel', $cashSale->id), ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'reason' => 'Pelanggan batal satu porsi', 'confirmed' => true, 'items' => [['line_id' => $line, 'unused' => 1, 'wasted' => 0]]])->assertSessionHasNoErrors();
        return $shift;
    }

    public function test_closing_with_expenses_reduces_expected_cash(): void
    {
        $shift = $this->busyShift();
        $this->as($this->cashier)->post(route('izzi.shifts.close'), ['actual_cash' => 112000, 'note' => 'Setor sore',
            'expenses' => [['description' => '', 'amount' => 5000]]])->assertSessionHasErrors('expenses.0.description');
        $this->as($this->cashier)->post(route('izzi.shifts.close'), ['actual_cash' => 112000, 'note' => 'Setor sore',
            'expenses' => [['description' => 'Es batu', 'amount' => 5000], ['description' => 'Parkir', 'amount' => 2000]]])->assertSessionHasNoErrors();
        $shift->refresh();
        // modal 100.000 + tunai bersih 18.000 (36.000 − 1 porsi batal) − pengeluaran 7.000 = 111.000
        $this->assertSame([111000, 112000, 1000, 7000], [$shift->expected_cash, $shift->actual_cash, $shift->discrepancy, $shift->total_expenses]);
        $this->assertSame([['description' => 'Es batu', 'amount' => 5000], ['description' => 'Parkir', 'amount' => 2000]], $shift->expenses_detail);
    }

    public function test_shift_detail_matches_sales_and_access_is_limited(): void
    {
        $shift = $this->busyShift();
        $this->as($this->cashier)->post(route('izzi.shifts.close'), ['actual_cash' => 118000, 'expenses' => []])->assertSessionHasNoErrors();
        $this->as($this->cashier)->get(route('izzi.shifts.show', $shift->id))->assertInertia(fn (Assert $p) => $p->component('Izzi/ShiftDetail')
            ->where('report.shift.transactions', 3)->where('report.shift.net_total', 18000 + 18000 + 22600)->where('report.shift.cash', 18000)
            ->where('report.shift.non_cash', 40600)->where('report.shift.discount', 2000)->where('report.shift.cancelled', 18000)
            ->where('report.shift.expected_cash', 118000)->where('report.shift.discrepancy', 0)
            ->where('report.methods', fn ($m) => collect($m)->pluck('total', 'label')->all() === ['Tunai' => 18000, 'Transfer' => 0, 'QRIS' => 18000, 'GoFood' => 22600])
            ->where('report.heavy_quantity', 2)->where('report.incentive', 1000)
            ->where('report.menus.0.name', 'Nasi Goreng')->where('report.menus.0.net_quantity', 2)->where('report.menus.0.cancelled', 1)
            ->has('report.cancellations', 1)->where('report.cancellations.0.items', 'Nasi Goreng ×1'));

        $other = $this->user('kasir_izzi', 'izzi', $this->branch);
        $this->as($other)->get(route('izzi.shifts.show', $shift->id))->assertForbidden();
        $this->as($other)->get(route('izzi.shifts.print', $shift->id))->assertForbidden();
        $elsewhere = Branch::create(['code' => Str::random(6), 'name' => 'Izzi Lain', 'type' => 'cabang', 'entity' => 'izzi', 'is_active' => true]);
        $this->as($this->user('admin_izzi', 'izzi', $elsewhere))->get(route('izzi.shifts.show', $shift->id))->assertForbidden();
        $this->as($this->admin)->get(route('izzi.shifts.show', $shift->id))->assertOk();
        $this->as($this->owner)->get(route('owner.dashboard.shift', $shift->id))->assertRedirect(route('izzi.shifts.show', ['shift' => $shift->id, 'branch_id' => $this->branch->id]));
        $this->as($this->owner)->get(route('izzi.shifts.show', ['shift' => $shift->id, 'branch_id' => $this->branch->id]))->assertOk();
    }

    public function test_printed_drawer_report(): void
    {
        $shift = $this->busyShift();
        $this->as($this->cashier)->post(route('izzi.shifts.close'), ['actual_cash' => 110000, 'note' => 'Kurang 1000',
            'expenses' => [['description' => 'Es batu', 'amount' => 7000]]])->assertSessionHasNoErrors();
        $this->as($this->cashier)->get(route('izzi.shifts.print', $shift->id))->assertOk()->assertSeeInOrder([
            'IZZI KEBAB CAFE', 'LAPORAN LACI KASIR', 'Shift', '#'.$shift->id, 'Kasir', 'inka',
            'Transaksi', '3', 'Diskon', '-2,000', 'Pembatalan', '-18,000', 'OMSET BERSIH', '58,600',
            'Tunai (1)', '18,000', 'QRIS (1)', '18,000', 'GoFood (1)', '22,600', 'Non Tunai', '40,600',
            'Modal awal', '100,000', 'Penjualan tunai', '+18,000', 'Pengeluaran', '-7,000', 'Es batu', '7,000',
            'Perkiraan', '111,000', 'Uang fisik', '110,000', 'SELISIH', '-1,000', 'Kurang 1000',
            'MENU TERJUAL', '2 x Nasi Goreng', 'batal 1', '1 x Jumbo Kebab', 'Insentif menu berat (2 porsi)', '1,000', 'PEMBATALAN',
        ], false);
    }

    public function test_list_filters_totals_and_cashier_scope(): void
    {
        $this->busyShift();
        $this->as($this->cashier)->post(route('izzi.shifts.close'), ['actual_cash' => 118000])->assertSessionHasNoErrors();
        $other = $this->user('kasir_izzi', 'izzi', $this->branch, 'budi');
        $this->travelTo(Carbon::parse('2026-12-04 09:00', 'Asia/Jakarta'));
        $this->open($other, 50000);
        $this->sell($other, $this->menu('Pangsit', 15000), 2, 'transfer');

        $this->as($this->admin)->get(route('izzi.shifts'))->assertInertia(fn (Assert $p) => $p->component('Izzi/Shifts')
            ->where('summary.shifts', 2)->where('summary.net_total', 58600 + 30000)->where('summary.cash', 18000)->where('summary.non_cash', 40600 + 30000)
            ->has('shifts.data', 2)->where('shifts.data.0.cashier', 'budi')->where('shifts.data.0.status', 'open')->where('shifts.data.0.net_total', 30000)
            ->where('shifts.data.0.expected_cash', 50000)->where('shifts.data.1.net_total', 58600)->has('cashiers', 2));
        $this->get(route('izzi.shifts', ['date_from' => '2026-12-03', 'date_to' => '2026-12-03']))->assertInertia(fn (Assert $p) => $p->where('summary.shifts', 1)->where('shifts.data.0.cashier', 'inka'));
        $this->get(route('izzi.shifts', ['cashier_id' => $other->id]))->assertInertia(fn (Assert $p) => $p->where('summary.shifts', 1)->where('summary.net_total', 30000));
        // Cashiers only ever see their own drawers.
        $this->as($this->cashier)->get(route('izzi.shifts', ['cashier_id' => $other->id]))->assertInertia(fn (Assert $p) => $p->where('summary.shifts', 0)->where('cashiers', []));
        $this->as($this->cashier)->get(route('izzi.shifts'))->assertInertia(fn (Assert $p) => $p->where('summary.shifts', 1)->where('shifts.data.0.cashier', 'inka'));
    }

    public function test_period_exports(): void
    {
        $this->busyShift();
        $this->as($this->cashier)->post(route('izzi.shifts.close'), ['actual_cash' => 113000, 'expenses' => [['description' => 'Gas', 'amount' => 5000]]])->assertSessionHasNoErrors();

        $csv = $this->as($this->admin)->get(route('izzi.shifts.export', ['format' => 'csv', 'date_from' => '2026-12-01', 'date_to' => '2026-12-31']))->assertOk()->streamedContent();
        $this->assertStringContainsString('inka', $csv);
        $this->assertStringContainsString('QRIS', $csv);

        $response = $this->as($this->admin)->get(route('izzi.shifts.export', ['format' => 'xlsx']))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'laci').'.xlsx';
        file_put_contents($path, $response->getFile()->getContent());
        $book = IOFactory::load($path);
        $this->assertSame(['Shift', 'Rekap Harian'], $book->getSheetNames());
        $sheet = $book->getSheetByName('Shift');
        $header = $sheet->rangeToArray('A7:Z7', null, true, false)[0];
        $row = array_combine(array_map(fn ($h) => (string) $h, $header), $sheet->rangeToArray('A8:Z8', null, true, false)[0]);
        $this->assertSame('inka', $row['Kasir']);
        $this->assertSame([18000, 18000, 22600, 58600, 5000, 113000, 0], array_map('intval', [$row['Tunai'], $row['QRIS'], $row['GoFood'], $row['Omset Bersih'], $row['Pengeluaran'], $row['Perkiraan Uang Laci'], $row['Selisih']]));
        $daily = $book->getSheetByName('Rekap Harian');
        $this->assertSame('03/12/2026', $daily->getCell('A8')->getValue());
        $this->assertSame(58600, (int) $daily->getCell(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(4 + 6).'8')->getValue());
        @unlink($path);
    }
}
