<?php

namespace App\Filament\Resources\ProductResource\Actions;

use App\Actions\CreateProductAction;
use App\Enums\Icons;
use App\Models\Product;
use App\Models\Url;
use App\Models\UrlResearch;
use App\Services\ScrapeUrl;
use Exception;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\CanCustomizeProcess;
use Illuminate\Database\Eloquent\Collection;

class AddSearchResultUrlBulkAction extends BulkAction
{
    use CanCustomizeProcess;

    protected ?Product $product = null;

    protected ?string $searchQuery = null;

    public static function getDefaultName(): ?string
    {
        return 'add_urls';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('New product with selected urls'));

        $this->icon(Icons::Add->value);

        $this->color('primary');

        $this->action(function (): void {
            $searchQuery = $this->searchQuery;
            $product = $this->product;

            $this->process(static function (Collection $records) use ($searchQuery, &$product): void {
                $image = null;

                if ($records->isEmpty()) {
                    return;
                }

                if (! $product) {
                    try {
                        /** @var Product $product */
                        $product = call_user_func(new CreateProductAction, [
                            'title' => self::productTitle($records, $searchQuery),
                        ]);
                    } catch (Exception $e) {
                        logger()->error('Failed to create product from search: '.$e->getMessage(), [
                            'search_query' => $searchQuery,
                        ]);

                        return;
                    }
                }

                /** @pun-ignore-next-line analyse/types/argument */
                $records->each(function (UrlResearch $result) use ($product, &$image): void {
                    try {
                        // Create url and pass the product id and user id.
                        $url = Url::createFromUrl($result->url, $product->getKey(), auth()->id(), true);

                        if ($url) {
                            // Set the product image to the first url that has an image.
                            $resultImage = data_get($result->toArray(), 'image');
                            if (! empty($resultImage) && empty($image)) {
                                $image = $resultImage;
                            }
                        }
                    } catch (Exception $e) {
                        logger()->warning('Failed to create URL: '.$e->getMessage(), [
                            'url' => $result->url,
                            'product_id' => $product->getKey(),
                        ]);
                    }
                });

                if ($image && empty($product->image)) {
                    $product->update(['image' => $image]);
                }
            });

            if ($product) {
                $this->redirect($product->view_url);
            }

            $this->success();
        });

        $this->deselectRecordsAfterCompletion();
    }

    /**
     * The title for a product made from the selected results: the first result's title,
     * as it is (the product's title setter decodes and cleans it once). The search query
     * is used when that title is one CreateProductAction would refuse, eg blank or "0".
     *
     * @param  Collection<int, UrlResearch>  $records
     */
    public static function productTitle(Collection $records, ?string $searchQuery): ?string
    {
        /** @var ?UrlResearch $first */
        $first = $records->first();
        $title = $first?->getAttribute('title');

        return is_string($title) && ! empty(trim($title)) && ! empty(ScrapeUrl::preSaveCleanTitle($title))
            ? $title
            : $searchQuery;
    }

    public function withSearchQuery(?string $searchQuery): self
    {
        $this->searchQuery = $searchQuery;

        return $this;
    }

    public function withProduct(?Product $product): self
    {
        $this->product = $product;

        if ($product) {
            $this->label(__('Add selected urls to this product'));
        }

        return $this;
    }
}
