<?php

namespace App\Services\AliExpress;

use App\Services\Helpers\IntegrationHelper;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Uri;
use RuntimeException;

/**
 * Reads AliExpress products through the AliExpress Open Platform affiliate API
 * (aliexpress.affiliate.productdetail.get), with the install's own app key,
 * app secret and tracking id. AliExpress pages block scrapers, the API does not.
 */
class AliExpressApi
{
    public const string ENDPOINT = 'https://api-sg.aliexpress.com/sync';

    public const string METHOD = 'aliexpress.affiliate.productdetail.get';

    /**
     * The API refuses calls closer than about a second apart (ApiCallLimit).
     */
    public const float MIN_SECONDS_BETWEEN_CALLS = 1.1;

    protected const string LAST_CALL_CACHE_KEY = 'aliexpress_api_last_call';

    /**
     * The lock that lets one call through at a time, across queue workers.
     */
    public const string LOCK_NAME = 'aliexpress_api_call';

    /**
     * The least time left that still sends a call, see inTurn().
     */
    public const float MIN_SECONDS_FOR_A_CALL = 0.01;

    public function __construct(
        protected string $appKey,
        protected string $appSecret,
        protected string $trackingId,
        protected ?string $country = null,
        protected string $language = 'EN',
        protected int $timeout = 30,
    ) {}

    /**
     * The client from the AliExpress integration settings, or null when it is off
     * or incomplete.
     */
    public static function fromSettings(): ?self
    {
        if (! IntegrationHelper::isAliExpressEnabled()) {
            return null;
        }

        $settings = IntegrationHelper::getAliExpressSettings();
        $secret = self::decrypt((string) data_get($settings, 'app_secret'));

        if (blank($secret)) {
            return null;
        }

        return new self(
            appKey: trim((string) data_get($settings, 'app_key')),
            appSecret: $secret,
            trackingId: trim((string) data_get($settings, 'tracking_id')),
            country: filled(data_get($settings, 'country')) ? strtoupper(trim((string) data_get($settings, 'country'))) : null,
            language: strtoupper(trim((string) (data_get($settings, 'language') ?: 'EN'))),
        );
    }

    /**
     * The app secret is stored encrypted. A value that does not decrypt is taken as
     * it is, so a secret set before encryption still works.
     */
    protected static function decrypt(string $value): ?string
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }

    /**
     * Whether the URL is an AliExpress product page, on any AliExpress domain.
     */
    public static function isProductUrl(string $url): bool
    {
        $host = strtolower((string) Uri::of($url)->host());

        return (bool) preg_match('/(^|\.)aliexpress\.(com|us|ru)$/', $host)
            && self::productId($url) !== null;
    }

    /**
     * The product id in an AliExpress URL, eg 1005003378019857 in
     * https://it.aliexpress.com/item/1005003378019857.html.
     */
    public static function productId(string $url): ?string
    {
        $path = (string) Uri::of($url)->path();

        if (preg_match('/(?:^|\/)item\/(?:[^\/]*\/)?(\d{6,})(?:\.html)?/', $path, $matches)) {
            return $matches[1];
        }

        if (preg_match('/(\d{6,})\.html/', $path, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Sign request parameters the way the Open Platform expects: the parameters
     * sorted by name, each name followed by its value, HMAC-SHA256 with the app
     * secret, upper case hex.
     *
     * @param  array<string, scalar>  $parameters
     */
    public static function sign(string $secret, array $parameters): string
    {
        ksort($parameters, SORT_STRING);

        $payload = '';

        foreach ($parameters as $name => $value) {
            $payload .= $name.$value;
        }

        return strtoupper(hash_hmac('sha256', $payload, $secret));
    }

    /**
     * The product with the given id, priced in the given currency.
     *
     *
     * @param  ?int  $timeout  Seconds the caller can wait in all, queue included. Defaults
     *                         to the client's timeout.
     * @return array{product_id: string, title: ?string, price: ?float, currency: ?string, image: ?string, url: ?string, raw: array<string, mixed>}
     *
     * @throws RuntimeException When the API refuses the call or does not know the product.
     * @throws LockTimeoutException When other calls take up all the time the caller has.
     */
    public function product(string $productId, string $currency, ?int $timeout = null): array
    {
        $deadline = microtime(true) + max(1, $timeout ?? $this->timeout);

        $parameters = [
            'app_key' => $this->appKey,
            'format' => 'json',
            'method' => self::METHOD,
            'sign_method' => 'sha256',
            'timestamp' => (string) (int) (microtime(true) * 1000),
            'product_ids' => $productId,
            'target_currency' => strtoupper($currency),
            'target_language' => $this->language,
            'tracking_id' => $this->trackingId,
            'fields' => 'product_id,product_title,target_sale_price,target_sale_price_currency,product_main_image_url,promotion_link',
        ];

        if (filled($this->country)) {
            $parameters['country'] = $this->country;
        }

        $parameters['sign'] = self::sign($this->appSecret, $parameters);

        $response = $this->inTurn($deadline, fn (float $secondsLeft): Response => Http::asForm()
            ->acceptJson()
            ->timeout($secondsLeft)
            ->post(self::ENDPOINT, $parameters));

        if (! $response->successful()) {
            throw new RuntimeException('AliExpress API answered HTTP '.$response->status());
        }

        $json = (array) $response->json();

        if ($error = data_get($json, 'error_response')) {
            throw new RuntimeException(sprintf(
                'AliExpress API error %s: %s',
                data_get($error, 'code', '?'),
                data_get($error, 'sub_msg') ?: data_get($error, 'msg', 'unknown error'),
            ));
        }

        $result = data_get($json, 'aliexpress_affiliate_productdetail_get_response.resp_result', []);
        $code = (string) data_get($result, 'resp_code', '');

        if ($code !== '' && $code !== '200') {
            throw new RuntimeException(sprintf('AliExpress API error %s: %s', $code, data_get($result, 'resp_msg', 'unknown error')));
        }

        $product = data_get($result, 'result.products.product.0');

        if (! is_array($product)) {
            throw new RuntimeException('AliExpress API does not know product '.$productId);
        }

        $price = data_get($product, 'target_sale_price');

        return [
            'product_id' => (string) data_get($product, 'product_id', $productId),
            'title' => data_get($product, 'product_title'),
            'price' => is_numeric($price) ? (float) $price : null,
            'currency' => data_get($product, 'target_sale_price_currency'),
            'image' => data_get($product, 'product_main_image_url'),
            'url' => data_get($product, 'promotion_link'),
            'raw' => $product,
        ];
    }

    /**
     * Send one call at a time, at least MIN_SECONDS_BETWEEN_CALLS after the previous
     * one ended, across queue workers. The wait for the lock and the request both fit
     * in the time before $deadline; the lock lasts as long as the request can.
     *
     * @template T
     *
     * @param  callable(float): T  $send  Gets the seconds left for the request.
     * @return T
     */
    protected function inTurn(float $deadline, callable $send): mixed
    {
        $secondsLeft = fn (): float => $deadline - microtime(true);
        $lockSeconds = (int) ceil($secondsLeft()) + 5;

        return Cache::lock(self::LOCK_NAME, $lockSeconds)->block(max(1, (int) floor($secondsLeft())), function () use ($send, $secondsLeft): mixed {
            $wait = self::MIN_SECONDS_BETWEEN_CALLS - (microtime(true) - (float) Cache::get(self::LAST_CALL_CACHE_KEY, 0));

            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }

            // A fraction of a second is enough for a call that does not wait in line. Below a
            // millisecond curl would read the timeout as 0, which means no timeout at all.
            $left = $secondsLeft();

            if ($left < self::MIN_SECONDS_FOR_A_CALL) {
                throw new RuntimeException('No time left to call the AliExpress API');
            }

            try {
                return $send($left);
            } finally {
                Cache::put(self::LAST_CALL_CACHE_KEY, microtime(true), 60);
            }
        });
    }
}
