<?php

namespace App\Filament\Resources\ProductSourceResource\Api\Requests;

use App\Enums\ProductSourceStatus;
use App\Enums\ProductSourceType;
use App\Enums\ScraperService;
use App\Rules\ContainsSearchTermPlaceholder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateProductSourceRequest extends FormRequest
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
            'name' => 'required|string|max:255',
            'search_url' => ['required', 'url', new ContainsSearchTermPlaceholder],
            'type' => 'required|in:'.implode(',', array_column(ProductSourceType::cases(), 'value')),
            'store_id' => 'nullable|exists:stores,id',
            'extraction_strategy' => 'required|array',
            'extraction_strategy.list_container' => 'required|array',
            'extraction_strategy.list_container.type' => 'required|string',
            'extraction_strategy.list_container.value' => 'required|string',
            'extraction_strategy.product_title' => 'required|array',
            'extraction_strategy.product_title.type' => 'required|string',
            'extraction_strategy.product_title.value' => 'required|string',
            'extraction_strategy.product_url' => 'required|array',
            'extraction_strategy.product_url.type' => 'required|string',
            'extraction_strategy.product_url.value' => 'required|string',
            'extraction_strategy.product_title.prepend' => 'nullable|string',
            'extraction_strategy.product_title.append' => 'nullable|string',
            'extraction_strategy.product_url.prepend' => 'nullable|string',
            'extraction_strategy.product_url.append' => 'nullable|string',
            'extraction_strategy.product_url.url_decode' => 'nullable|boolean',
            'settings' => 'nullable|array',
            'settings.scraper_service' => 'sometimes|nullable|in:'.implode(',', ScraperService::values()),
            'status' => 'sometimes|in:'.implode(',', array_column(ProductSourceStatus::cases(), 'value')),
            'notes' => 'nullable|string',
        ];
    }
}
