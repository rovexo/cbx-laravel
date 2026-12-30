<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Accounts;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Database\Eloquent\Model;
use Rovexo\CbxLaravel\Support\Value;
use Throwable;

/**
 * What CBX likes to know of an account and Laravel's own users table does not hold: the language the person
 * reads, their time zone, when they last signed in, and whether the account is kept from signing in (blocked).
 * An application that has such columns, or adds them with
 * the package's migration (`php artisan vendor:publish --tag=cbx-user-columns`), names them in `user_columns` of
 * config/cbx.php. A column that is not named is not asked for and never written.
 */
class UserColumns
{
    public const LANGUAGE = 'language';
    public const TIMEZONE = 'timezone';
    public const LAST_SIGN_IN = 'last_sign_in';
    public const BLOCKED = 'blocked';

    /**
     * @param string $what One of the constants
     * @return string The column's name; '' when the application has none for it
     */
    public function getName(string $what): string
    {
        return Value::text(config('cbx.user_columns.' . $what));
    }

    public function has(string $what): bool
    {
        return $this->getName($what) !== '';
    }

    /**
     * Whether the account is kept from signing in. The column may be a yes/no or a moment (`blocked_at`): anything
     * but empty, 0 and false means blocked. Without a column no account is.
     */
    public function isBlocked(Model $user): bool
    {
        if (!$this->has(self::BLOCKED)) {
            return false;
        }

        $value = $user->getAttribute($this->getName(self::BLOCKED));

        return !\in_array($value, [null, false, 0, '0', ''], true);
    }

    /**
     * Keeps an account from signing in, or lets it in again. A column that is a moment gets now, or null.
     *
     * @return bool|null true: changed; false: it was so already; null: there is no column
     */
    public function setBlocked(Model $user, bool $isBlocked): ?bool
    {
        if (!$this->has(self::BLOCKED)) {
            return null;
        }

        if ($this->isBlocked($user) === $isBlocked) {
            return false;
        }

        $column = $this->getName(self::BLOCKED);
        $isMoment = \str_ends_with($column, '_at') || \in_array($user->getCasts()[$column] ?? '', ['datetime', 'immutable_datetime', 'timestamp'], true);

        // Quietly: the account itself did not change, and CBX reads the column at the next request
        $user->forceFill([$column => $isMoment ? ($isBlocked ? $user->freshTimestamp() : null) : $isBlocked])->saveQuietly();

        return true;
    }

    /**
     * @return string The IANA name the account chose (Europe/Vienna); '' when it chose none or there is no column
     */
    public function getTimezoneName(Model $user): string
    {
        $zone = $this->has(self::TIMEZONE) ? Value::text($user->getAttribute($this->getName(self::TIMEZONE))) : '';

        return ($zone !== '' && \in_array($zone, DateTimeZone::listIdentifiers(), true)) ? $zone : '';
    }

    /**
     * @return string When the account last signed in, UTC 'Y-m-d H:i:s'; '' for never, and when there is no column
     */
    public function getLastSignIn(Model $user): string
    {
        $value = $this->has(self::LAST_SIGN_IN) ? $user->getAttribute($this->getName(self::LAST_SIGN_IN)) : null;

        if (!$value instanceof DateTimeInterface) {
            // Without a cast the model hands out what the database holds: a time in the application's zone
            try {
                $value = (\is_string($value) && $value !== '') ? new DateTimeImmutable($value, new DateTimeZone(Value::text(config('app.timezone', 'UTC')))) : null;
            } catch (Throwable) {
                $value = null;
            }
        }

        return ($value === null) ? '' : \gmdate('Y-m-d H:i:s', $value->getTimestamp());
    }

    /**
     * Writes down that the account signed in now. The model's events are not fired and its `updated_at` stays:
     * signing in changes nothing of the account itself.
     */
    public function noteSignIn(Model $user): void
    {
        if (!$this->has(self::LAST_SIGN_IN) || !$user->exists) {
            return;
        }

        $user->newQuery()->whereKey($user->getKey())->toBase()->update([$this->getName(self::LAST_SIGN_IN) => $user->freshTimestamp()]);
    }

    /**
     * @param string $languageTag de-DE
     * @return bool|null true: changed; false: it was that one already; null: there is no column
     */
    public function setLanguage(Model $user, string $languageTag): ?bool
    {
        if (!$this->has(self::LANGUAGE)) {
            return null;
        }

        $column = $this->getName(self::LANGUAGE);

        if (Value::text($user->getAttribute($column)) === $languageTag) {
            return false;
        }

        // Quietly: CBX is in the middle of storing this account, and the model's events would tell it again
        $user->forceFill([$column => $languageTag])->saveQuietly();

        return true;
    }

    /**
     * @return string The tag of the language the account reads (de-DE); '' when none is stored
     */
    public function getLanguageTag(Model $user): string
    {
        return $this->has(self::LANGUAGE) ? Value::text($user->getAttribute($this->getName(self::LANGUAGE))) : '';
    }
}
