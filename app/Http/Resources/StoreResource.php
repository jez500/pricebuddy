<?php

namespace App\Http\Resources;

use App\Models\Store;
use App\Services\Helpers\CurrencyHelper;
use App\Services\Helpers\LocaleHelper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @property Store $resource
 */
class StoreResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->getKey(),
            'name' => $this->resource->name,
            'slug' => $this->resource->slug,
            'initials' => $this->resource->initials,
            'domains' => $this->resource->domains,
            // Exposed as `scrape_settings` in the API; the model attribute is `scrape_strategy`.
            // The name differs intentionally to keep the public contract stable.
            'scrape_settings' => $this->resource->scrape_strategy,
            // The proxy may carry credentials (user:password@), and this resource is
            // returned to API callers that may hold only a meta-extraction token. The
            // scraper reads the proxy from the model, so leave it out of the response.
            'settings' => is_array($this->resource->settings)
                ? Arr::except($this->resource->settings, ['proxy'])
                : $this->resource->settings,
            // Resolved accessor values, not the raw `settings.locale_settings` blob, which is
            // absent on most stores. ISO 4217 code and BCP-47 tag, so clients can format prices.
            // `?:` covers locale_settings holding an explicit null/empty value, which the
            // data_get() in the accessors returns as-is rather than falling back.
            'currency' => $this->resource->currency ?: CurrencyHelper::getCurrency(),
            'locale' => LocaleHelper::toBcp47($this->resource->locale ?: CurrencyHelper::getLocale()),
        ];
    }
}
