<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\History;

class HistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'item_id' => 'required|exists:items,id',
            'type' => 'required|in:' . implode(',', [
                History::TYPE_STOCK_IN,
                History::TYPE_STOCK_OUT,
                History::TYPE_ADJUSTMENT,
                History::TYPE_TRANSFER,
                History::TYPE_RETURN,
                History::TYPE_DAMAGE,
                History::TYPE_EXPIRED,
                History::TYPE_AUDIT,
                History::TYPE_INITIAL,
                History::TYPE_CORRECTION,
            ]),
            'quantity' => 'required_if:type,stock_in,stock_out|integer|min:1',
            'quantity_after' => 'required_if:type,adjustment|integer|min:0',
            'unit_price' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:1000',
            'effective_date' => 'nullable|date',
            'document_number' => 'nullable|string|max:100',
            'document_reference' => 'nullable|string|max:100',
            'source_location_id' => 'nullable|exists:locations,id',
            'destination_location_id' => 'nullable|exists:locations,id',
        ];

        return $rules;
    }

    public function messages(): array
    {
        return [
            'item_id.required' => 'Item wajib dipilih',
            'item_id.exists' => 'Item tidak ditemukan',
            'type.required' => 'Jenis transaksi wajib dipilih',
            'type.in' => 'Jenis transaksi tidak valid',
            'quantity.required_if' => 'Jumlah wajib diisi',
            'quantity.min' => 'Jumlah minimal 1',
            'quantity_after.required_if' => 'Jumlah setelah penyesuaian wajib diisi',
            'quantity_after.min' => 'Jumlah minimal 0',
            'unit_price.min' => 'Harga satuan tidak boleh negatif',
        ];
    }

    public function attributes(): array
    {
        return [
            'item_id' => 'Item',
            'type' => 'Jenis Transaksi',
            'quantity' => 'Jumlah',
            'quantity_after' => 'Jumlah Setelah Penyesuaian',
            'unit_price' => 'Harga Satuan',
            'notes' => 'Catatan',
            'effective_date' => 'Tanggal Efektif',
            'document_number' => 'Nomor Dokumen',
            'document_reference' => 'Referensi Dokumen',
            'source_location_id' => 'Lokasi Sumber',
            'destination_location_id' => 'Lokasi Tujuan',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // For stock out, check if item has enough stock
            if ($this->type === History::TYPE_STOCK_OUT) {
                $item = \App\Models\Item::find($this->item_id);
                if ($item && $item->stock_quantity < $this->quantity) {
                    $validator->errors()->add(
                        'quantity',
                        'Stok tidak mencukupi. Stok tersedia: ' . $item->stock_quantity
                    );
                }
            }

            // For adjustment, check if quantity_after is logical
            if ($this->type === History::TYPE_ADJUSTMENT && $this->quantity_after < 0) {
                $validator->errors()->add(
                    'quantity_after',
                    'Jumlah setelah penyesuaian tidak boleh negatif'
                );
            }
        });
    }
}
