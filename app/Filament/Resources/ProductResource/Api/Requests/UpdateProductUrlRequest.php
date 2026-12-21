<?php

namespace App\Filament\Resources\ProductResource\Api\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductUrlRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // At least one of url or price_factor must be sent.
            'url' => ['nullable', 'url', 'max:2048', 'required_without:price_factor'],
            'price_factor' => ['nullable', 'numeric', 'min:0.01', 'required_without:url'],
        ];
    }
}
