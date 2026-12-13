<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\Product\StoreProductRequest;

class UpdateProductRequest extends StoreProductRequest
{

    public function rules(): array
    {
        $rules = parent::rules();
        return $rules;
    }
}