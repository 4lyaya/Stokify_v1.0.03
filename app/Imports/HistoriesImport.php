<?php

namespace App\Imports;

use App\Models\History;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class HistoriesImport implements ToCollection, WithHeadingRow
{
    private $errors = [];
    private $successCount = 0;

    public function collection(Collection $rows)
    {
        foreach ($rows as $index => $row) {
            try {
                // Validate required fields
                $validator = Validator::make($row->toArray(), [
                    'kode_item' => 'required',
                    'jenis' => 'required|in:masuk,keluar',
                    'jumlah' => 'required|integer|min:1',
                    'tanggal' => 'required|date',
                ]);

                if ($validator->fails()) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => $validator->errors()->all()
                    ];
                    continue;
                }

                // Find item by code
                $item = Item::where('code', $row['kode_item'])->first();
                if (!$item) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => ['Item dengan kode ' . $row['kode_item'] . ' tidak ditemukan']
                    ];
                    continue;
                }

                // Determine type
                $type = $row['jenis'] === 'masuk' ? History::TYPE_STOCK_IN : History::TYPE_STOCK_OUT;

                // For stock out, check availability
                if ($type === History::TYPE_STOCK_OUT && $item->stock_quantity < $row['jumlah']) {
                    $this->errors[] = [
                        'row' => $index + 2,
                        'errors' => ['Stok tidak mencukupi. Stok tersedia: ' . $item->stock_quantity]
                    ];
                    continue;
                }

                // Prepare data
                $data = [
                    'item_id' => $item->id,
                    'type' => $type,
                    'quantity' => $row['jumlah'],
                    'notes' => $row['catatan'] ?? null,
                    'effective_date' => $row['tanggal'],
                    'document_number' => $row['no_dokumen'] ?? null,
                    'unit_price' => $row['harga_satuan'] ?? $item->unit_price,
                ];

                // Create history
                if ($type === History::TYPE_STOCK_IN) {
                    History::createStockIn($data, auth()->user());
                } else {
                    History::createStockOut($data, auth()->user());
                }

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
