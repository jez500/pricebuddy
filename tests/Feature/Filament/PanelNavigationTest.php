<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\StoreResource;
use App\Filament\Resources\TagResource;
use Tests\TestCase;

class PanelNavigationTest extends TestCase
{
    public function test_scraping_resources_share_the_scraping_group(): void
    {
        $this->assertSame('Scraping', StoreResource::getNavigationGroup());
        $this->assertSame('Scraping', ProductSourceResource::getNavigationGroup());
    }

    public function test_shopping_resources_stay_in_the_top_group(): void
    {
        $this->assertNull(ProductResource::getNavigationGroup());
        $this->assertNull(TagResource::getNavigationGroup());
    }

    public function test_product_sources_use_a_plural_label(): void
    {
        $this->assertSame('Product sources', ProductSourceResource::getNavigationLabel());
    }
}
