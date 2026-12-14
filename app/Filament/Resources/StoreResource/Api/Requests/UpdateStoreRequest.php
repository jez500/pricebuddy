<?php

namespace App\Filament\Resources\StoreResource\Api\Requests;

use App\Enums\ScraperStrategyType;
use App\Models\Store;
use App\Rules\ScrapeStrategyValue;
use App\Services\Ai\StoreHints;
use App\Services\Helpers\ScraperServiceOptions;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateStoreRequest extends FormRequest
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
        $saved = Store::query()->find($this->route('id'));

        return array_merge([
            ...CreateStoreRequest::getVariantStrategyRules(),
            'name' => 'sometimes|string|max:255',
            'slug' => 'sometimes|string|max:255|unique:stores,slug,'.$this->route('id'),
            'initials' => 'sometimes|string|max:2',
            'domains' => 'sometimes|array',
            'domains.*.domain' => 'required_with:domains|string',
            'settings' => 'sometimes|array',
            'settings.scraper_service' => ['sometimes', 'string', Rule::in(ScraperServiceOptions::values()), ScraperServiceOptions::billedChangeRule($saved?->scraper_service)],
            'settings.scraper_service_settings' => ['nullable', 'string', $this->billedOptionsChangeRule($saved)],
            'settings.ai_hints' => 'nullable|string|max:'.StoreHints::MAX_LENGTH,
            'settings.locale_settings.locale' => 'sometimes|string',
            'settings.locale_settings.currency' => 'sometimes|string',
            'scrape_strategy' => 'sometimes|array',
            // The value rules are conditional on the type: schema_org takes no value,
            // everything else requires one. Shared with meta-extraction so a strategy that
            // tests successfully can always be saved. See ScrapeStrategyValue.
            'scrape_strategy.image.type' => 'sometimes|in:'.implode(',', ScraperStrategyType::values()),
            'scrape_strategy.image.value' => [new ScrapeStrategyValue],
            'scrape_strategy.price.type' => 'sometimes|in:'.implode(',', ScraperStrategyType::values()),
            'scrape_strategy.price.value' => [new ScrapeStrategyValue],
            'scrape_strategy.title.type' => 'sometimes|in:'.implode(',', ScraperStrategyType::values()),
            'scrape_strategy.title.value' => [new ScrapeStrategyValue],
            'notes' => 'sometimes|string',
        ], CreateStoreRequest::getPriceAdjustmentRules());
    }

    /**
     * Validation skips the rules of a null value, so an explicit null for the
     * provider options gets the billed options check here.
     *
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $attribute = 'settings.scraper_service_settings';

                if (! $this->exists($attribute) || $this->input($attribute) !== null) {
                    return;
                }

                $rule = $this->billedOptionsChangeRule(Store::query()->find($this->route('id')));
                $rule($attribute, null, fn (string $message) => $validator->errors()->add($attribute, $message));
            },
        ];
    }

    protected function billedOptionsChangeRule(?Store $saved): Closure
    {
        return ScraperServiceOptions::billedOptionsChangeRule(
            $saved?->scraper_service,
            $saved?->settings['scraper_service_settings'] ?? null,
            $this->input('settings.scraper_service', $saved?->scraper_service),
        );
    }
}
