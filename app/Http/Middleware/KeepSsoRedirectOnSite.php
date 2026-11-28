<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The SSO plugin (chrisreedio/socialment) saves the Referer header and redirects to it
 * after a login, including a failed one. A link on another site would then send the
 * user back to that site. This removes a saved address that is not on this site.
 */
class KeepSsoRedirectOnSite
{
    public const string SESSION_KEY = 'socialment.intended.url';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->forgetOffSiteRedirect($request);

        $response = $next($request);

        $this->forgetOffSiteRedirect($request);

        return $response;
    }

    protected function forgetOffSiteRedirect(Request $request): void
    {
        if (! $request->hasSession() || ! $request->session()->has(self::SESSION_KEY)) {
            return;
        }

        $url = $request->session()->get(self::SESSION_KEY);

        if (! is_string($url) || ! self::isOnSite($url, $request->getHost())) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    public static function isOnSite(string $url, string $host): bool
    {
        // A relative path, but not "//host", which is a URL on another host.
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return true;
        }

        $parts = parse_url($url);

        return is_array($parts)
            && in_array($parts['scheme'] ?? null, ['http', 'https'], true)
            && strcasecmp($parts['host'] ?? '', $host) === 0;
    }
}
