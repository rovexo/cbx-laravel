<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Accounts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Data\SystemVariables;
use Rovexo\CbxLaravel\Runner;

/**
 * Signing an account out everywhere: for a device that was stolen, and after a reset of the sign-in.
 *
 * Laravel has no list of an account's sessions unless they are in the database, so three things are done:
 * the sessions in the database are deleted (the driver `database`), "keep me signed in" stops working (a new
 * remember token), and the moment is written down. A session notes when its person signed in (the event Login);
 * the middleware SignOutEndedSessions signs out one that is older than the moment, whatever keeps the sessions.
 *
 * The moment is kept in CBX's system variables. To spare every page of the application a start of CBX, it is
 * read through Laravel's cache, for five minutes at most; with a cache each server keeps for itself, a session
 * on another server can live that long after the end.
 */
class SessionEnds
{
    /** The name of the system variable and of the cache's entry, followed by the account's id */
    public const KEY = 'host_sessions_ended_';

    /** Where a session keeps the moment its person signed in */
    public const SESSION_KEY = 'cbx.signed_in_at';

    protected const CACHE_SECONDS = 300;

    public function __construct(protected Runner $runner, protected RoleBook $roles)
    {
    }

    /**
     * Ends the account's sessions on every other device and keeps the one of this request, when it is the
     * account's own: for a person who has just set a new password. Without such a session (a command, a
     * colleague, a link from a mail) every session ends.
     */
    public function endOthers(int $accountId): void
    {
        $session = app()->bound('session.store') ? app('session.store') : null;
        $guard = config('cbx.accounts.guard');
        $isOwn = $session !== null && $session->isStarted() && (string) Auth::guard(\is_string($guard) ? $guard : null)->id() === (string) $accountId;

        $this->end($accountId, $isOwn ? $session->getId() : '');

        if ($isOwn) {
            // Signed in after the moment that ended the others
            $session->put(self::SESSION_KEY, $this->now());
        }
    }

    /**
     * @param string $keptSessionId The id of a session that stays ('' for none): see endOthers()
     */
    public function end(int $accountId, string $keptSessionId = ''): void
    {
        if ($accountId <= 0) {
            return;
        }

        $moment = \number_format(\microtime(true), 4, '.', '');

        $this->getVariables()->set(self::KEY . $accountId, $moment);
        Cache::put(self::KEY . $accountId, $moment, self::CACHE_SECONDS);

        if (config('session.driver') === 'database') {
            $connection = config('session.connection');
            $table = config('session.table', 'sessions');

            DB::connection(\is_string($connection) ? $connection : null)->table(\is_string($table) ? $table : 'sessions')
                ->where('user_id', $accountId)
                ->when($keptSessionId !== '', static fn ($query) => $query->where('id', '!=', $keptSessionId))
                ->delete();
        }

        $user = $this->roles->findUser($accountId);

        if ($user instanceof Model && \method_exists($user, 'setRememberToken') && \method_exists($user, 'getRememberTokenName') && $user->getRememberTokenName() !== '') {
            $user->setRememberToken(Str::random(60));
            $user->timestamps = false;
            $user->saveQuietly();
        }
    }

    /**
     * Whether a session whose person signed in at that moment was ended since.
     *
     * @param float $signedInAt 0 for a session that noted nothing (from before the package was installed)
     */
    public function isEnded(int $accountId, float $signedInAt): bool
    {
        $moment = Cache::remember(self::KEY . $accountId, self::CACHE_SECONDS, fn (): string => $this->getVariables()->get(self::KEY . $accountId) ?? '0');

        return (float) $moment > $signedInAt;
    }

    public function now(): float
    {
        return \round(\microtime(true), 4);
    }

    protected function getVariables(): SystemVariables
    {
        $this->runner->start();
        $variables = Cbx::get(SystemVariables::class);
        \assert($variables instanceof SystemVariables);

        return $variables;
    }
}
