<?php

namespace App\Http\Requests\Owner;

use Illuminate\Foundation\Http\FormRequest;

class StockOpnameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdminOrOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'unit' => ['nullable', 'string', 'max:30'],
            'actual_quantity' => ['required', 'numeric', 'min:0'],
            'notes' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'product_id.required' => 'Produk wajib dipilih.',
            'actual_quantity.required' => 'Jumlah stok fisik aktual wajib diisi.',
            'actual_quantity.min' => 'Stok fisik tidak boleh bernilai negatif.',
            'notes.required' => 'Catatan alasan penyesuaian stok opname wajib diisi.',
        ];
    }
}
