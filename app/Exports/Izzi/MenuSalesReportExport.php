<?php

namespace App\Exports\Izzi;

use App\Services\Izzi\Pricing;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Izzi menu sales & incentive workbook: summary, detail, per cashier, per menu, per day. */
class MenuSalesReportExport implements WithMultipleSheets
{
    public function __construct(
        protected Collection $detail,
        protected Collection $cashiers,
        protected Collection $menus,
        protected Collection $days,
        protected array $summary,
        protected Collection $channels,
        protected string $branchName,
        protected string $dateFrom,
        protected string $dateTo,
        protected CarbonInterface $generatedAt,
        protected array $paymentLabels = [],
    ) {}

    public function sheets(): array
    {
        $type = fn ($t) => Pricing::MENU_TYPES[$t] ?? $t;
        $channel = fn ($c) => $this->channels[$c] ?? $c;
        $payment = fn ($method, $type) => $method === null ? ($type === 'cash' ? 'Tunai' : 'Non Tunai') : ($this->paymentLabels[$method] ?? $method);
        $meta = [
            ['LAPORAN PENJUALAN MENU & INSENTIF IZZI KEBAB'],
            ['Cabang', $this->branchName],
            ['Periode', Carbon::parse($this->dateFrom)->format('d/m/Y').' s/d '.Carbon::parse($this->dateTo)->format('d/m/Y').' (WIB)'],
            ['Dibuat pada', $this->generatedAt->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB'],
            ['Catatan', 'Qty bersih = qty terjual dikurangi porsi dibatalkan. Omzet menu dihitung sebelum diskon struk.'],
            [''],
        ];

        $summary = [...$meta,
            ['Ringkasan', 'Nilai'],
            ['Jumlah transaksi', $this->summary['transactions']],
            ['Porsi terjual (kotor)', $this->summary['quantity']],
            ['Porsi dibatalkan', $this->summary['cancelled_quantity']],
            ['Porsi bersih', $this->summary['net_quantity']],
            ['Porsi menu berat', $this->summary['heavy_quantity']],
            ['Porsi snack', $this->summary['snack_quantity']],
            ['Omzet menu', $this->summary['revenue']],
            ['Total insentif menu berat', $this->summary['incentive']],
            [''],
            ['Jenis Pesanan', 'Porsi Bersih', 'Omzet'],
            ...collect($this->summary['channels'])->map(fn ($c) => [$channel($c->order_type), (int) $c->net_quantity, (int) $c->revenue])->all(),
            [''],
            ['Pembayaran', 'Transaksi', 'Omzet'],
            ...collect($this->summary['payments'] ?? [])->map(fn ($p) => [$payment($p->method, null), (int) $p->transactions, (int) $p->revenue])->all(),
        ];

        return [
            new ReportSheet('Ringkasan', $summary, 7, ['A' => 34, 'B' => 22, 'C' => 18], ['C'], [], ['B14', 'B15'], false),
            new ReportSheet('Rincian', [...$meta,
                ['Waktu (WIB)', 'No Struk', 'Cabang', 'Kasir', 'Jenis Pesanan', 'Pembayaran', 'No Meja', 'Kode Menu', 'Menu', 'Jenis Menu', 'Qty', 'Batal', 'Qty Bersih', 'Harga', 'Omzet', 'Insentif/Porsi', 'Total Insentif'],
                ...$this->detail->map(fn ($r) => [Carbon::parse($r->created_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'), $r->number, $r->branch_name, $r->actor_name,
                    $channel($r->order_type), $payment($r->payment_method, $r->payment_type), (string) $r->table_number, $r->menu_code, $r->menu_name, $type($r->menu_type), (int) $r->quantity, (int) $r->cancelled_quantity,
                    (int) $r->net_quantity, (int) $r->price, (int) $r->revenue, (int) $r->incentive_per_unit, (int) $r->incentive])->all(),
                ['TOTAL', '', '', '', '', '', '', '', '', '', $this->summary['quantity'], $this->summary['cancelled_quantity'], $this->summary['net_quantity'], '', $this->summary['revenue'], '', $this->summary['incentive']],
            ], 7, ['A' => 20, 'B' => 24, 'C' => 18, 'D' => 18, 'E' => 14, 'F' => 14, 'G' => 9, 'H' => 14, 'I' => 30, 'J' => 16, 'K' => 8, 'L' => 8, 'M' => 11, 'N' => 13, 'O' => 14, 'P' => 14, 'Q' => 15],
                ['N', 'O', 'P', 'Q'], ['B', 'C', 'D', 'F', 'G', 'H', 'I']),
            new ReportSheet('Per Kasir', [...$meta,
                ['Kasir', 'Transaksi', 'Porsi Bersih', 'Porsi Menu Berat', 'Omzet Menu', 'Total Insentif'],
                ...$this->cashiers->map(fn ($r) => [$r->name, (int) $r->transactions, (int) $r->net_quantity, (int) $r->heavy_quantity, (int) $r->revenue, (int) $r->incentive])->all(),
                ['TOTAL', $this->summary['transactions'], $this->summary['net_quantity'], $this->summary['heavy_quantity'], $this->summary['revenue'], $this->summary['incentive']],
            ], 7, ['A' => 30, 'B' => 12, 'C' => 14, 'D' => 18, 'E' => 16, 'F' => 16], ['E', 'F'], ['A']),
            new ReportSheet('Per Menu', [...$meta,
                ['Kode', 'Menu', 'Jenis Menu', 'Terjual', 'Batal', 'Bersih', 'Omzet Menu', 'Total Insentif'],
                ...$this->menus->map(fn ($r) => [$r->code, $r->name, $type($r->menu_type), (int) $r->quantity, (int) $r->cancelled_quantity, (int) $r->net_quantity, (int) $r->revenue, (int) $r->incentive])->all(),
                ['TOTAL', '', '', $this->summary['quantity'], $this->summary['cancelled_quantity'], $this->summary['net_quantity'], $this->summary['revenue'], $this->summary['incentive']],
            ], 7, ['A' => 14, 'B' => 32, 'C' => 16, 'D' => 10, 'E' => 10, 'F' => 10, 'G' => 16, 'H' => 16], ['G', 'H'], ['A', 'B']),
            new ReportSheet('Per Hari', [...$meta,
                ['Tanggal', 'Transaksi', 'Porsi Bersih', 'Porsi Menu Berat', 'Omzet Menu', 'Total Insentif'],
                ...$this->days->map(fn ($r) => [Carbon::parse($r->date)->format('d/m/Y'), (int) $r->transactions, (int) $r->net_quantity, (int) $r->heavy_quantity, (int) $r->revenue, (int) $r->incentive])->all(),
                ['TOTAL', $this->summary['transactions'], $this->summary['net_quantity'], $this->summary['heavy_quantity'], $this->summary['revenue'], $this->summary['incentive']],
            ], 7, ['A' => 14, 'B' => 12, 'C' => 14, 'D' => 18, 'E' => 16, 'F' => 16], ['E', 'F']),
        ];
    }
}
