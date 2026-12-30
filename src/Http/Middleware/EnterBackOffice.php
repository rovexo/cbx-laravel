<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Rovexo\CbxLaravel\Accounts\RoleBook;
use Rovexo\CbxLaravel\Http\Area;
use Symfony\Component\HttpFoundation\Response;

/**
 * The door of the back office: only somebody who is signed in and works there gets through (a back-office role, or
 * the administrator's mark). Everybody else is sent to the staff's sign-in page; a script's request gets 401 or 403.
 * CBX checks every screen and task for the person's rights by itself afterwards.
 */
class EnterBackOffice
{
    public function __construct(protected RoleBook $roles)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $accountId = $this->getAccountId();

        if ($accountId === 0 || !$this->roles->opensCbx($accountId)) {
            if ($request->isMethod('GET') && !$request->ajax() && !$request->expectsJson()) {
                return redirect()->route('cbx.staff.sign-in', ['return' => $request->getRequestUri()]);
            }

            // No new session for a browser that came without one (KeepBrowsersSession)
            $request->attributes->set(KeepBrowsersSession::REFUSED, true);

            abort(($accountId === 0) ? 401 : 403);
        }

        $request->attributes->set(Area::ATTRIBUTE, Area::BACK_OFFICE);

        return $next($request);
    }

    protected function getAccountId(): int
    {
        $guard = config('cbx.accounts.guard');
        $id = Auth::guard(\is_string($guard) ? $guard : null)->id();

        return \is_numeric($id) ? (int) $id : 0;
    }
}
