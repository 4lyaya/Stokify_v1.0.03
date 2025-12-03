<?php

namespace App\Exports;

use App\Models\Item;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ItemsExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected $items;

    public function __construct($items = null)
    {
        $this->items = $items ?? Item::with(['category', 'supplier'])->get();
    }

    public function collection()
    {
        return $this->items;
    }

    public function headings(): array
    {
        return [
            'Kode',
            'Nama',
            'Deskripsi',
            'Stok',
            'Stok Minimal',
            'Harga Satuan',
            'Satuan',
            'Harga Beli',
            'Harga Jual',
            'Kategori',
            'Supplier',
            'Lokasi',
            'Status',
            'Barcode',
            'Berat',
            'Dimensi (P x L x T)',
            'Serial Number',
            'Batch Number',
            'Tanggal Kadaluarsa',
        ];
    }

    public function map($item): array
    {
        return [
            $item->code,
            $item->name,
            $item->description,
            $item->stock_quantity,
            $item->min_stock,
            $item->unit_price,
            $item->unit_type_label,
            $item->purchase_price,
            $item->selling_price,
            $item->category ? $item->category->name : '',
            $item->supplier ? $item->supplier->name : '',
            $item->location,
            $item->status_label,
            $item->barcode,
            $item->weight,
            $item->dimension_length . ' x ' . $item->dimension_width . ' x ' . $item->dimension_height,
            $item->is_serialized ? 'Ya' : 'Tidak',
            $item->is_batched ? 'Ya' : 'Tidak',
            $item->expiry_date ? $item->expiry_date->format('d/m/Y') : '',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            // Style the first row as bold text
            1 => ['font' => ['bold' => true]],

            // Auto size columns
            'A' => ['width' => 15],
            'B' => ['width' => 30],
            'C' => ['width' => 40],
            'D' => ['width' => 10],
            'E' => ['width' => 10],
            'F' => ['width' => 15],
            'G' => ['width' => 10],
        ];
    }
}
