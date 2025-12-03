<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'code' => 'required|unique:items,code,' . $this->route('item'),
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'stock_quantity' => 'required|integer|min:0',
            'min_stock' => 'required|integer|min:0',
            'unit_price' => 'required|numeric|min:0',
            'unit_type' => 'required|string|max:20',
            'purchase_price' => 'nullable|numeric|min:0',
            'selling_price' => 'nullable|numeric|min:0',
            'category_id' => 'nullable|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'location' => 'nullable|string|max:100',
            'status' => 'required|in:active,inactive,discontinued',
            'barcode' => 'nullable|string|max:50|unique:items,barcode,' . $this->route('item'),
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
            'weight' => 'nullable|numeric|min:0',
            'dimension_length' => 'nullable|numeric|min:0',
            'dimension_width' => 'nullable|numeric|min:0',
            'dimension_height' => 'nullable|numeric|min:0',
            'is_serialized' => 'boolean',
            'is_batched' => 'boolean',
            'expiry_date' => 'nullable|date',
            'specifications.*' => 'nullable|string',
        ];

        // For import/export, we might have different rules
        if ($this->is('api/*')) {
            $rules = array_merge($rules, [
                // API specific rules
            ]);
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Kode item wajib diisi',
            'code.unique' => 'Kode item sudah digunakan',
            'name.required' => 'Nama item wajib diisi',
            'stock_quantity.required' => 'Stok wajib diisi',
            'stock_quantity.min' => 'Stok tidak boleh negatif',
            'min_stock.required' => 'Stok minimal wajib diisi',
            'min_stock.min' => 'Stok minimal tidak boleh negatif',
            'unit_price.required' => 'Harga satuan wajib diisi',
            'unit_price.min' => 'Harga satuan tidak boleh negatif',
            'unit_type.required' => 'Satuan wajib diisi',
            'status.required' => 'Status wajib diisi',
            'barcode.unique' => 'Barcode sudah digunakan',
            'image.image' => 'File harus berupa gambar',
            'image.mimes' => 'Gambar harus berformat jpeg, png, jpg, atau gif',
            'image.max' => 'Ukuran gambar maksimal 2MB',
        ];
    }

    public function attributes(): array
    {
        return [
            'code' => 'Kode Item',
            'name' => 'Nama Item',
            'description' => 'Deskripsi',
            'stock_quantity' => 'Stok',
            'min_stock' => 'Stok Minimal',
            'unit_price' => 'Harga Satuan',
            'unit_type' => 'Satuan',
            'purchase_price' => 'Harga Beli',
            'selling_price' => 'Harga Jual',
            'category_id' => 'Kategori',
            'supplier_id' => 'Supplier',
            'location' => 'Lokasi',
            'status' => 'Status',
            'barcode' => 'Barcode',
            'image' => 'Gambar',
            'weight' => 'Berat',
            'dimension_length' => 'Panjang',
            'dimension_width' => 'Lebar',
            'dimension_height' => 'Tinggi',
            'is_serialized' => 'Memiliki Serial Number',
            'is_batched' => 'Memiliki Batch Number',
            'expiry_date' => 'Tanggal Kadaluarsa',
            'specifications' => 'Spesifikasi',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Validasi tambahan: stok minimal harus lebih kecil dari stok saat ini
            if ($this->stock_quantity > 0 && $this->min_stock > $this->stock_quantity) {
                $validator->errors()->add(
                    'min_stock',
                    'Stok minimal tidak boleh lebih besar dari stok saat ini'
                );
            }

            // Validasi tambahan: harga jual harus lebih besar dari harga beli jika keduanya diisi
            if (
                $this->purchase_price && $this->selling_price &&
                $this->selling_price < $this->purchase_price
            ) {
                $validator->errors()->add(
                    'selling_price',
                    'Harga jual harus lebih besar atau sama dengan harga beli'
                );
            }
        });
    }
}
