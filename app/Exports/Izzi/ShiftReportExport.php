<?php

namespace App\Exports\Izzi;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/** Izzi cash drawer report: one row per shift, and a daily recap. */
class ShiftReportExport implements WithMultipleSheets
{
    /**
     * @param Collection $rows    ShiftReports::row() + ['methods' => [method => net]]
     * @param array      $columns payment method code => label, in column order
     */
    public function __construct(
        protected Collection $rows,
        protected array $columns,
        protected string $branchName,
        protected ?string $dateFrom,
        protected ?string $dateTo,
        protected CarbonInterface $generatedAt,
    ) {}

    private static function col(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index);
    }

    public function sheets(): array
    {
        $period = ($this->dateFrom ? Carbon::parse($this->dateFrom)->format('d/m/Y') : 'awal').' s/d '.($this->dateTo ? Carbon::parse($this->dateTo)->format('d/m/Y') : 'sekarang').' (WIB)';
        $meta = [
            ['LAPORAN LACI KASIR IZZI KEBAB'],
            ['Cabang', $this->branchName],
            ['Periode (tanggal buka laci)', $period],
            ['Dibuat pada', $this->generatedAt->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB'],
            ['Catatan', 'Nominal bersih setelah diskon dan pembatalan. Perkiraan uang laci = modal awal + tunai − pengeluaran.'],
            [''],
        ];
        $methodKeys = array_keys($this->columns);
        $wib = fn ($v) => $v ? Carbon::parse($v)->timezone('Asia/Jakarta')->format('d/m/Y H:i') : '';
        $sum = fn ($key) => $this->rows->sum($key);

        // Sheet 1: one row per shift.
        $head = ['Shift', 'Kasir', 'Buka (WIB)', 'Tutup (WIB)', 'Status', 'Transaksi', 'Modal Awal', ...array_values($this->columns),
            'Omset Bersih', 'Diskon', 'Pembatalan', 'Pengeluaran', 'Perkiraan Uang Laci', 'Uang Fisik', 'Selisih', 'Catatan'];
        $shiftRows = $this->rows->map(fn ($r) => ['#'.$r['id'], (string) $r['cashier'], $wib($r['opened_at']), $wib($r['closed_at']), $r['status'] === 'open' ? 'Aktif' : 'Ditutup',
            $r['transactions'], $r['starting_cash'], ...array_map(fn ($m) => (int) ($r['methods'][$m] ?? 0), $methodKeys),
            $r['net_total'], $r['discount'], $r['cancelled'], $r['expenses'], $r['expected_cash'], $r['actual_cash'], $r['discrepancy'], (string) $r['note']])->values()->all();
        $total = ['TOTAL', '', '', '', '', $sum('transactions'), $sum('starting_cash'),
            ...array_map(fn ($m) => $this->rows->sum(fn ($r) => (int) ($r['methods'][$m] ?? 0)), $methodKeys),
            $sum('net_total'), $sum('discount'), $sum('cancelled'), $sum('expenses'), $sum('expected_cash'),
            $this->rows->sum(fn ($r) => (int) $r['actual_cash']), $this->rows->sum(fn ($r) => (int) $r['discrepancy']), ''];
        $count = count($head);
        $widths = []; foreach (range(1, $count) as $i) $widths[self::col($i)] = 14;
        $widths['A'] = 9; $widths['B'] = 20; $widths['C'] = 17; $widths['D'] = 17; $widths['E'] = 10; $widths['F'] = 11; $widths[self::col($count)] = 32;
        $money = array_map(fn ($i) => self::col($i), range(7, $count - 1));

        // Sheet 2: daily recap by the day the drawer was opened.
        $days = $this->rows->groupBy(fn ($r) => Carbon::parse($r['opened_at'])->timezone('Asia/Jakarta')->toDateString())->sortKeys();
        $dayHead = ['Tanggal', 'Jumlah Shift', 'Transaksi', ...array_values($this->columns), 'Omset Bersih', 'Diskon', 'Pengeluaran', 'Selisih'];
        $dayRows = $days->map(fn ($g, $d) => [Carbon::parse($d)->format('d/m/Y'), $g->count(), $g->sum('transactions'),
            ...array_map(fn ($m) => $g->sum(fn ($r) => (int) ($r['methods'][$m] ?? 0)), $methodKeys),
            $g->sum('net_total'), $g->sum('discount'), $g->sum('expenses'), $g->sum(fn ($r) => (int) $r['discrepancy'])])->values()->all();
        $dayTotal = ['TOTAL', $this->rows->count(), $sum('transactions'), ...array_map(fn ($m) => $this->rows->sum(fn ($r) => (int) ($r['methods'][$m] ?? 0)), $methodKeys),
            $sum('net_total'), $sum('discount'), $sum('expenses'), $this->rows->sum(fn ($r) => (int) $r['discrepancy'])];
        $dayCount = count($dayHead);
        $dayWidths = []; foreach (range(1, $dayCount) as $i) $dayWidths[self::col($i)] = 15;
        $dayMoney = array_map(fn ($i) => self::col($i), range(4, $dayCount));

        return [
            new ReportSheet('Shift', [...$meta, $head, ...$shiftRows, $total], 7, $widths, $money, ['B', self::col($count)]),
            new ReportSheet('Rekap Harian', [...$meta, $dayHead, ...$dayRows, $dayTotal], 7, $dayWidths, $dayMoney),
        ];
    }
}
