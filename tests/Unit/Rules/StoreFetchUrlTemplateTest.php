<?php

namespace Tests\Unit\Rules;

use App\Rules\StoreFetchUrlTemplate;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StoreFetchUrlTemplateTest extends TestCase
{
    public static function validTemplates(): array
    {
        return [
            'empty' => [null],
            'encoded placeholder' => ['http://aliexpress-api:5005/get-product?url={url}'],
            'raw placeholder' => ['https://proxy.example.com/{raw_url}'],
        ];
    }

    #[DataProvider('validTemplates')]
    public function test_valid_templates_pass(?string $template): void
    {
        $validator = Validator::make(['template' => $template], ['template' => StoreFetchUrlTemplate::rules()]);

        $this->assertTrue($validator->passes());
    }

    public static function invalidTemplates(): array
    {
        return [
            'no placeholder' => ['http://aliexpress-api:5005/get-product', 'must contain {url} or {raw_url}'],
            'other scheme' => ['file:///tmp/{url}', 'must be an http or https address'],
            'no host' => ['/get-product?url={url}', 'must be an http or https address'],
            'placeholder as the host' => ['https://{raw_url}', 'in its path or query'],
            'placeholder in the host' => ['https://{url}.example.com/get', 'in its path or query'],
            'placeholder only in the fragment' => ['https://service.example/fixed#{url}', 'in its path or query'],
        ];
    }

    #[DataProvider('invalidTemplates')]
    public function test_invalid_templates_fail(string $template, string $message): void
    {
        $validator = Validator::make(['template' => $template], ['template' => StoreFetchUrlTemplate::rules()]);

        $this->assertTrue($validator->fails());
        $this->assertStringContainsString($message, $validator->errors()->first('template'));
    }
}
