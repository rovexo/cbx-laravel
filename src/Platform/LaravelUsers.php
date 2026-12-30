<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use KText;
use Rovexo\CbxCore\Framework\Platform\Standalone\NoHostUsers;
use Rovexo\CbxLaravel\Accounts\SessionEnds;
use Rovexo\CbxLaravel\Accounts\UserColumns;
use Rovexo\CbxLaravel\Support\Value;
use RuntimeException;
use Throwable;

/**
 * The customers of the shop are the users of the application: the guard and the model that config/auth.php
 * names (config/cbx.php, `accounts.guard`, picks another guard than the default one).
 *
 * A user signs in with the e-mail address; Laravel's users have no other sign-in name. CBX keeps what it
 * knows about a customer (addresses, group, orders) in its own tables and only the id of the user with it.
 *
 * What the model is asked for is in the protected methods at the end: an application whose users have other
 * columns extends this class (as `CbxCustom\...` in the customization folder, or bound in a service provider).
 */
class LaravelUsers extends NoHostUsers
{
    /** The user the rest of this request works as (actAsUser()); 0 for whoever is signed in */
    protected int $actingAs = 0;

    protected string $error = '';

    /** True while login() signs somebody in for CBX's own sign-in page */
    protected bool $signingIn = false;

    public function isSigningIn(): bool
    {
        return $this->signingIn;
    }

    public function isLoggedIn(): bool
    {
        return $this->getUserId() > 0;
    }

    public function getUserId(): int
    {
        return ($this->actingAs > 0) ? $this->actingAs : (int) $this->getGuard()->id();
    }

    public function getUserName(?int $userId = null): string
    {
        $user = $this->findUser($userId ?? $this->getUserId());

        return ($user === null) ? '' : $this->getEmailOf($user);
    }

    public function getUserFullName(?int $userId = null): string
    {
        $user = $this->findUser($userId ?? $this->getUserId());

        return ($user === null) ? '' : $this->getNameOf($user);
    }

    public function getUserPasswordEncoded(?int $userId = null): string
    {
        $user = $this->findUser($userId ?? $this->getUserId());

        return ($user === null) ? '' : $this->getPasswordOf($user);
    }

    public function getUserIdByUsername(string $username): int
    {
        return $this->getPlatformUserIdByEmail($username);
    }

    public function getPlatformUserIdByEmail(string $email): int
    {
        $user = $this->findUserByEmail($email);

        return ($user === null) ? 0 : Value::int($user->getKey());
    }

    public function getPlatformUserContact(int $platformUserId): ?array
    {
        $user = $this->findUser($platformUserId);

        if ($user === null) {
            return null;
        }

        return [
            'id' => Value::int($user->getKey()),
            'name' => $this->getNameOf($user),
            'email' => $this->getEmailOf($user),
            'username' => $this->getEmailOf($user),
            'language' => $this->getColumns()->getLanguageTag($user),
            'blocked' => $this->getColumns()->isBlocked($user),
        ];
    }

    public function getPlatformUserDates(int $platformUserId): ?array
    {
        $user = $this->findUser($platformUserId);

        if ($user === null) {
            return null;
        }

        $made = $user->getAttribute($user->getCreatedAtColumn() ?? 'created_at');

        return [
            'registered' => ($made instanceof \DateTimeInterface) ? \gmdate('Y-m-d H:i:s', $made->getTimestamp()) : '',
            // Laravel does not write down when a user signs in: the package does, where there is a column for it
            'lastVisit' => $this->getColumns()->getLastSignIn($user),
            'lastVisitKnown' => $this->getColumns()->has(UserColumns::LAST_SIGN_IN),
        ];
    }

    public function getUserLastSignIn(int $userId): string
    {
        $user = $this->findUser($userId);

        return ($user === null) ? '' : $this->getColumns()->getLastSignIn($user);
    }

    public function getUserTimezoneName(?int $userId = null): string
    {
        $own = $this->getUserOwnTimezoneName($userId);

        return ($own !== '') ? $own : parent::getUserTimezoneName($userId);
    }

    public function getUserOwnTimezoneName(?int $userId = null): string
    {
        $user = $this->findUser($userId ?? $this->getUserId());

        return ($user === null) ? '' : $this->getColumns()->getTimezoneName($user);
    }

    public function setUserLanguage(int $userId, string $languageTag): ?bool
    {
        $user = $this->findUser($userId);

        return ($user === null) ? null : $this->getColumns()->setLanguage($user, $languageTag);
    }

    /**
     * The columns of the users table that the application names for language, time zone and last sign-in.
     */
    protected function getColumns(): UserColumns
    {
        return app(UserColumns::class);
    }

    public function searchPlatformUsers(string $term, int $limit = 30): array
    {
        $query = $this->newUser()->newQuery();

        if ($term !== '') {
            $like = '%' . \addcslashes($term, '%_\\') . '%';
            $query->where(function ($where) use ($like): void {
                $where->where($this->getNameColumn(), 'like', $like)->orWhere($this->getEmailColumn(), 'like', $like);
            });
        }

        // The accounts that are not blocked: a yes/no column or a moment, see UserColumns::isBlocked()
        if ($this->getColumns()->has(UserColumns::BLOCKED)) {
            $blocked = $this->getColumns()->getName(UserColumns::BLOCKED);
            $query->where(static function ($where) use ($blocked): void {
                $where->whereNull($blocked)->orWhereIn($blocked, [0, '0', '']);
            });
        }

        $found = [];

        foreach ($query->orderBy($this->getNameColumn())->limit(\max(1, $limit))->get() as $user) {
            $found[] = (object) ['id' => Value::int($user->getKey()), 'name' => $this->getNameOf($user), 'email' => $this->getEmailOf($user)];
        }

        return $found;
    }

    public function listPlatformUserIds(): ?array
    {
        $key = $this->newUser()->getKeyName();

        return \array_values(\array_map(Value::int(...), $this->newUser()->newQuery()->orderBy($key)->pluck($key)->all()));
    }

    public function authenticate(string $username, string $passwordClear, string $secretKey = ''): bool
    {
        $user = $this->findUserByEmail($username);

        return $user !== null && $this->passwordsMatch($passwordClear, $this->getPasswordOf($user));
    }

    public function authenticateAccount(int $platformUserId, string $passwordClear, string $secretKey = ''): ?bool
    {
        $user = $this->findUser($platformUserId);

        return $user !== null && $this->passwordsMatch($passwordClear, $this->getPasswordOf($user));
    }

    public function login(string $username, bool $remember = false): bool
    {
        $user = $this->findUserByEmail($username);

        if ($user === null) {
            return false;
        }

        if ($this->getColumns()->isBlocked($user)) {
            // The same words as for a wrong password: a sign-in page does not say what state an account is in
            $this->error = KText::_('HOST_SIGNIN_WRONG', 'The e-mail address or the password is not right.');

            return false;
        }

        // The guard's Login event tells CBX (AccountEvents); a suspended account is signed out again there
        $this->signingIn = true;

        try {
            $this->getGuard()->login($this->asSignedIn($user), $remember);
        } finally {
            $this->signingIn = false;
        }

        $this->renewSession();

        return $this->getGuard()->check();
    }

    public function supportsRememberedLogin(): bool
    {
        return true;
    }

    public function logout(): bool
    {
        $this->getGuard()->logout();
        $this->renewSession();

        return true;
    }

    public function canActAsUser(): bool
    {
        return true;
    }

    public function actAsUser(int $userId): void
    {
        // Kept here and not given to the guard: nothing of it may reach the session
        $this->actingAs = \max(0, $userId);
    }

    public function registerUser(object $data, array $groupIds = []): ?object
    {
        $this->error = '';
        $email = \trim((string) ($data->email ?? ''));

        // Refused in Laravel's own words, as its registration form would say it
        if (\filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error = (string) __('validation.email', ['attribute' => 'email']);

            return null;
        }

        if ($this->findUserByEmail($email) !== null) {
            $this->error = (string) __('validation.unique', ['attribute' => 'email']);

            return null;
        }

        try {
            $user = $this->makeUser($email, \trim((string) ($data->name ?? '')), (string) ($data->password ?? ''));
            event(new Registered($this->asSignedIn($user)));
        } catch (Throwable $failure) {
            $this->error = $failure->getMessage();

            return null;
        }

        return (object) ['id' => Value::int($user->getKey()), 'name' => $this->getNameOf($user), 'username' => $email, 'email' => $email];
    }

    public function createPlatformUser(array $data, string $context): array
    {
        $answer = ['ok' => false, 'platformUserId' => 0, 'username' => '', 'passwordSetByHost' => false, 'code' => null, 'message' => ''];
        $email = \trim(Value::text($data['email'] ?? ''));

        if (\filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return ['code' => 'email_invalid'] + $answer;
        }

        try {
            $taken = $this->findUserByEmail($email);

            if ($taken !== null) {
                return ['platformUserId' => Value::int($taken->getKey()), 'username' => $email, 'code' => 'email_taken'] + $answer;
            }

            $name = \trim(Value::text($data['firstname'] ?? '') . ' ' . Value::text($data['lastname'] ?? ''));
            // A password nobody knows: the person chooses one through the link CBX sends
            $user = $this->makeUser($email, $name, Str::password(40));

            if (($data['sendHostMail'] ?? true) !== false) {
                event(new Registered($this->asSignedIn($user)));
            }
        } catch (Throwable $failure) {
            return ['code' => 'refused_by_host', 'message' => $failure->getMessage()] + $answer;
        }

        return ['ok' => true, 'platformUserId' => Value::int($user->getKey()), 'username' => $email] + $answer;
    }

    /**
     * Gives an account another name. The host's own: CBX keeps a customer's name in its own record.
     */
    public function renamePlatformUser(int $platformUserId, string $name): bool
    {
        $user = $this->findUser($platformUserId);
        $name = \trim($name);

        if ($user === null || $name === '') {
            return false;
        }

        return $user->forceFill([$this->getNameColumn() => $name])->save();
    }

    public function changeUserPassword(int $userId, string $passwordClear): bool
    {
        $user = $this->findUser($userId);

        if ($user === null) {
            return false;
        }

        // A new remember token: devices that were kept signed in have to sign in again
        if (!$user->forceFill([$this->getPasswordColumn() => Hash::make($passwordClear), 'remember_token' => Str::random(60)])->save()) {
            return false;
        }

        // Whoever knew the old password is out, on every other device; the one that set the new one stays
        app(SessionEnds::class)->endOthers($userId);

        return true;
    }

    public function passwordsMatch(string $passwordClear, string $passwordEncrypted): bool
    {
        return $passwordEncrypted !== '' && Hash::check($passwordClear, $passwordEncrypted);
    }

    public function passwordMeetsStandards(string $password): bool
    {
        return Validator::make(['password' => $password], ['password' => Password::defaults()])->passes();
    }

    public function getPasswordStandardsText(): string
    {
        // What Laravel itself says to a password that meets nothing, in the application's language
        return \implode(' ', Validator::make(['password' => 'a'], ['password' => Password::defaults()])->errors()->all());
    }

    public function getHostPasswordRules(): ?array
    {
        $rules = Password::defaults()->appliedRules();

        return [
            'minLength' => (int) ($rules['min'] ?? 0),
            'minDigits' => empty($rules['numbers']) ? 0 : 1,
            'minSymbols' => empty($rules['symbols']) ? 0 : 1,
            'minUppercase' => empty($rules['mixedCase']) ? 0 : 1,
            'minLowercase' => empty($rules['mixedCase']) ? 0 : 1,
        ];
    }

    public function getError(): string
    {
        return $this->error;
    }

    /**
     * A user in the words CBX's account sync reads (HostAccountSync::onStored()).
     *
     * @return array{id: int, name: string, username: string, email: string, password: string}
     */
    public function describe(Model $user): array
    {
        return [
            'id' => Value::int($user->getKey()),
            'name' => $this->getNameOf($user),
            'username' => $this->getEmailOf($user),
            'email' => $this->getEmailOf($user),
            'password' => $this->getPasswordOf($user),
        ];
    }

    /**
     * The columns whose change CBX has to hear of.
     *
     * @return list<string>
     */
    public function getSyncedColumns(): array
    {
        return [$this->getNameColumn(), $this->getEmailColumn(), $this->getPasswordColumn()];
    }

    /**
     * The guard the customers of the shop sign in at.
     */
    protected function getGuard(): StatefulGuard
    {
        $name = config('cbx.accounts.guard');
        $guard = Auth::guard(\is_string($name) ? $name : null);

        if (!$guard instanceof StatefulGuard) {
            throw new RuntimeException('CBX needs a guard that keeps people signed in (a session guard) for its customers. Name one in config/cbx.php, accounts.guard.');
        }

        return $guard;
    }

    /**
     * An empty user of the model behind the guard.
     */
    protected function newUser(): Model
    {
        $guard = $this->getGuard();
        $provider = \method_exists($guard, 'getProvider') ? $guard->getProvider() : null;
        $user = ($provider instanceof EloquentUserProvider) ? $provider->createModel() : null;

        if (!$user instanceof Model) {
            throw new RuntimeException('CBX needs users that are an Eloquent model (the driver "eloquent" in config/auth.php) for its customers.');
        }

        return $user;
    }

    /**
     * The user as what a guard signs in. Laravel's own User is one; a model that is not cannot be a customer.
     */
    protected function asSignedIn(Model $user): Authenticatable
    {
        if (!$user instanceof Authenticatable) {
            throw new RuntimeException('CBX needs a user model that implements Authenticatable (as Illuminate\\Foundation\\Auth\\User does); ' . $user::class . ' does not.');
        }

        return $user;
    }

    protected function findUser(int $userId): ?Model
    {
        return ($userId > 0) ? $this->newUser()->newQuery()->find($userId) : null;
    }

    protected function findUserByEmail(string $email): ?Model
    {
        $email = \trim($email);

        return ($email === '') ? null : $this->newUser()->newQuery()->where($this->getEmailColumn(), $email)->first();
    }

    /**
     * Stores a new user. The password arrives as the person typed it.
     */
    protected function makeUser(string $email, string $name, string $passwordClear): Model
    {
        $user = $this->newUser();
        $user->forceFill([
            $this->getNameColumn() => ($name !== '') ? $name : Str::before($email, '@'),
            $this->getEmailColumn() => $email,
            $this->getPasswordColumn() => Hash::make($passwordClear),
        ])->save();

        return $user;
    }

    /**
     * After signing in or out: a new id for Laravel's session, so that one from before is worth nothing.
     */
    protected function renewSession(): void
    {
        $session = app('session.store');

        // A new id, and the old one is gone from the store
        if ($session->isStarted()) {
            $session->regenerate(true);
        }
    }

    protected function getNameColumn(): string
    {
        return 'name';
    }

    protected function getEmailColumn(): string
    {
        return 'email';
    }

    protected function getPasswordColumn(): string
    {
        return 'password';
    }

    /**
     * The person's name, '' where the account has none of its own: an application that writes the e-mail address
     * into the name's column has given no name, and CBX then leaves the customer's name as it is.
     */
    protected function getNameOf(Model $user): string
    {
        $name = \trim(Value::text($user->getAttribute($this->getNameColumn())));

        return (\strcasecmp($name, \trim($this->getEmailOf($user))) === 0) ? '' : $name;
    }

    protected function getEmailOf(Model $user): string
    {
        return Value::text($user->getAttribute($this->getEmailColumn()));
    }

    protected function getPasswordOf(Model $user): string
    {
        return Value::text($user->getAttribute($this->getPasswordColumn()));
    }
}
