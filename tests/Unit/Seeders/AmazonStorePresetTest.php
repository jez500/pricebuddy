<?php

namespace Tests\Unit\Seeders;

use Database\Seeders\StoreSeeder;
use Tests\TestCase;

/**
 * The Amazon presets read the product image from the image JSON on the page.
 */
class AmazonStorePresetTest extends TestCase
{
    /**
     * Amazon sets "hiRes" to null when the pictures are below its zoom size.
     * "large" is always set, so the preset must find the image (issue #282).
     */
    public function test_amazon_presets_find_the_image_when_hi_res_is_null(): void
    {
        $html = '<script>var data = {"colorImages":{"initial":[{"hiRes":null,"thumb":"https://m.media-amazon.com/images/I/thumb.jpg",'
            .'"large":"https://m.media-amazon.com/images/I/large.jpg","main":{}}]}};</script>';

        foreach ($this->amazonImageRegexes() as $name => $regex) {
            preg_match($regex, $html, $matches);

            $this->assertSame('https://m.media-amazon.com/images/I/large.jpg', $matches[1] ?? null, $name);
        }
    }

    public function test_amazon_presets_find_the_image_when_hi_res_is_set(): void
    {
        $html = '<script>var data = {"colorImages":{"initial":[{"hiRes":"https://m.media-amazon.com/images/I/hires.jpg",'
            .'"thumb":"https://m.media-amazon.com/images/I/thumb.jpg","large":"https://m.media-amazon.com/images/I/large.jpg"}]}};</script>';

        foreach ($this->amazonImageRegexes() as $name => $regex) {
            preg_match($regex, $html, $matches);

            $this->assertStringStartsWith('https://m.media-amazon.com/images/I/', $matches[1] ?? '', $name);
        }
    }

    /**
     * @return array<string, string>
     */
    protected function amazonImageRegexes(): array
    {
        $regexes = [];

        foreach (StoreSeeder::getAllCountries() as $country) {
            foreach (StoreSeeder::getStoreData($country) as $store) {
                if (str_starts_with((string) ($store['slug'] ?? ''), 'amazon')) {
                    $regexes[$store['name']] = data_get($store, 'scrape_strategy.image.value');
                }
            }
        }

        $this->assertNotEmpty($regexes);

        return $regexes;
    }
}
