<?php

namespace Tests\Fakes;

use Jez500\WebScraperForLaravel\WebScraperFake;

/**
 * A fake scraper that counts its requests.
 */
class CountingWebScraper extends WebScraperFake
{
    public static int $gets = 0;

    /**
     * The body that get() loads. from() clears the body, so a page set here survives it.
     */
    public ?string $page = null;

    public function withPage(string $page): self
    {
        $this->page = $page;

        return $this;
    }

    /**
     * The browser service sets its API base URL, so the fake can stand in for it.
     */
    public function setScraperApiBaseUrl(string $scraperApiBaseUrl): self
    {
        return $this;
    }

    public function get(): self
    {
        self::$gets++;

        if ($this->page !== null) {
            $this->body = $this->page;
        }

        return $this;
    }
}
