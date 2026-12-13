<?php

namespace App\Http\Requests;

use App\Enums\ScraperService;
use App\Enums\ScraperStrategyType;
use App\Models\Store;
use App\Rules\ConfiguredProxyUrl;
use App\Rules\ProxyUrl;
use App\Rules\PublicHttpUrl;
use App\Rules\ScrapeStrategyValue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Uri;
use Throwable;

class MetaExtractionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'url' => ['required', 'string', new PublicHttpUrl],
            // Opt in to AI healing. Off by default: healing is slow and may propose a
            // different strategy than the one being tested, so a caller has to ask for it
            // and be prepared to wait (up to the published extraction budget).
            'heal' => ['sometimes', 'boolean'],
            'store' => ['sometimes', 'array'],
            'store.name' => ['sometimes', 'string', 'max:255'],
            'store.domains' => ['sometimes', 'array'],
            'store.domains.*.domain' => ['required_with:store.domains', 'string'],
            'store.settings' => ['sometimes', 'array'],
            'store.settings.scraper_service' => ['sometimes', 'in:'.implode(',', ScraperService::values())],
            'store.settings.scraper_service_settings' => ['nullable', 'string'],
            // A caller may reuse the proxy an operator configured for the store,
            // but cannot introduce one: a per-request proxy would let an API token
            // make the server connect to an arbitrary (for example loopback) host.
            'store.settings.proxy' => [
                'nullable',
                'string',
                new ProxyUrl,
                new ConfiguredProxyUrl($this->filled('store.settings.proxy') ? $this->configuredStoreProxy() : null),
            ],
            'store.settings.locale_settings.locale' => ['sometimes', 'string'],
            'store.settings.locale_settings.currency' => ['sometimes', 'string'],
            'store.settings.cookies' => ['nullable', 'string'],
            'store.scrape_strategy' => ['sometimes', 'array'],
            'store.scrape_strategy.title' => ['sometimes', 'array'],
            'store.scrape_strategy.title.type' => ['sometimes', 'in:'.implode(',', ScraperStrategyType::values())],
            'store.scrape_strategy.title.value' => $this->scrapeStrategyValueRules(),
            'store.scrape_strategy.title.prepend' => ['nullable', 'string'],
            'store.scrape_strategy.title.append' => ['nullable', 'string'],
            'store.scrape_strategy.price' => ['sometimes', 'array'],
            'store.scrape_strategy.price.type' => ['sometimes', 'in:'.implode(',', ScraperStrategyType::values())],
            'store.scrape_strategy.price.value' => $this->scrapeStrategyValueRules(),
            'store.scrape_strategy.price.prepend' => ['nullable', 'string'],
            'store.scrape_strategy.price.append' => ['nullable', 'string'],
            'store.scrape_strategy.image' => ['sometimes', 'array'],
            'store.scrape_strategy.image.type' => ['sometimes', 'in:'.implode(',', ScraperStrategyType::values())],
            'store.scrape_strategy.image.value' => $this->scrapeStrategyValueRules(),
            'store.scrape_strategy.image.prepend' => ['nullable', 'string'],
            'store.scrape_strategy.image.append' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<int, mixed>
     */
    protected function scrapeStrategyValueRules(): array
    {
        return [new ScrapeStrategyValue];
    }

    /**
     * The proxy an operator has configured for the store that owns the URL, if
     * any. This is the only proxy a meta-extraction caller may override with.
     */
    protected function configuredStoreProxy(): ?string
    {
        $url = $this->input('url');

        if (! is_string($url)) {
            return null;
        }

        // Same conversion as the extraction itself (MetaExtractionService::resolveStore):
        // Uri normalises an internationalised hostname to its ASCII form, which is how
        // the store domain is stored. A malformed URL is rejected by the url rule.
        try {
            $host = Uri::of($url)->host();
        } catch (Throwable) {
            return null;
        }

        if (! is_string($host) || $host === '') {
            return null;
        }

        return Store::query()->domainFilter($host)->oldest()->first()?->proxy;
    }
}
