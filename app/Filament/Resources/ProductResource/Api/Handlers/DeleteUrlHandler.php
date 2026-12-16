<?php

namespace App\Filament\Resources\ProductResource\Api\Handlers;

use App\Filament\Resources\ProductResource;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Rupadana\ApiService\Http\Handlers;

#[Group(ProductResource::API_GROUP)]
class DeleteUrlHandler extends Handlers
{
    public static ?string $uri = '/{id}/urls/{urlId}';

    public static ?string $resource = ProductResource::class;

    public static function getMethod()
    {
        return Handlers::DELETE;
    }

    public static function getModel()
    {
        return static::$resource::getModel();
    }

    /**
     * Deleting a product's listing is an update to it, so reuse that ability rather than add a new one.
     */
    public static function getAbility(): array
    {
        return ['product:update'];
    }

    /**
     * Delete Product URL
     *
     * Removes one of the product's listings. Deleting a listing also deletes
     * every price recorded for it, and the product's price cache is refreshed
     * before the response is sent.
     *
     * @return JsonResponse
     */
    public function handler(Request $request)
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

        // The model's deleted hook removes the listing's prices and refreshes
        // the product's price cache, the same path as the web UI's delete.
        $url->delete();

        return response()->json([], 204);
    }
}
