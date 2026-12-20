<?php

namespace App\Filament\Resources\ProductResource\Api\Handlers;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Api\Requests\UpdateProductUrlRequest;
use App\Http\Resources\UrlResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Rupadana\ApiService\Http\Handlers;

#[Group(ProductResource::API_GROUP)]
class UpdateUrlHandler extends Handlers
{
    public static ?string $uri = '/{id}/urls/{urlId}';

    public static ?string $resource = ProductResource::class;

    public static function getMethod()
    {
        return Handlers::PUT;
    }

    public static function getModel()
    {
        return static::$resource::getModel();
    }

    /**
     * Editing a product's listing is an update to it, so reuse that ability rather than add a new one.
     */
    public static function getAbility(): array
    {
        return ['product:update'];
    }

    /**
     * Edit Product URL
     *
     * Updates one of the product's listings. Send `url` to point the listing at a new
     * page, or `price_factor` to change the multiplier its prices are scaled by; at
     * least one of the two is required.
     *
     * The update is synchronous: a changed `url` scrapes the new page before the
     * response is sent, which can take up to 30 seconds. The scrape and the factor
     * update run in one transaction, so a failed URL change saves nothing — a page
     * that cannot be resolved, or whose page no longer lists the stored variant,
     * returns a 422 on `url` and leaves the listing exactly as it was. A sent
     * `price_factor` recalculates the listing's stored prices before the response.
     *
     * @return JsonResponse
     */
    public function handler(UpdateProductUrlRequest $request)
    {
        $id = $request->route('id');

        $model = static::getModel()::where('id', $id)->where('user_id', auth()->id())->first();

        if (! $model) {
            return static::sendNotFoundResponse();
        }

        $url = $model->urls()->whereKey((int) $request->route('urlId'))->first();

        if (! $url) {
            return static::sendNotFoundResponse();
        }

        $newUrl = $request->validated('url');
        $priceFactor = $request->validated('price_factor');

        // Validate/apply the URL change first so a failed change leaves nothing
        // persisted before price_factor, as the web UI's edit does.
        $url = DB::transaction(function () use ($url, $newUrl, $priceFactor) {
            if ($newUrl !== null && trim($newUrl) !== $url->url) {
                if (! $url->changeUrl($newUrl)) {
                    $url->refresh();

                    throw ValidationException::withMessages([
                        'url' => __('Unable to resolve a store or price for this URL'),
                    ]);
                }
            }

            if ($priceFactor !== null) {
                $url->syncStoredPricesForCurrentFactor((float) $priceFactor);
            }

            return $url->refresh();
        });

        return static::sendSuccessResponse(new UrlResource($url), 'Successfully Update Resource');
    }
}
