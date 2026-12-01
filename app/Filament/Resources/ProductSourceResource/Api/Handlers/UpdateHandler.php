<?php

namespace App\Filament\Resources\ProductSourceResource\Api\Handlers;

use App\Filament\Resources\ProductSourceResource;
use App\Filament\Resources\ProductSourceResource\Api\Requests\UpdateProductSourceRequest;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;
use Rupadana\ApiService\Http\Handlers;

#[Group('ProductSource')]
class UpdateHandler extends Handlers
{
    public static ?string $uri = '/{id}';

    public static ?string $resource = ProductSourceResource::class;

    public static function getMethod()
    {
        return Handlers::PUT;
    }

    public static function getModel()
    {
        return static::$resource::getModel();
    }

    /**
     * Update Product Source
     *
     * `extraction_strategy` is merged into the stored strategy: send only the slots and keys
     * to change. A null value clears `prepend`, `append` or `url_decode`. Other keys, such as
     * `type` and `value`, do not accept null.
     *
     * @return JsonResponse
     */
    public function handler(UpdateProductSourceRequest $request)
    {
        $id = $request->route('id');

        $model = static::getModel()::where('id', $id)->where('user_id', auth()->id())->first();

        if (! $model) {
            return static::sendNotFoundResponse();
        }

        $values = $request->validated();
        unset($values['user_id']);

        // Merge the sent slots and keys into the stored strategy, so a partial
        // update keeps what it does not send. A null value clears a nullable key.
        if (is_array($values['extraction_strategy'] ?? null)) {
            $values['extraction_strategy'] = array_replace_recursive((array) $model->extraction_strategy, $values['extraction_strategy']);
        }

        $model->fill($values);
        $model->save();

        return static::sendSuccessResponse($model, 'Successfully updated product source');
    }
}
