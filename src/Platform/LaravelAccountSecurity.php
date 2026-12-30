<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Framework\Platform\Standalone\StoredAccountSecurity;
use Rovexo\CbxLaravel\Accounts\SessionEnds;

/**
 * Authenticator apps, backup codes and passkeys of the application's users. Laravel keeps none of them, so they
 * are in CBX's own store (StoredAccountSecurity: table #__cbx_signin_factors), the one WordPress and Magento use:
 * secrets encrypted with a key derived from the application's key (APP_KEY), backup codes as keyed hashes, a
 * passkey's public key. A new APP_KEY makes the authenticator apps unreadable: the people set them up again
 * (`php artisan cbx:signin:reset`), passkeys go on working.
 *
 * Every factor is checked on CBX's sign-in page and on the staff's; the application's own sign-in form is closed
 * to an account that has an authenticator app (AccountEvents), because it would let the password alone in. That
 * is why the store is on (isOn()): an application that opens its own form to such accounts
 * (`accounts.guard_own_form` false) says that the form asks for the second step itself.
 *
 * This class adds what only Laravel can do: signing an account out everywhere.
 */
class LaravelAccountSecurity extends StoredAccountSecurity
{
    public function __construct(protected SessionEnds $sessions)
    {
    }

    public function endAllSessions(int $platformUserId): void
    {
        $this->sessions->end($platformUserId);
    }
}
