<?php

namespace App\Exports\Izzi;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/** One formatted sheet of the Izzi menu sales report. */
class ReportSheet implements FromArray, WithColumnWidths, WithEvents, WithStrictNullComparison, WithTitle
{
    public const MONEY = '[$Rp-421] #,##0';

    public function __construct(
        protected string $title,
        protected array $rows,
        protected int $headerRow,
        protected array $widths,
        protected array $moneyColumns = [],
        protected array $textColumns = [],
        protected array $moneyCells = [],
        protected bool $table = true,
    ) {}

    public function title(): string { return $this->title; }

    public function array(): array { return $this->rows; }

    public function columnWidths(): array { return $this->widths; }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $last = count($this->rows);
            $lastColumn = array_key_last($this->widths);
            $header = 'A'.$this->headerRow.':'.$lastColumn.$this->headerRow;

            // Names and receipt numbers stay text, even when they start with "=" or zeros.
            foreach ($this->textColumns as $column) {
                for ($r = $this->headerRow + 1; $r <= $last; $r++) {
                    $value = $this->rows[$r - 1][ord($column) - 65] ?? null;
                    if (is_string($value) && $value !== '') $sheet->setCellValueExplicit($column.$r, $value, DataType::TYPE_STRING);
                }
            }
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sheet->getStyle('A2:A5')->getFont()->setBold(true);
            $sheet->getStyle($header)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $sheet->getStyle($header)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('B45309');
            foreach ($this->moneyColumns as $column) $sheet->getStyle($column.($this->headerRow + 1).':'.$column.max($last, $this->headerRow + 1))->getNumberFormat()->setFormatCode(self::MONEY);
            foreach ($this->moneyCells as $cell) $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::MONEY);
            if ($this->table && $last > $this->headerRow) {
                $sheet->getStyle('A'.$last.':'.$lastColumn.$last)->getFont()->setBold(true);
                $sheet->getStyle('A'.$last.':'.$lastColumn.$last)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');
                if ($last - 1 > $this->headerRow) $sheet->setAutoFilter('A'.$this->headerRow.':'.$lastColumn.($last - 1));
                $sheet->freezePane('A'.($this->headerRow + 1));
            }
            $sheet->setSelectedCell('A1');
        }];
    }
}
