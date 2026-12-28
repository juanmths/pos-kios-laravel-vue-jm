<?php

namespace App\Http\Requests\Owner;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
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
        /** @var Product $product */
        $product = $this->route('product');
        $productUnitIds = $product->units()->pluck('id')->all();

        $rules = [
            'name' => ['required', 'string', 'max:150'],
            'sku' => ['required', 'string', 'max:50', Rule::unique('products', 'sku')->ignore($product->id)],
            'barcode' => ['nullable', 'string', 'max:64', Rule::unique('products', 'barcode')->ignore($product->id)],
            'category_id' => ['nullable', 'exists:categories,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'base_unit' => ['required', 'string', 'max:30'],
            'min_stock' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'retail_price' => ['required', 'numeric', 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'wholesale_min_qty' => ['nullable', 'numeric', 'gt:0', 'required_with:wholesale_price'],
            'is_active' => ['boolean'],
            'units' => ['nullable', 'array'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.unit_name' => ['required', 'string', 'max:30'],
            'units.*.conversion_factor' => ['required', 'numeric', 'gt:0'],
            'units.*.barcode' => ['nullable', 'string', 'max:64', 'distinct'],
            'units.*.cost_price' => ['required', 'numeric', 'min:0'],
            'units.*.retail_price' => ['required', 'numeric', 'min:0'],
            'units.*.wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'units.*.wholesale_min_qty' => ['nullable', 'numeric', 'gt:0', 'required_with:units.*.wholesale_price'],
        ];

        $units = $this->input('units', []);

        if (is_array($units)) {
            foreach ($units as $index => $unit) {
                $unitId = isset($unit['id']) ? (int) $unit['id'] : null;
                $barcodeRule = Rule::unique('product_units', 'barcode');

                if ($unitId && in_array($unitId, $productUnitIds, true)) {
                    $barcodeRule = $barcodeRule->ignore($unitId);
                }

                $rules["units.{$index}.barcode"][] = $barcodeRule;
            }
        }

        return $rules;
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $baseUnit = Str::lower(trim((string) $this->input('base_unit', '')));
                $seen = [$baseUnit => true];
                $units = $this->input('units', []);

                if (! is_array($units)) {
                    return;
                }

                foreach ($units as $index => $unit) {
                    $name = Str::lower(trim((string) ($unit['unit_name'] ?? '')));

                    if ($name === '') {
                        continue;
                    }

                    if ($name === $baseUnit) {
                        $validator->errors()->add(
                            "units.{$index}.unit_name",
                            'Nama satuan konversi tidak boleh sama dengan satuan dasar.'
                        );
                    } elseif (isset($seen[$name])) {
                        $validator->errors()->add(
                            "units.{$index}.unit_name",
                            'Nama satuan konversi tidak boleh duplikat.'
                        );
                    }

                    $seen[$name] = true;
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama produk wajib diisi.',
            'sku.required' => 'SKU produk wajib diisi.',
            'sku.unique' => 'SKU sudah digunakan produk lain.',
            'barcode.unique' => 'Barcode sudah digunakan produk lain.',
            'base_unit.required' => 'Satuan dasar wajib diisi.',
            'wholesale_min_qty.required_with' => 'Minimal qty grosir wajib diisi jika harga grosir diisi.',
            'units.*.unit_name.required' => 'Nama satuan konversi wajib diisi.',
            'units.*.conversion_factor.gt' => 'Rasio konversi harus lebih dari 0.',
            'units.*.barcode.unique' => 'Barcode satuan sudah digunakan.',
            'units.*.wholesale_min_qty.required_with' => 'Minimal qty grosir wajib diisi jika harga grosir diisi.',
        ];
    }
}
