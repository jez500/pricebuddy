<?php

namespace Tests\Feature;

use App\Enums\Statuses;
use App\Enums\StockStatus;
use App\Filament\Resources\LogMessageResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use Tests\TestCase;

class ArabicTranslationTest extends TestCase
{
    public function test_app_strings_are_translated(): void
    {
        $this->assertSame('حفظ', __('Save', [], 'ar'));
    }

    /**
     * Arabic has six plural forms: zero, one, two, few (3-10), many (11-99)
     * and other (100+). Every plural string in ar.json gives all six.
     */
    public function test_plural_strings_use_the_arabic_plural_forms(): void
    {
        $key = ':count listing|:count listings';

        $this->assertSame('لا عروض', trans_choice($key, 0, [], 'ar'));
        $this->assertSame('عرض واحد', trans_choice($key, 1, [], 'ar'));
        $this->assertSame('عرضان', trans_choice($key, 2, [], 'ar'));
        $this->assertSame('3 عروض', trans_choice($key, 3, [], 'ar'));
        $this->assertSame('11 عرضًا', trans_choice($key, 11, [], 'ar'));
        $this->assertSame('100 عرض', trans_choice($key, 100, [], 'ar'));
    }

    public function test_every_plural_string_has_six_forms(): void
    {
        $english = json_decode(file_get_contents(lang_path('it.json')), true);
        $arabic = json_decode(file_get_contents(lang_path('ar.json')), true);

        foreach (array_keys($english) as $key) {
            if (! str_contains($key, ':count') || substr_count($key, '|') !== 1) {
                continue;
            }

            $this->assertCount(6, explode('|', $arabic[$key]), $key);
        }
    }

    public function test_filament_strings_use_the_bundled_arabic_translation(): void
    {
        $this->assertSame('rtl', __('filament-panels::layout.direction', [], 'ar'));
    }

    /**
     * Filament builds these labels from the model name. The plural comes from
     * the English label, so the translated label gets no English plural ending.
     */
    public function test_resource_labels_are_translated(): void
    {
        $this->assertSame('product', ProductResource::getModelLabel());

        app()->setLocale('ar');

        $this->assertSame('منتج', ProductResource::getModelLabel());
        $this->assertSame('منتجات', ProductResource::getPluralModelLabel());
        $this->assertSame('رسائل السجل', LogMessageResource::getNavigationLabel());
        $this->assertSame('مصادر المنتجات', ProductSourceResource::getNavigationLabel());
        $this->assertSame('الجلب', StoreResource::getNavigationGroup());
    }

    public function test_enum_labels_are_translated(): void
    {
        $this->assertSame('Out of stock', StockStatus::OutOfStock->getLabel());

        app()->setLocale('ar');

        $this->assertSame('نافد المخزون', StockStatus::OutOfStock->getLabel());
        $this->assertSame('منشور', Statuses::Published->getLabel());
    }

    public function test_every_italian_key_exists_in_arabic(): void
    {
        $italian = json_decode(file_get_contents(lang_path('it.json')), true);
        $arabic = json_decode(file_get_contents(lang_path('ar.json')), true);

        $this->assertSame([], array_values(array_diff(array_keys($italian), array_keys($arabic))));
    }
}
