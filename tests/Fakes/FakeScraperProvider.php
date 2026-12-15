<?php

namespace Tests\Fakes;

use App\Enums\ScraperProviderKind;
use App\Services\Scrapers\Providers\AbstractScraperProvider;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperInterface;

class FakeScraperProvider extends AbstractScraperProvider
{
    public bool $billed = true;

    public bool $html = true;

    public bool $supports = true;

    public ?WebScraperInterface $scraper = null;

    public ?int $timeout = null;

    /** @var array<int, string> */
    public array $optionKeys = [];

    public function typeKey(): string
    {
        return 'fake_provider';
    }

    public function typeLabel(): string
    {
        return 'Fake provider';
    }

    public function description(): string
    {
        return 'A fake scraper provider for tests';
    }

    protected function kind(): ScraperProviderKind
    {
        return ScraperProviderKind::FetchApi;
    }

    protected function monogram(): string
    {
        return 'FK';
    }

    protected function colour(): string
    {
        return '#000000';
    }

    public function settingsFields(): array
    {
        return [];
    }

    public function storeOptionKeys(): array
    {
        return $this->optionKeys;
    }

    public function supportsUrl(string $url): bool
    {
        return $this->supports;
    }

    public function isBilled(): bool
    {
        return $this->billed;
    }

    public function returnsHtml(): bool
    {
        return $this->html;
    }

    public function requestTimeout(): ?int
    {
        return $this->timeout;
    }

    public function makeScraper(): WebScraperInterface
    {
        return $this->scraper ??= WebScraper::make('fake');
    }
}
