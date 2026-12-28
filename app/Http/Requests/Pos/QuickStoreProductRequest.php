<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class QuickStoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAddProducts() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'sku' => ['nullable', 'string', 'max:50', 'unique:products,sku'],
            'barcode' => ['nullable', 'string', 'max:64', 'unique:products,barcode', 'unique:product_units,barcode'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'base_unit' => ['required', 'string', 'max:30'],
            'initial_stock' => ['nullable', 'numeric', 'min:0'],
            'min_stock' => ['nullable', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'retail_price' => ['required', 'numeric', 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'wholesale_min_qty' => ['nullable', 'numeric', 'gt:0', 'required_with:wholesale_price'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama produk wajib diisi.',
            'sku.unique' => 'SKU sudah digunakan produk lain.',
            'barcode.unique' => 'Barcode sudah digunakan produk lain.',
            'base_unit.required' => 'Satuan dasar wajib diisi.',
            'retail_price.required' => 'Harga eceran wajib diisi.',
            'retail_price.min' => 'Harga eceran tidak boleh negatif.',
            'cost_price.min' => 'Harga modal (HPP) tidak boleh negatif.',
            'initial_stock.min' => 'Stok awal tidak boleh negatif.',
            'min_stock.min' => 'Batas minimum stok tidak boleh negatif.',
            'wholesale_min_qty.required_with' => 'Minimal qty grosir wajib diisi jika harga grosir diisi.',
            'wholesale_min_qty.gt' => 'Minimal qty grosir harus lebih dari 0.',
        ];
    }
}
