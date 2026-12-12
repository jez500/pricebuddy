<?php

namespace Tests\Unit\Models;

use App\Models\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreFetchUrlTest extends TestCase
{
    protected const string URL = 'https://shop.example.com/item/1.html?sku=2&color=red';

    public static function templates(): array
    {
        return [
            'no template' => [null, self::URL],
            'empty template' => ['  ', self::URL],
            'encoded url' => ['http://api:5005/get?url={url}', 'http://api:5005/get?url='.rawurlencode(self::URL)],
            'raw url' => ['http://api:5005/{raw_url}', 'http://api:5005/'.self::URL],
            'no placeholder' => ['http://api:5005/get', self::URL],
        ];
    }

    #[DataProvider('templates')]
    public function test_fetch_url(?string $template, string $expected): void
    {
        $store = new Store(['settings' => ['fetch_url_template' => $template]]);

        $this->assertSame($expected, $store->fetchUrl(self::URL));
    }

    public function test_fetch_url_template_attribute(): void
    {
        $store = new Store(['settings' => ['fetch_url_template' => ' http://api:5005/get?url={url} ']]);

        $this->assertSame('http://api:5005/get?url={url}', $store->fetch_url_template);
        $this->assertNull((new Store(['settings' => []]))->fetch_url_template);
    }
}
