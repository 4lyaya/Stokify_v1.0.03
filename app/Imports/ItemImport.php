<?php

namespace App\Imports;

use App\Models\Item;
use App\Models\Category;
use App\Models\Supplier;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ItemsImport implements ToCollection, WithHeadingRow
{
    private $errors = [];
    private $successCount = 0;

    public function collection(Collection $rows)
    {
        foreach ($rows as $index => $row) {
            try {
                // Validate row data
                $validator = Validator::make($row->toArray(), [
                    'kode' => 'required|unique:items,code',
                    'nama' => 'required|string|max:255',
                    'stok' => 'required|integer|min:0',
                    'stok_minimal' => 'required|integer|min:0',
                    'harga_satuan' => 'required|numeric|min:0',
                    'satuan' => 'required|string|max:20',
                    'status' => 'nullable|in:active,inactive,discontinued',
                ]);

                if ($validator->fails()) {
                    $this->errors[] = [
                        'row' => $index + 2, // +2 karena header + 1-based index
                        'errors' => $validator->errors()->all()
                    ];
                    continue;
                }

                // Prepare data
                $data = [
                    'code' => $row['kode'],
                    'name' => $row['nama'],
                    'description' => $row['deskripsi'] ?? null,
                    'stock_quantity' => $row['stok'],
                    'min_stock' => $row['stok_minimal'],
                    'unit_price' => $row['harga_satuan'],
                    'unit_type' => $row['satuan'],
                    'purchase_price' => $row['harga_beli'] ?? null,
                    'selling_price' => $row['harga_jual'] ?? null,
                    'location' => $row['lokasi'] ?? null,
                    'status' => $row['status'] ?? 'active',
                    'barcode' => $row['barcode'] ?? null,
                    'weight' => $row['berat'] ?? null,
                ];

                // Handle category
                if (!empty($row['kategori'])) {
                    $category = Category::firstOrCreate(
                        ['name' => $row['kategori']],
                        ['status' => 'active', 'created_by' => auth()->id()]
                    );
                    $data['category_id'] = $category->id;
                }

                // Handle supplier
                if (!empty($row['supplier'])) {
                    $supplier = Supplier::firstOrCreate(
                        ['name' => $row['supplier']],
                        ['status' => 'active', 'created_by' => auth()->id()]
                    );
                    $data['supplier_id'] = $supplier->id;
                }

                // Handle expiry date
                if (!empty($row['tanggal_kadaluarsa'])) {
                    try {
                        $data['expiry_date'] = \Carbon\Carbon::createFromFormat('d/m/Y', $row['tanggal_kadaluarsa']);
                    } catch (\Exception $e) {
                        // Try different format
                        $data['expiry_date'] = \Carbon\Carbon::parse($row['tanggal_kadaluarsa']);
                    }
                }

                // Create item
                Item::create($data);
                $this->successCount++;
            } catch (\Exception $e) {
                $this->errors[] = [
                    'row' => $index + 2,
                    'errors' => ['Error: ' . $e->getMessage()]
                ];
            }
        }
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getSuccessCount(): int
    {
        return $this->successCount;
    }

    public function getTotalCount(): int
    {
        return $this->successCount + count($this->errors);
    }
}
