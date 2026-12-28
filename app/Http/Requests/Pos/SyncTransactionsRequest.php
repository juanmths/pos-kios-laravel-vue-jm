<?php

namespace App\Http\Requests\Pos;

use Illuminate\Foundation\Http\FormRequest;

class SyncTransactionsRequest extends FormRequest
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
            'transactions' => ['required', 'array', 'min:1', 'max:50'],
            'transactions.*.client_uuid' => ['required', 'string', 'max:64'],
            'transactions.*.payment_method' => ['required', 'in:tunai,qris,transfer,kasbon'],
            'transactions.*.customer_id' => ['nullable', 'exists:customers,id', 'required_if:transactions.*.payment_method,kasbon'],
            'transactions.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'transactions.*.paid_amount' => ['nullable', 'numeric', 'min:0'],
            'transactions.*.notes' => ['nullable', 'string', 'max:255'],
            'transactions.*.transacted_at' => ['nullable', 'date'],
            'transactions.*.items' => ['required', 'array', 'min:1'],
            'transactions.*.items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'transactions.*.items.*.unit' => ['nullable', 'string', 'max:30'],
            'transactions.*.items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'transactions.*.items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'transactions.required' => 'Daftar transaksi sinkronisasi tidak boleh kosong.',
            'transactions.*.client_uuid.required' => 'Identitas unik transaksi (client_uuid) wajib ada.',
            'transactions.*.payment_method.in' => 'Metode pembayaran tidak valid.',
            'transactions.*.customer_id.required_if' => 'Transaksi kasbon wajib memilih pelanggan.',
            'transactions.*.items.required' => 'Item transaksi wajib ada.',
        ];
    }
}
