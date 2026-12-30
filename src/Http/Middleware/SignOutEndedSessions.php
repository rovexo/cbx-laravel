<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Rovexo\CbxLaravel\Accounts\SessionEnds;
use Rovexo\CbxLaravel\Accounts\UserColumns;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out a session of an account that was signed out everywhere after the session began (SessionEnds), and
 * one of an account that is kept from signing in since (`blocked` of `user_columns`).
 * The package adds it to the middleware of its own routes and to the group `web`, so the application's own
 * pages are guarded too.
 */
class SignOutEndedSessions
{
    public function __construct(protected SessionEnds $ends)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $name = config('cbx.accounts.guard');
        $guard = Auth::guard(\is_string($name) ? $name : null);
        $id = $guard->id();

        if (\is_numeric($id) && $request->hasSession()) {
            $signedInAt = $request->session()->get(SessionEnds::SESSION_KEY, 0);

            $user = $guard->user();
            $isBlocked = $user instanceof Model && app(UserColumns::class)->isBlocked($user);

            // Signed out everywhere since this session began, or kept from signing in since
            if ($isBlocked || $this->ends->isEnded((int) $id, \is_numeric($signedInAt) ? (float) $signedInAt : 0.0)) {
                $guard->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        }

        return $next($request);
    }
}
