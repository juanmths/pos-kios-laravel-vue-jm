<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class CashMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdminOrOwner() || $user->isKasir());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:in,out'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'category' => ['nullable', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Jenis mutasi kas wajib dipilih.',
            'amount.required' => 'Nominal kas wajib diisi.',
            'amount.gt' => 'Nominal kas harus lebih dari 0.',
            'description.required' => 'Keterangan kas masuk/keluar wajib diisi.',
        ];
    }
}
