<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Console;

use Illuminate\Console\Command;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxLaravel\Accounts\RoleBook;
use Rovexo\CbxLaravel\Accounts\SessionEnds;
use Rovexo\CbxLaravel\Accounts\UserColumns;
use Rovexo\CbxLaravel\Platform\AccountEvents;
use Rovexo\CbxLaravel\Platform\LaravelUsers;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\Support\Value;

/**
 * Makes a user of the application for the shop and the back office, or changes one: the first administrator of a
 * new site, and the people of a development site.
 *
 * The password comes from a question, or from an environment variable (never from an argument, which the shell
 * would keep).
 */
class AccountCreateCommand extends Command
{
    /** @var string */
    protected $signature = 'cbx:account:create
        {email : The address the person signs in with}
        {--first-name= : First name}
        {--last-name= : Last name}
        {--administrator : May do everything in CBX, the roles and people included}
        {--no-administrator : Takes that away}
        {--role=* : A role by its title or id; several times for several roles}
        {--blocked : Keep the account from signing in (the column `blocked` of user_columns in config/cbx.php)}
        {--no-blocked : Let it sign in again}
        {--language= : The language the person reads, as a tag like de-DE (the column `language` of user_columns)}
        {--password-env= : The name of an environment variable that holds the password}
        {--keep-password : Change an account without asking for a new password}';

    /** @var string */
    protected $description = 'Makes an account for the shop and the back office, or changes one';

    public function handle(Runner $runner): int
    {
        $runner->start();

        $users = Cbx::get(HostUsers::class);
        $roles = Cbx::get(RoleBook::class);
        \assert($users instanceof HostUsers && $roles instanceof RoleBook);

        $email = \trim((string) $this->argument('email'));
        $accountId = $users->getPlatformUserIdByEmail($email);
        $isNew = ($accountId === 0);

        $roleIds = $this->getRoleIds($roles);

        if ($roleIds === null) {
            return self::FAILURE;
        }

        $password = ($isNew || !$this->option('keep-password')) ? $this->getPassword() : '';

        if ($password !== '' && !$users->passwordMeetsStandards($password)) {
            $this->error($users->getPasswordStandardsText());

            return self::FAILURE;
        }

        if ($isNew && $password === '') {
            $this->error('A new account needs a password: answer the question, or name a variable with --password-env.');

            return self::FAILURE;
        }

        // CBX hears of the account when it is finished, roles and all: told at the first save, it would take
        // somebody of the staff for a customer, and so would a store's observer
        $events = app(AccountEvents::class);
        $events->hold();

        try {
            return $this->store($users, $roles, $email, $accountId, $password, $roleIds);
        } finally {
            $events->release();
        }
    }

    /**
     * Makes or changes the account, step by step.
     *
     * @param list<int> $roleIds
     */
    protected function store(HostUsers $users, RoleBook $roles, string $email, int $accountId, string $password, array $roleIds): int
    {
        $isNew = ($accountId === 0);

        if ($isNew) {

            $made = $users->createPlatformUser([
                'email' => $email,
                'firstname' => (string) $this->option('first-name'),
                'lastname' => (string) $this->option('last-name'),
                'sendHostMail' => false,
            ], 'console');

            if (($made['ok'] ?? false) !== true) {
                $this->error('The account could not be made: ' . (\is_string($made['code'] ?? null) ? $made['code'] : '') . ' ' . (\is_string($made['message'] ?? null) ? $made['message'] : ''));

                return self::FAILURE;
            }

            $accountId = \is_int($made['platformUserId'] ?? null) ? $made['platformUserId'] : 0;
        }

        if ($password !== '') {
            $users->changeUserPassword($accountId, $password);
        }

        $name = \trim(Value::text($this->option('first-name')) . ' ' . Value::text($this->option('last-name')));

        if (!$isNew && $name !== '' && $users instanceof LaravelUsers) {
            $users->renamePlatformUser($accountId, $name);
        }

        if ($this->option('administrator') || $this->option('no-administrator')) {
            $roles->setAdministrator($accountId, !$this->option('no-administrator'));
        }

        if ($roleIds !== []) {
            $roles->setRoleIdsOf($accountId, \array_values(\array_unique([...$roles->getRoleIdsOf($accountId), ...$roleIds])));
        }

        if (!$this->setColumns($accountId, $roles)) {
            return self::FAILURE;
        }

        $this->info(($isNew ? 'Account made: ' : 'Account changed: ') . $email . ' (id ' . $accountId . ')'
            . ($roles->isAdministrator($accountId) ? ', administrator' : '')
            . ($roles->opensCbx($accountId) ? ', opens the back office' : ', shop only'));

        return self::SUCCESS;
    }

    /**
     * --blocked, --no-blocked and --language: what the application's own columns hold about the account.
     *
     * @return bool False when the application has no column for what was asked (said already)
     */
    protected function setColumns(int $accountId, RoleBook $roles): bool
    {
        $columns = app(UserColumns::class);
        $user = $roles->findUser($accountId);
        $language = \trim(Value::text($this->option('language')));

        if ($user === null) {
            return true;
        }

        if ($this->option('blocked') || $this->option('no-blocked')) {
            $isBlocked = !$this->option('no-blocked');

            if ($columns->setBlocked($user, $isBlocked) === null) {
                $this->error('This application has no column that keeps an account from signing in: name one as `blocked` in user_columns of config/cbx.php.');

                return false;
            }

            if ($isBlocked) {
                // Every session of the account ends now, not at its next request
                app(SessionEnds::class)->end($accountId);
            }
        }

        if ($language !== '') {
            if (\preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $language) !== 1) {
                $this->error('--language takes a tag like de-DE.');

                return false;
            }

            if ($columns->setLanguage($user, $language) === null) {
                $this->error('This application has no column for an account\'s language: name one as `language` in user_columns of config/cbx.php.');

                return false;
            }
        }

        return true;
    }

    /**
     * @return list<int>|null Null when a role is not known (said already)
     */
    protected function getRoleIds(RoleBook $roles): ?array
    {
        $ids = [];
        $all = $roles->getRoles();

        foreach ((array) $this->option('role') as $wanted) {
            $wanted = \trim((string) $wanted);
            $found = 0;

            foreach ($all as $role) {
                if ((string) $role['id'] === $wanted || \strcasecmp($role['title'], $wanted) === 0) {
                    $found = $role['id'];
                }
            }

            if ($found === 0) {
                $this->error('No role "' . $wanted . '". The roles: ' . \implode(', ', \array_column($all, 'title')));

                return null;
            }

            $ids[] = $found;
        }

        return $ids;
    }

    protected function getPassword(): string
    {
        $variable = (string) $this->option('password-env');

        if ($variable !== '') {
            $value = \getenv($variable);

            return \is_string($value) ? $value : '';
        }

        if (!$this->input->isInteractive()) {
            return '';
        }

        $answer = $this->secret('Password');

        return \is_string($answer) ? $answer : '';
    }
}
