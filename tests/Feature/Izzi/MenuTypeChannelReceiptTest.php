<?php
namespace Tests\Feature\Izzi;

use App\Models\{Branch, Product, ProductCategory, Unit, User};
use App\Services\Izzi\Pricing;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Izzi menu types + cashier incentive, platform price tiers, discount and the new receipt. */
class MenuTypeChannelReceiptTest extends TestCase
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
        $this->travelTo(Carbon::parse('2026-11-24 17:47', 'Asia/Jakarta'));
        $this->branch = Branch::create(['code' => Str::random(6), 'name' => 'Izzi Letda', 'type' => 'cabang', 'entity' => 'izzi', 'is_active' => true,
            'address' => "Jl. Letda Sujono No.89 Medan\n(Depan RS Colombia Asia Aksara)", 'phone' => '08116301683']);
        $this->admin = $this->user('admin_izzi', 'izzi', $this->branch);
        $this->cashier = $this->user('kasir_izzi', 'izzi', $this->branch, 'inka');
        $this->owner = $this->user('owner', 'all');
        $this->ingredient = $this->ingredient();
    }

    private function user(string $role, string $entity, ?Branch $b = null, ?string $name = null): User
    {
        Role::findOrCreate($role, 'web');
        $u = User::factory()->create(['entity' => $entity, 'branch_id' => $b?->id, ...($name ? ['name' => $name] : [])]);
        $u->assignRole($role);
        return $u;
    }

    private function as(User $user) { return $this->actingAs($user)->withSession(['active_branch_id' => $user->branch_id]); }

    private function ingredient(): int
    {
        $unit = Unit::firstOrCreate(['name' => 'Master gram'], ['abbreviation' => 'gram', 'entity_scope' => 'all']);
        $category = ProductCategory::firstOrCreate(['name' => 'Bahan bersama'], ['entity_scope' => 'all']);
        $p = Product::create(['code' => Str::random(8), 'name' => 'Tepung', 'unit_id' => $unit->id, 'category_id' => $category->id, 'entity_scope' => 'all', 'status' => 'active', 'source_type' => 'purchased', 'product_type' => 'INV']);
        $this->as($this->admin)->post(route('izzi.ingredients.store'), ['product_id' => $p->id, 'purchase_unit' => 'Sak', 'purchase_factor' => '100000'])->assertSessionHasNoErrors();
        $this->as($this->admin)->post(route('izzi.receipts.store'), ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'date' => '2026-11-24', 'time' => '08:00',
            'origin' => 'Pemasok', 'notes' => 'Penerimaan awal bahan', 'items' => [['product_id' => $p->id, 'quantity' => '1', 'mode' => 'purchase']]])->assertSessionHasNoErrors();
        return $p->id;
    }

    private function menu(string $name, int $price, string $type = 'snack', array $extra = []): int
    {
        $code = Str::upper(Str::random(6));
        $this->as($this->admin)->post(route('izzi.menus.store'), ['code' => $code, 'name' => $name, 'category' => 'Menu', 'price' => $price, 'is_active' => true,
            'menu_type' => $type, 'recipe' => [['product_id' => $this->ingredient, 'quantity' => '10']], ...$extra])->assertSessionHasNoErrors()->assertRedirect();
        return (int) DB::table('izzi_menus')->where('code', $code)->value('id');
    }

    private function openShift(?User $cashier = null): void
    {
        $this->as($cashier ?? $this->cashier)->post(route('izzi.shifts.open'), ['starting_cash' => 50000])->assertSessionHasNoErrors();
    }

    private function sell(array $items, array $extra = [], ?User $cashier = null)
    {
        // The payment decides the price, exactly like the POS screen does.
        $method = $extra['payment_method'] ?? $extra['payment_type'] ?? 'cash';
        $pricing = app(Pricing::class);
        $channel = $pricing->channelForPayment($method);
        $lines = array_map(fn ($i) => ['menu_id' => $i[0], 'quantity' => $i[1], 'price' => $i[2] ?? $pricing->price(DB::table('izzi_menus')->find($i[0]), $channel)], $items);
        $total = array_sum(array_map(fn ($l) => $l['price'] * $l['quantity'], $lines)) - (int) ($extra['discount'] ?? 0);
        $payload = ['checkout_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_method' => $method,
            'amount_paid' => $method === 'cash' ? 1000000 : $total, 'items' => $lines, ...$extra];
        return $this->as($cashier ?? $this->cashier)->post(route('izzi.checkout'), $payload);
    }

    private function lastSale(): object { return DB::table('izzi_sales')->orderByDesc('id')->first(); }

    public function test_platform_prices_follow_markup_without_rounding_and_wrong_price_is_rejected(): void
    {
        $this->assertSame(19000, Pricing::apply(15000, 2000, 1000));
        $this->assertSame(19500, Pricing::apply(15000, 3000, 0));
        $this->assertSame(18750, Pricing::apply(15000, 2500, 0));
        $m = $this->menu('Pangsit Rebus', 15000);
        $this->openShift();
        $this->as($this->cashier)->get(route('izzi.pos'))->assertInertia(fn (Assert $p) => $p->component('Izzi/Pos')
            ->where('products.0.prices.gofood', 19000)
            ->where('products.0.prices.grabfood', 19500)->where('products.0.prices.shopeefood', 18750)->where('products.0.price', 15000)
            ->where('paymentMethods', fn ($m) => collect($m)->pluck('code')->all() === ['cash', 'transfer', 'qris', 'gofood', 'grabfood', 'shopeefood']));

        $this->sell([[$m, 1, 15000]], ['payment_method' => 'gofood'])->assertSessionHasErrors('items');
        $this->assertDatabaseCount('izzi_sales', 0);
        $this->sell([[$m, 2]], ['payment_method' => 'shopeefood'])->assertSessionHasNoErrors();
        $sale = $this->lastSale();
        $this->assertSame('shopeefood', $sale->order_type);
        $this->assertSame(37500, (int) $sale->total);
        $this->assertDatabaseHas('izzi_sale_lines', ['sale_id' => $sale->id, 'price' => 18750, 'base_price' => 15000]);
    }

    public function test_markup_settings_and_menu_override_apply_to_next_sale_only(): void
    {
        $m = $this->menu('Jumbo Kebab', 20000, 'snack', ['channel_prices' => ['grabfood' => 27000]]);
        $this->openShift();
        $this->sell([[$m, 1]], ['payment_method' => 'grabfood'])->assertSessionHasNoErrors();
        $this->assertSame(27000, (int) $this->lastSale()->total);

        $channels = $this->as($this->admin)->get(route('izzi.settings'))->viewData('page')['props']['channels'];
        $channels = array_map(fn ($c) => $c['code'] === 'gofood' ? [...$c, 'markup_percent' => '10', 'markup_fixed' => 500] : $c, $channels);
        $this->as($this->owner)->put(route('izzi.settings.update'), ['incentive_default' => 500, 'receipt_title' => 'X', 'receipt_footer' => 'Y', 'channels' => $channels])->assertForbidden();
        $this->as($this->admin)->put(route('izzi.settings.update'), ['incentive_default' => 750, 'receipt_title' => 'IZZI KEBAB CAFE', 'receipt_footer' => 'TERIMA KASIH',
            'channels' => [...$channels, ['id' => null, 'name' => 'Maxim Food', 'markup_percent' => '12.5', 'markup_fixed' => 0, 'is_platform' => true, 'is_active' => true]]])->assertSessionHasNoErrors();
        $this->assertSame(1000, (int) DB::table('izzi_price_channels')->where('code', 'gofood')->value('markup_basis_points'));
        $this->assertSame(1250, (int) DB::table('izzi_price_channels')->where('code', 'maxim_food')->value('markup_basis_points'));
        $this->sell([[$m, 1]], ['payment_method' => 'gofood'])->assertSessionHasNoErrors();
        $this->assertSame(22500, (int) $this->lastSale()->total);
        $this->assertDatabaseHas('master_activity_logs', ['module' => 'izzi_settings', 'user_id' => $this->admin->id]);

        $off = array_map(fn ($c) => [...$c, 'is_active' => false], $channels);
        $this->as($this->admin)->put(route('izzi.settings.update'), ['incentive_default' => 500, 'receipt_title' => 'A', 'receipt_footer' => 'B', 'channels' => $off])->assertSessionHasErrors();
    }

    public function test_heavy_menu_incentive_is_snapshotted_per_portion_and_excludes_cancellations(): void
    {
        $nasi = $this->menu('Nasi Goreng', 18000, 'berat');
        $mie = $this->menu('Mie Ayam', 17000, 'berat', ['incentive_amount' => 700]);
        $kebab = $this->menu('Jumbo Kebab', 20000, 'snack', ['incentive_amount' => 900]);
        $this->assertNull(DB::table('izzi_menus')->where('id', $kebab)->value('incentive_amount'));
        $this->openShift();
        $this->sell([[$nasi, 3], [$mie, 2], [$kebab, 4]])->assertSessionHasNoErrors();
        $sale = $this->lastSale();
        $line = fn ($menu) => DB::table('izzi_sale_lines')->where('sale_id', $sale->id)->where('menu_id', $menu)->first();
        $this->assertSame([500, 'berat'], [(int) $line($nasi)->incentive_per_unit, $line($nasi)->menu_type]);
        $this->assertSame(700, (int) $line($mie)->incentive_per_unit);
        $this->assertSame([0, 'snack'], [(int) $line($kebab)->incentive_per_unit, $line($kebab)->menu_type]);

        DB::table('izzi_settings')->where('key', 'incentive_default')->update(['value' => '1000']);
        $this->as($this->admin)->post(route('izzi.sales.cancel', $sale->id), ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'reason' => 'Salah input pesanan',
            'confirmed' => true, 'items' => [['line_id' => $line($nasi)->id, 'unused' => 1, 'wasted' => 0]]])->assertSessionHasNoErrors();

        $this->as($this->admin)->get(route('izzi.reports.menu-sales', ['tab' => 'cashier']))->assertInertia(fn (Assert $p) => $p->component('Izzi/MenuSalesReport')
            ->where('summary.heavy_quantity', 4)->where('summary.incentive', 2 * 500 + 2 * 700)->where('summary.cancelled_quantity', 1)
            ->where('cashierRows.0.name', 'inka')->where('cashierRows.0.incentive', 2400)->where('cashierRows.0.heavy_quantity', 4));
        $this->get(route('izzi.reports.menu-sales', ['menu_type' => 'snack']))->assertInertia(fn (Assert $p) => $p->where('summary.incentive', 0)->where('summary.net_quantity', 4)->has('rows.data', 1));
    }

    public function test_discount_reduces_net_total_and_cancellation_never_goes_negative(): void
    {
        $m = $this->menu('Super Jumbo Kebab', 25000);
        $this->openShift();
        $this->sell([[$m, 2]], ['discount' => 70000])->assertSessionHasErrors('discount');
        $this->sell([[$m, 2]], ['discount' => 10000])->assertSessionHasNoErrors();
        $sale = $this->lastSale();
        $this->assertSame([50000, 10000, 40000, 40000], [(int) $sale->subtotal, (int) $sale->discount, (int) $sale->total, (int) $sale->net_total]);
        $lineId = DB::table('izzi_sale_lines')->where('sale_id', $sale->id)->value('id');
        $cancel = fn ($qty) => $this->as($this->admin)->post(route('izzi.sales.cancel', $sale->id), ['request_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id,
            'reason' => 'Pelanggan batal', 'confirmed' => true, 'items' => [['line_id' => $lineId, 'unused' => $qty, 'wasted' => 0]]]);
        $cancel(1)->assertSessionHasNoErrors();
        $this->assertSame(20000, (int) DB::table('izzi_sales')->find($sale->id)->net_total);
        $cancel(1)->assertSessionHasNoErrors();
        $this->assertSame([0, 'cancelled'], [(int) DB::table('izzi_sales')->find($sale->id)->net_total, DB::table('izzi_sales')->find($sale->id)->status]);
        $this->assertSame(40000, (int) DB::table('izzi_cancellations')->sum('refund_amount'));
    }

    public function test_six_payment_methods_price_and_cash_drawer(): void
    {
        $m = $this->menu('Pangsit Rebus', 15000);
        $this->openShift();
        $this->sell([[$m, 1]], ['payment_method' => 'debit_card'])->assertSessionHasErrors('payment_method');
        $this->sell([[$m, 1]], ['payment_method' => 'voucher'])->assertSessionHasErrors('payment_method');
        $this->sell([[$m, 1, 19000]], ['payment_method' => 'qris'])->assertSessionHasErrors('items'); // QRIS uses the normal price
        $this->sell([[$m, 1, 15000]], ['payment_method' => 'gofood'])->assertSessionHasErrors('items'); // GoFood uses the GoFood price
        $this->sell([[$m, 1]], ['payment_method' => 'qris', 'amount_paid' => 20000])->assertSessionHasErrors('amount_paid'); // non-cash must be exact
        $this->assertDatabaseCount('izzi_sales', 0);

        $expected = ['cash' => [15000, 'dine_in', 'cash'], 'transfer' => [15000, 'dine_in', 'transfer'], 'qris' => [15000, 'dine_in', 'transfer'],
            'gofood' => [19000, 'gofood', 'transfer'], 'grabfood' => [19500, 'grabfood', 'transfer'], 'shopeefood' => [18750, 'shopeefood', 'transfer']];
        foreach ($expected as $method => [$total, $order, $type]) {
            $this->sell([[$m, 1]], ['payment_method' => $method, 'payment_reference' => 'REF-'.$method])->assertSessionHasNoErrors();
            $sale = $this->lastSale();
            $this->assertSame([$method, $type, $order, $total], [$sale->payment_method, $sale->payment_type, $sale->order_type, (int) $sale->total], $method);
        }
        // Discount still works with any payment.
        $this->sell([[$m, 2]], ['payment_method' => 'gofood', 'discount' => 3000])->assertSessionHasNoErrors();
        $this->assertSame([38000, 3000, 35000], [(int) $this->lastSale()->subtotal, (int) $this->lastSale()->discount, (int) $this->lastSale()->total]);

        // Only cash goes into the drawer; the shift shows every method separately.
        $this->as($this->cashier)->get(route('izzi.shifts'))->assertInertia(fn (Assert $p) => $p->where('cash_sales', 15000)
            ->where('payment_breakdown', fn ($rows) => collect($rows)->pluck('total', 'label')->all() === ['Tunai' => 15000, 'Transfer' => 15000, 'QRIS' => 15000, 'GoFood' => 54000, 'GrabFood' => 19500, 'ShopeeFood' => 18750]));
        $this->as($this->admin)->get(route('izzi.sales', ['payment' => 'gofood']))->assertInertia(fn (Assert $p) => $p->where('summary.transactions', 2)
            ->where('sales.data.0.payment_label', 'GoFood'));
        $this->get(route('izzi.reports.menu-sales', ['payment' => 'qris']))->assertInertia(fn (Assert $p) => $p->where('summary.transactions', 1)->where('summary.revenue', 15000));
        $this->get(route('izzi.reports.menu-sales'))->assertInertia(fn (Assert $p) => $p->where('summary.payments', fn ($rows) => collect($rows)->firstWhere('method', 'gofood')['transactions'] === 2));
    }

    public function test_older_sales_keep_their_retired_payment_label(): void
    {
        $m = $this->menu('Jumbo Kebab', 20000);
        $this->openShift();
        $this->sell([[$m, 1]], ['payment_method' => 'transfer'])->assertSessionHasNoErrors();
        DB::table('izzi_sales')->where('id', $this->lastSale()->id)->update(['payment_method' => 'debit_card']);
        $this->as($this->admin)->get(route('izzi.sales', ['payment' => 'debit_card']))->assertInertia(fn (Assert $p) => $p->where('summary.transactions', 1)
            ->where('sales.data.0.payment_label', 'Debit Card')->where('paymentMethods.debit_card', 'Debit Card'));
        // A client that only sends the old cash/transfer field still works.
        $this->as($this->cashier)->post(route('izzi.checkout'), ['checkout_key' => (string) Str::uuid(), 'branch_id' => $this->branch->id, 'payment_type' => 'cash',
            'amount_paid' => 20000, 'items' => [['menu_id' => $m, 'quantity' => 1, 'price' => 20000]]])->assertSessionHasNoErrors();
        $this->assertSame(['cash', 'cash'], [$this->lastSale()->payment_method, $this->lastSale()->payment_type]);
    }

    public function test_receipt_matches_reference_layout_content(): void
    {
        $a = $this->menu('Jumbo Kebab', 20000); $b = $this->menu('Super Jumbo Kebab', 25000);
        $c = $this->menu('Pangsit Rebus', 15000); $d = $this->menu('Free Mineral', 0);
        $this->openShift();
        $this->sell([[$a, 1], [$b, 1], [$c, 1], [$d, 1]], ['payment_method' => 'qris', 'payment_reference' => 'qr', 'table_number' => '7'])->assertSessionHasNoErrors();
        $sale = $this->lastSale();
        $this->as($this->cashier)->get(route('izzi.sales.receipt', ['sale' => $sale->id, 'branch_id' => $this->branch->id]))->assertOk()
            ->assertSeeInOrder(['IZZI KEBAB CAFE', 'Jl. Letda Sujono No.89 Medan', 'Telp. 08116301683 - Fax -', 'No #', $sale->number, 'Kasir', 'inka',
                'Tanggal', '24-11-2026', '17:47', 'No Meja', '7', 'Nama', 'Umum', 'Dine-In', '1 x @ 20,000', 'Jumbo Kebab', '20,000', '1 x @ 0', 'Free Mineral',
                'Total Menu 4', 'SUBTOTAL', '60,000', 'DISKON', '0', 'TOTAL', '60,000', 'TUNAI', '0', 'NON TUNAI', '60,000', 'KEMBALI', '0', 'QRIS', 'qr', 'TERIMA KASIH'], false);
    }

    public function test_report_access_filters_and_exports(): void
    {
        $nasi = $this->menu('Nasi Goreng', 18000, 'berat');
        $other = $this->user('kasir_izzi', 'izzi', $this->branch, 'budi');
        $this->openShift(); $this->openShift($other);
        $this->sell([[$nasi, 2]], ['payment_method' => 'gofood'])->assertSessionHasNoErrors();
        $this->sell([[$nasi, 5]], [], $other)->assertSessionHasNoErrors();

        // A cashier only sees their own sales, even when asking for another cashier.
        $this->as($this->cashier)->get(route('izzi.reports.menu-sales', ['cashier_id' => $other->id]))->assertInertia(fn (Assert $p) => $p
            ->where('summary.net_quantity', 2)->where('summary.incentive', 1000)->where('cashiers', []));
        $this->as($this->owner)->get(route('izzi.reports.menu-sales', ['branch_id' => 'all']))->assertInertia(fn (Assert $p) => $p
            ->where('summary.net_quantity', 7)->where('summary.incentive', 3500)->where('allBranches', true)
            ->where('rows.data.0.branch_id', $this->branch->id));
        $this->as($this->admin)->get(route('izzi.reports.menu-sales', ['payment' => 'gofood']))->assertInertia(fn (Assert $p) => $p->where('summary.net_quantity', 2)->where('summary.revenue', 2 * 22600));
        $this->as($this->admin)->get(route('izzi.reports.menu-sales', ['date_from' => '2026-11-25', 'date_to' => '2026-11-25']))->assertInertia(fn (Assert $p) => $p->where('summary.transactions', 0));
        $this->as($this->admin)->get(route('izzi.reports.menu-sales', ['search' => 'budi', 'tab' => 'menu']))->assertInertia(fn (Assert $p) => $p->where('menuRows.0.net_quantity', 5));

        $csv = $this->as($this->admin)->get(route('izzi.reports.menu-sales.export', ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Nasi Goreng', $csv);
        $this->assertStringContainsString('budi', $csv);

        $response = $this->as($this->admin)->get(route('izzi.reports.menu-sales.export', ['format' => 'xlsx']))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'izzi').'.xlsx';
        file_put_contents($path, $response->getFile()->getContent());
        $book = IOFactory::load($path);
        $this->assertSame(['Ringkasan', 'Rincian', 'Per Kasir', 'Per Menu', 'Per Hari'], $book->getSheetNames());
        $summary = $book->getSheetByName('Ringkasan');
        $this->assertSame(3500, (int) $summary->getCell('B15')->getValue());
        $kasir = $book->getSheetByName('Per Kasir');
        $this->assertSame('budi', $kasir->getCell('A8')->getValue());
        $this->assertSame(2500, (int) $kasir->getCell('F8')->getValue());
        @unlink($path);
    }

    public function test_migration_rollback_and_rerun_keep_existing_sales(): void
    {
        $m = $this->menu('Jumbo Kebab', 20000);
        $this->openShift();
        $this->sell([[$m, 1]], ['payment_method' => 'gofood'])->assertSessionHasNoErrors();
        $migration = require database_path('migrations/2026_11_30_000000_add_izzi_menu_types_channels_receipt.php');
        $migration->down();
        $migration->down(); // an interrupted rollback can run again
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('izzi_sales', 'order_type'));
        $migration->up();
        $migration->up(); // and so can an interrupted migration
        $sale = $this->lastSale();
        $this->assertSame(['dine_in', 25000], [$sale->order_type, (int) $sale->subtotal]);
        $this->assertSame(25000, (int) DB::table('izzi_sale_lines')->where('sale_id', $sale->id)->value('base_price'));
    }

    public function test_existing_sales_without_new_fields_stay_readable(): void
    {
        $m = $this->menu('Jumbo Kebab', 20000);
        $this->openShift();
        $this->sell([[$m, 1]])->assertSessionHasNoErrors();
        $sale = $this->lastSale();
        // Simulate a row written before this migration.
        DB::table('izzi_sales')->where('id', $sale->id)->update(['subtotal' => null, 'payment_method' => null]);
        DB::table('izzi_sale_lines')->where('sale_id', $sale->id)->update(['base_price' => null]);
        $this->as($this->owner)->get(route('izzi.sales.receipt', ['sale' => $sale->id, 'branch_id' => $this->branch->id]))->assertOk()->assertSee('SUBTOTAL');
        $this->get(route('izzi.reports.menu-sales'))->assertInertia(fn (Assert $p) => $p->where('summary.revenue', 20000));
        $this->as($this->owner)->get(route('owner.reports', ['unit_bisnis' => 'izzi']))->assertOk();
    }
}
