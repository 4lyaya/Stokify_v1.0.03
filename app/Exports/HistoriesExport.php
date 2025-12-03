<?php

namespace App\Exports;

use App\Models\History;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class HistoriesExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $startDate = null;
    protected $endDate = null;
    protected $type = null;

    public function __construct($histories = null)
    {
        $this->histories = $histories;
    }

    public function setStartDate($date)
    {
        $this->startDate = $date;
        return $this;
    }

    public function setEndDate($date)
    {
        $this->endDate = $date;
        return $this;
    }

    public function setType($type)
    {
        $this->type = $type;
        return $this;
    }

    public function collection()
    {
        if ($this->histories) {
            return $this->histories;
        }

        $query = History::with(['item', 'user'])
            ->completed()
            ->latest();

        if ($this->startDate) {
            $query->whereDate('effective_date', '>=', $this->startDate);
        }

        if ($this->endDate) {
            $query->whereDate('effective_date', '<=', $this->endDate);
        }

        if ($this->type) {
            $query->where('type', $this->type);
        }

        return $query->get();
    }

    public function headings(): array
    {
        return [
            'No. Referensi',
            'Tanggal',
            'Kode Item',
            'Nama Item',
            'Jenis Transaksi',
            'Jumlah Sebelum',
            'Jumlah Sesudah',
            'Perubahan',
            'Harga Satuan',
            'Total Nilai',
            'Operator',
            'Status',
            'Catatan',
            'No. Dokumen',
            'Referensi',
        ];
    }

    public function map($history): array
    {
        return [
            $history->reference_number,
            $history->effective_date->format('d/m/Y'),
            $history->item->code,
            $history->item->name,
            $history->type_label,
            $history->quantity_before,
            $history->quantity_after,
            $history->quantity_change_with_sign,
            $history->unit_price ? 'Rp ' . number_format($history->unit_price, 0, ',', '.') : '-',
            $history->total_value_formatted,
            $history->user->name,
            $history->status_label,
            $history->notes,
            $history->document_number ?? '-',
            $history->document_reference ?? '-',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],

            // Auto size columns
            'A' => ['width' => 20],
            'B' => ['width' => 12],
            'C' => ['width' => 15],
            'D' => ['width' => 30],
            'E' => ['width' => 15],
            'F' => ['width' => 15],
            'G' => ['width' => 15],
            'H' => ['width' => 15],
            'I' => ['width' => 15],
            'J' => ['width' => 15],
            'K' => ['width' => 20],
            'L' => ['width' => 12],
            'M' => ['width' => 30],
            'N' => ['width' => 15],
            'O' => ['width' => 20],

            // Number formatting
            'F' => ['numberFormat' => '#,##0'],
            'G' => ['numberFormat' => '#,##0'],
            'H' => ['numberFormat' => '#,##0'],
            'I' => ['numberFormat' => '"Rp"#,##0'],
            'J' => ['numberFormat' => '"Rp"#,##0'],
        ];
    }
}
