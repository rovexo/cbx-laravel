<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use KText;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Customer\AccountSecurity\HostFactors;
use Rovexo\CbxCore\Customer\HostAccountSync;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxLaravel\Accounts\SessionEnds;
use Rovexo\CbxLaravel\Accounts\UserColumns;
use Rovexo\CbxLaravel\Http\Area;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\Support\Value;

/**
 * Tells CBX what happens to the application's users: one signed in, was stored (the application's
 * registration form, a seeder, a command) or deleted. CBX keeps a customer record per user;
 * a content management system tells it through its user events, here it is the model's.
 *
 * Switched off with `accounts.sync` in config/cbx.php.
 */
class AccountEvents
{
    /** @var array<int|string, array{0: Model, 1: bool}>|null The users CBX hears of at release(); null: it hears at once */
    protected ?array $held = null;

    public function __construct(protected Runner $runner)
    {
    }

    /**
     * From now on CBX hears of a stored user only at release(): for whoever makes an account in several steps
     * (the user, then its roles), so that CBX and a store's observers see the finished account. A customer
     * record made before the roles are there would be made for somebody of the staff too.
     */
    public function hold(): void
    {
        $this->held ??= [];
    }

    /**
     * Tells CBX about every user stored since hold(), once each.
     */
    public function release(): void
    {
        $held = $this->held ?? [];
        $this->held = null;

        foreach ($held as [$user, $isNew]) {
            $this->tell($user, $isNew);
        }
    }

    /**
     * Somebody signed in at Laravel's guard, at the application's own form or at CBX's. CBX makes its session
     * act as their customer. An account its company suspended is signed out again; at the application's own
     * form the person reads Laravel's "these credentials do not match".
     */
    public function onSignedIn(Login $event): void
    {
        if ($event->guard !== (config('cbx.accounts.guard') ?? config('auth.defaults.guard')) || !$event->user instanceof Model) {
            return;
        }

        // An account that is kept from signing in, at whatever form or by a remembered sign-in: out again, and
        // Laravel's own words at the application's form. CBX's pages asked LaravelUsers::login(), which said why.
        if (app(UserColumns::class)->isBlocked($event->user)) {
            Auth::guard($event->guard)->logout();

            $users = $this->getUsers();

            if ($users !== null && !$users->isSigningIn()) {
                throw ValidationException::withMessages([$users->getSyncedColumns()[1] => (string) __('auth.failed')]);
            }

            return;
        }

        app(UserColumns::class)->noteSignIn($event->user);

        // When this session's person signed in: a session from before the account was signed out everywhere ends
        if (app()->bound('request') && request()->hasSession()) {
            request()->session()->put(SessionEnds::SESSION_KEY, app(SessionEnds::class)->now());
        }

        $users = $this->getUsers();

        if ($users === null) {
            return;
        }

        $guard = Auth::guard($event->guard);
        $ownForm = !$users->isSigningIn() && !(\method_exists($guard, 'viaRemember') && $guard->viaRemember());

        // The application's own form asked for the password alone. An account with an authenticator app signs in
        // where the second step is asked: on CBX's sign-in page or the staff's.
        if ($ownForm && config('cbx.accounts.guard_own_form', true) !== false && Cbx::get(HostFactors::class)->needsSecondStep(Value::int($event->user->getKey()))) {
            $guard->logout();

            throw ValidationException::withMessages([$users->getSyncedColumns()[1] => KText::_('HOST_SIGNIN_SECOND_STEP_ELSEWHERE', 'This account confirms its sign-in with a second step. Please sign in on the sign-in page of the shop.')]);
        }

        if (!config('cbx.accounts.sync', true) || Cbx::get(HostAccountSync::class)->onSignIn($users->describe($event->user))) {
            return;
        }

        $guard->logout();

        // CBX's own sign-in page reads the refusal from HostUsers::login() and says why
        if (!$users->isSigningIn()) {
            throw ValidationException::withMessages([$users->getSyncedColumns()[1] => (string) __('auth.failed')]);
        }
    }

    /**
     * The model was saved. CBX hears of a new user, and of a changed name, address or password.
     */
    public function onSaved(Model $user): void
    {
        // A screen of CBX's back office saved the account (a new colleague, a changed password): CBX knows, and
        // told again it would take the customer groups it gave out of its own care
        if (Area::isBackOffice()) {
            return;
        }

        $users = $this->getUsers();

        if ($users === null || !($user->wasRecentlyCreated || $user->wasChanged($users->getSyncedColumns()))) {
            return;
        }

        if ($this->held !== null) {
            $key = Value::int($user->getKey());
            $this->held[$key] = [$user, $user->wasRecentlyCreated || ($this->held[$key][1] ?? false)];

            return;
        }

        $this->tell($user, $user->wasRecentlyCreated);
    }

    /**
     * CBX hears that the user was stored: it makes or updates its customer record.
     */
    protected function tell(Model $user, bool $isNew): void
    {
        $users = $this->getUsers();

        if ($users !== null) {
            Cbx::get(HostAccountSync::class)->onStored($users->describe($user), $isNew);
        }
    }

    /**
     * The model was deleted for good (a soft delete keeps the user, and so the customer).
     */
    public function onDeleted(Model $user): void
    {
        if (\method_exists($user, 'isForceDeleting') && !$user->isForceDeleting()) {
            return;
        }

        $users = $this->getUsers();

        if ($users !== null) {
            Cbx::get(HostAccountSync::class)->onDeleted($users->describe($user));
        }
    }

    protected function getUsers(): ?LaravelUsers
    {
        $this->runner->start();
        $users = Cbx::get(HostUsers::class);

        // A store that answers HostUsers with a class of its own tells CBX itself
        return ($users instanceof LaravelUsers) ? $users : null;
    }
}
