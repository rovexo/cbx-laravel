<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request that is refused at the back office's door starts no session in the browser.
 *
 * Laravel's session answers every request with the cookie of the session it has. The answer to a request that
 * came without the session's cookie (SameSite) and did not get through the door carries none: the browser keeps
 * the session it has.
 *
 * It stands in front of the session's middleware (first in the route's list), and EnterBackOffice says what it
 * refused (REFUSED on the request).
 */
class KeepBrowsersSession
{
    public const REFUSED = 'cbx.refused-at-the-door';

    public function handle(Request $request, Closure $next): Response
    {
        $cookie = Value::text(config('session.cookie'));
        $broughtOne = $cookie !== '' && $request->cookies->has($cookie);

        $response = $next($request);
        \assert($response instanceof Response);

        if ($cookie !== '' && !$broughtOne && $request->attributes->get(static::REFUSED) === true) {
            $domain = config('session.domain');
            $response->headers->removeCookie($cookie, Value::text(config('session.path')) ?: '/', \is_string($domain) ? $domain : null);
        }

        return $response;
    }
}
