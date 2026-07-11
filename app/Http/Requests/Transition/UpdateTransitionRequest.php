<?php

namespace App\Http\Requests\Transition;

use App\Http\Requests\Transition\StoreTransitionRequest;
use App\Traits\ResolvesAttributesFromSchema;

class UpdateTransitionRequest extends StoreTransitionRequest
{
    use ResolvesAttributesFromSchema;

    public function rules(): array
    {
        $rules = parent::rules();
        return $rules;
    }
}