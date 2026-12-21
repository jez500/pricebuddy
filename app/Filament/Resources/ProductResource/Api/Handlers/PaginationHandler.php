<?php

namespace App\Filament\Resources\ProductResource\Api\Handlers;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Api\Transformers\ProductTransformer;
use App\Filament\Traits\ApiHelperTrait;
use App\Models\Url;
use App\Models\User;
use App\Services\ProductListSegments;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;
use Rupadana\ApiService\Http\Handlers;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;

#[Group(ProductResource::API_GROUP)]
class PaginationHandler extends Handlers
{
    use ApiHelperTrait;

    public static ?string $uri = '/';

    public static ?string $resource = ProductResource::class;

    public const int MAX_SEARCH_TERMS = 10;

    public function getAllowedFields(): array
    {
        return [
            'id',
            'title',
            'image',
            'status',
            'notify_price',
            'notify_percent',
            'ignore_price_below',
            'ignore_price_above',
            'favourite',
            'only_official',
            'weight',
            'current_price',
            'created_at',
            'updated_at',
        ];
    }

    public function getAllowedSorts(): array
    {
        return [
            'id',
            'title',
            'status',
            'notify_price',
            'favourite',
            'created_at',
            'updated_at',
        ];
    }

    public function getAllowedFilters(): array
    {
        return [
            'status',
            'favourite',
            'only_official',
            AllowedFilter::callback('url', function (Builder $query, $value): void {
                // Spatie splits filter values on its array delimiter (default ','),
                // so a value containing a comma (e.g. Amazon's sprefix=tv,aps,300)
                // arrives here as an array — nested again if sent as filter[url][]=.
                $normalized = Url::normalizeForMatch($this->filterValueToString($value));

                // An unparseable URL must match nothing rather than error. Short-circuit
                // without touching the join; stored rows hold NULL for unparseable URLs
                // so they could never match '' anyway.
                if ($normalized === '') {
                    $query->whereRaw('0 = 1');

                    return;
                }

                $query->whereHas('urls', fn (Builder $urlQuery) => $urlQuery->where('url_normalized', $normalized));
            })
                // Laravel's ConvertEmptyStringsToNull middleware turns filter[url]=
                // into a null value before Spatie sees it. AllowedFilter::filter() skips
                // invoking the callback for null values unless the filter is nullable, so
                // without this the empty-string case would silently fall through to an
                // unfiltered query instead of reaching the "0 = 1" guard above.
                ->nullable(),
            // The tabs of the products list. Uses the same cached IDs as the tabs.
            AllowedFilter::callback('segment', function (Builder $query, $value): void {
                $segment = $this->filterValueToString($value);

                if (! in_array($segment, ProductListSegments::SEGMENTS, true)) {
                    throw ValidationException::withMessages([
                        'filter.segment' => __('The segment must be one of: :segments.', ['segments' => implode(', ', ProductListSegments::SEGMENTS)]),
                    ]);
                }

                /** @var User $user */
                $user = auth()->user();

                if ($segment !== 'all') {
                    $query->whereKey((new ProductListSegments($user))->ids($segment));
                }
            })
                // An empty filter[segment]= arrives as null. Nullable, so it reaches the
                // check above and returns 422, as the docs say.
                ->nullable(),
            // Not nullable: an empty filter[search]= arrives as null and is skipped,
            // so it returns every product (unlike filter[url]).
            AllowedFilter::callback('search', function (Builder $query, $value): void {
                $terms = preg_split('/\s+/', trim($this->filterValueToString($value)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

                // Each term adds a LIKE condition, so limit how many a request can add.
                if (count($terms) > self::MAX_SEARCH_TERMS) {
                    throw ValidationException::withMessages([
                        'filter.search' => __('Search for no more than :max words.', ['max' => self::MAX_SEARCH_TERMS]),
                    ]);
                }

                // Every term must match, in any order. The terms go inside one group,
                // so they narrow the user_id scope and never widen it.
                $query->where(function (Builder $search) use ($terms): void {
                    foreach ($terms as $term) {
                        $search->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", ['%'.$this->escapeLike(mb_strtolower($term)).'%']);
                    }
                });
            }),
        ];
    }

    /**
     * Make %, _ and the escape character literal in a LIKE pattern.
     */
    protected function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    public function getAllowedIncludes(): array
    {
        return [
            'user',
            'tags',
            'urls',
        ];
    }

    /**
     * List of Products
     *
     * @return AnonymousResourceCollection
     */
    #[QueryParameter('page', description: 'Page number of the results. Defaults to the first page.', type: 'integer')]
    #[QueryParameter('per_page', description: 'Products per page, between 1 and 100. Larger values are capped at 100. Defaults to 25.', type: 'integer')]
    #[QueryParameter('filter[url]', description: 'Return products tracking this page URL. Matching is normalised: scheme, port, "www.", trailing slashes, casing and tracking parameters are ignored.', type: 'string')]
    #[QueryParameter('filter[search]', description: 'Return products whose title contains every whitespace-separated term, in any order. Matching is case-insensitive and partial. `%` and `_` are literal. An empty value returns every product. More than 10 terms is a 422.', type: 'string')]
    #[QueryParameter('filter[segment]', description: 'Return the products of one tab of the products list: `all`, `good` (good to buy), `lowest` (at the lowest price), `pricey`, `alerts` (has an alert), `attention` (needs attention) or `paused`. Another value is a 422.', type: 'string')]
    #[QueryParameter('current_url', description: 'Raw URL of the page being viewed. When supplied, each price_cache entry gains an `is_current` boolean.', type: 'string')]
    public function handler(Request $request)
    {
        $query = static::getEloquentQuery()->where('user_id', auth()->id());
        $perPage = min(max((int) $this->getPerPage(), 1), 100);

        // 'insights' is a detail-only pseudo-include; strip it so the list silently
        // ignores it rather than Spatie rejecting an unknown include.
        $includes = array_filter(explode(',', (string) $request->query('include', '')));
        $apiRequest = $request->duplicate(
            array_merge($request->query->all(), ['include' => implode(',', array_diff($includes, ['insights']))])
        );

        $query = QueryBuilder::for($query, $apiRequest)
            ->allowedFields($this->getAllowedFields())
            ->allowedSorts($this->getAllowedSorts())
            ->allowedFilters($this->getAllowedFilters())
            ->allowedIncludes($this->getAllowedIncludes())
            ->paginate($perPage)
            ->appends(request()->query());

        $transformed = ProductTransformer::collection($query);

        $currentUrl = $request->query('current_url');

        if (is_string($currentUrl)) {
            $matchingUrlIds = $this->resolveMatchingUrlIds($currentUrl, $query->getCollection()->pluck('id')->filter()->all());

            $transformed->collection->each(
                fn (ProductTransformer $transformer) => $transformer->withCurrentUrl($currentUrl, $matchingUrlIds)
            );
        }

        return $transformed;
    }

    /**
     * Resolve the url ids matching the current page across a whole page of products,
     * in one query rather than one per product.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int>
     */
    protected function resolveMatchingUrlIds(string $currentUrl, array $productIds): array
    {
        if ($productIds === [] || strlen($currentUrl) > ProductTransformer::MAX_CURRENT_URL_LENGTH) {
            return [];
        }

        $normalized = Url::normalizeForMatch($currentUrl);

        if ($normalized === '') {
            return [];
        }

        return Url::query()
            ->where('url_normalized', $normalized)
            ->whereIn('product_id', $productIds)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
