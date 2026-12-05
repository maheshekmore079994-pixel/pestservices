<?php

namespace App\Http\Requests\Inventory;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends StoreProductRequest
{
    protected function permission(): string
    {
        return 'inventory.products.update';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $rules = parent::rules();
        $productId = (string) $this->route('product');
        $rules['sku'] = ['required', 'string', 'max:64', Rule::unique('products')->where('organization_id', $this->organizationId())->ignore($productId)];

        return $rules;
    }
}
