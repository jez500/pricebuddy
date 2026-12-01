<?php

namespace App\Filament\Resources\ProductResource\Api\Handlers;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Api\Requests\CreateProductRequest;
use App\Filament\Resources\ProductResource\Api\Transformers\ProductTransformer;
use App\Models\Url;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Rupadana\ApiService\Http\Handlers;

#[Group(ProductResource::API_GROUP)]
class CreateHandler extends Handlers
{
    public static ?string $uri = '/';

    public static ?string $resource = ProductResource::class;

    public static function getMethod()
    {
        return Handlers::POST;
    }

    public static function getModel()
    {
        return static::$resource::getModel();
    }

    /**
     * Create Product
     *
     * @return JsonResponse
     */
    public function handler(CreateProductRequest $request)
    {
        $values = $request->validated();

        $urlModel = Url::createFromUrl(
            url: data_get($values, 'url'),
            productId: data_get($values, 'product_id'),
            userId: auth()->id(),
            createStore: data_get($values, 'create_store', false),
            variant: data_get($values, 'variant'),
        );

        if ($urlModel) {
            // A new product only. The request checks the range only against limits in the
            // same request, so it must not change the range of an existing product.
            // The range applies to the checks after this one. Notes also apply to a new product only.
            $newProductValues = Arr::only($values, ['ignore_price_below', 'ignore_price_above', 'notes']);
            if ($newProductValues !== [] && blank(data_get($values, 'product_id'))) {
                $urlModel->product->update($newProductValues);
            }

            return response()->json([
                'data' => new ProductTransformer($urlModel->product),
                'message' => 'Product created',
            ], 201);
        }

        return response()->json([
            'message' => 'Unable to create product, check the logs',
        ], 422);
    }
}
