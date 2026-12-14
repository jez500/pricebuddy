<?php

namespace App\Filament\Resources\ProductSourceResource\Api\Requests;

use App\Enums\ProductSourceStatus;
use App\Enums\ProductSourceType;
use App\Enums\ScraperService;
use App\Rules\ContainsSearchTermPlaceholder;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductSourceRequest extends FormRequest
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
            'name' => 'sometimes|string|max:255',
            'search_url' => ['sometimes', 'url', new ContainsSearchTermPlaceholder],
            'type' => 'sometimes|in:'.implode(',', array_column(ProductSourceType::cases(), 'value')),
            'store_id' => 'nullable|exists:stores,id',
            'extraction_strategy' => 'sometimes|array',
            'extraction_strategy.list_container' => 'sometimes|array',
            'extraction_strategy.list_container.type' => 'sometimes|string',
            'extraction_strategy.list_container.value' => 'sometimes|string',
            'extraction_strategy.product_title' => 'sometimes|array',
            'extraction_strategy.product_title.type' => 'sometimes|string',
            'extraction_strategy.product_title.value' => 'sometimes|string',
            'extraction_strategy.product_url' => 'sometimes|array',
            'extraction_strategy.product_url.type' => 'sometimes|string',
            'extraction_strategy.product_url.value' => 'sometimes|string',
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
