<?php

namespace Tests\Feature;

use App\Enums\Statuses;
use App\Enums\StockStatus;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use Tests\TestCase;

class KoreanTranslationTest extends TestCase
{
    public function test_app_strings_are_translated(): void
    {
        $this->assertSame('저장', __('Save', [], 'ko'));
        $this->assertSame('태그 추가', __('Add tag', [], 'ko'));
    }

    /**
     * Korean has one plural form, so each plural key has a single translation.
     */
    public function test_plural_strings_use_one_form(): void
    {
        $this->assertSame('판매처 1곳', trans_choice(':count listing|:count listings', 1, [], 'ko'));
        $this->assertSame('판매처 3곳', trans_choice(':count listing|:count listings', 3, [], 'ko'));
        $this->assertSame('7일', trans_choice(':count day|:count days', 7, [], 'ko'));
    }

    public function test_resource_labels_are_translated(): void
    {
        app()->setLocale('ko');

        $this->assertSame('상품', ProductResource::getModelLabel());
        $this->assertSame('상품', ProductResource::getPluralModelLabel());
        $this->assertSame('로그 메시지', LogMessageResource::getNavigationLabel());
        $this->assertSame('상품 소스', ProductSourceResource::getNavigationLabel());
        $this->assertSame('수집', StoreResource::getNavigationGroup());
    }

    public function test_enum_labels_are_translated(): void
    {
        app()->setLocale('ko');

        $this->assertSame('품절', StockStatus::OutOfStock->getLabel());
        $this->assertSame('게시됨', Statuses::Published->getLabel());
    }

    public function test_every_german_key_exists_in_korean(): void
    {
        $german = json_decode(file_get_contents(lang_path('de.json')), true);
        $korean = json_decode(file_get_contents(lang_path('ko.json')), true);

        $this->assertSame([], array_values(array_diff(array_keys($german), array_keys($korean))));
    }
}
