<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Access\Permissions;
use Rovexo\CbxCore\Framework\Errors\ValidationException;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\StaffPerson;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\StaffRole;
use Rovexo\CbxCore\Framework\Platform\Standalone\NoStaffRights;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxLaravel\Accounts\RoleBook;
use Rovexo\CbxLaravel\Support\Value;

/**
 * What the application's roles let its users do in CBX. The roles are those of spatie/laravel-permission
 * (Accounts\RoleBook says how CBX's rights are kept in them); CBX's screen Permissions shows and changes them.
 *
 * Only an administrator changes roles and people. The application has no screen of its own for them, so the
 * addresses of such screens are empty. Laravel's users have no state "blocked" of their own: a person is blocked
 * where the application's users have a column for it (`user_columns` in config/cbx.php).
 */
class LaravelStaffRights extends NoStaffRights
{
    public function __construct(protected HostUsers $users, protected RoleBook $roles, protected Urls $urls)
    {
    }

    public function holds(string $permission, int $accountId): bool
    {
        return $this->roles->holds($permission, $accountId);
    }

    public function isFullAdministrator(int $accountId): bool
    {
        return $this->roles->isAdministrator($accountId);
    }

    public function mayOpenCbx(int $accountId): bool
    {
        return $this->roles->opensCbx($accountId);
    }

    public function hasRoles(): bool
    {
        return true;
    }

    public function listRoles(): array
    {
        $list = [];

        foreach ($this->roles->getRoles() as $role) {
            $rights = [];

            foreach ($role['permissions'] as $permission) {
                $rights[$permission] = ['state' => StaffRights::GIVEN, 'from' => ''];
            }

            $list[] = new StaffRole(
                id: $role['id'],
                title: $role['title'],
                rights: $rights,
                isFull: $role['is_full'],
                opensCbx: $role['opens_cbx'],
                signsInOnWebsite: true,
                onlyOwnPartners: $role['only_own_partners'],
                people: $role['people'],
                fingerprint: $this->roles->getRoleFingerprint($role),
            );
        }

        return $list;
    }

    public function saveRole(int|string $roleId, array $permissions, string $fingerprint = ''): bool
    {
        $role = $this->roles->getRoles()[(int) $roleId] ?? null;

        if ($role === null || ($fingerprint !== '' && !\hash_equals($this->roles->getRoleFingerprint($role), $fingerprint))) {
            return false;
        }

        $permissions = $this->withImpliedViews(\array_values(\array_filter($permissions, \is_string(...))));

        if (!$this->roles->setRolePermissions($role['id'], $permissions)) {
            return false;
        }

        // Areas are worked on in the back office: a role that holds one gets the way in. Never taken away here
        if (!$role['opens_cbx'] && $this->holdsAnArea($permissions)) {
            $this->roles->letRoleOpenCbx($role['id']);
        }

        return true;
    }

    /**
     * Whoever manages an area views it: written out, as the other hosts store it, so that reading a role's
     * permissions says all it may do.
     *
     * @param list<string> $permissions
     * @return list<string>
     */
    protected function withImpliedViews(array $permissions): array
    {
        foreach ($permissions as $permission) {
            $parsed = Permissions::parse($permission);

            if ($parsed !== null && $parsed[1] === Permissions::LEVEL_MANAGE) {
                $permissions[] = $parsed[0] . Permissions::SEPARATOR . Permissions::LEVEL_VIEW;
            }
        }

        return \array_values(\array_unique($permissions));
    }

    /**
     * @param list<string> $permissions
     * @return bool Whether one of them is an area's (view or manage), not only a decision like customers:approve
     */
    protected function holdsAnArea(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            $parsed = Permissions::parse($permission);

            if ($parsed !== null && \in_array($parsed[1], [Permissions::LEVEL_VIEW, Permissions::LEVEL_MANAGE], true)) {
                return true;
            }
        }

        return false;
    }

    public function createRole(string $title, string $place, bool $onlyOwnPartners = false): int|string
    {
        return $this->roles->addRole($title, $place !== StaffRole::WEBSITE, $onlyOwnPartners);
    }

    public function mayEditRoles(): bool
    {
        return $this->roles->isAdministrator($this->users->getUserId());
    }

    public function getAccountIdsWith(string $permission): array
    {
        $accountIds = $this->roles->getAccountIdsWhere(fn (array $role): bool => $this->roles->roleHolds($role, $permission));

        // Nobody who is kept from signing in is asked for a decision or told of one
        return \array_values(\array_filter($accountIds, fn (int $accountId): bool => !$this->roles->isBlocked($accountId)));
    }

    public function renameRole(int|string $roleId, string $title): bool
    {
        return $this->roles->renameRole((int) $roleId, $title);
    }

    public function listPeople(): array
    {
        $people = [];

        foreach ($this->roles->getAccountIdsWhere($this->concernsCbx(...)) as $accountId) {
            $person = $this->getPerson($accountId);

            if ($person !== null) {
                $people[] = $person;
            }
        }

        \usort($people, static fn (StaffPerson $one, StaffPerson $other): int => \strcasecmp($one->name, $other->name));

        return $people;
    }

    public function getPerson(int $accountId): ?StaffPerson
    {
        $contact = $this->users->getPlatformUserContact($accountId);

        if ($contact === null) {
            return null;
        }

        return new StaffPerson(
            id: $accountId,
            name: \is_string($contact['name'] ?? null) ? $contact['name'] : '',
            username: \is_string($contact['username'] ?? null) ? $contact['username'] : '',
            email: \is_string($contact['email'] ?? null) ? $contact['email'] : '',
            roleIds: $this->roles->getRoleIdsOf($accountId),
            isBlocked: !empty($contact['blocked']),
            isFull: $this->roles->isMarkedAdministrator($accountId),
            fingerprint: $this->roles->getPersonFingerprint($accountId),
        );
    }

    public function mayEditPeople(): bool
    {
        return $this->roles->isAdministrator($this->users->getUserId());
    }

    public function setRoles(int $accountId, array $roleIds, string $fingerprint = ''): bool
    {
        if (!$this->roles->accountExists($accountId) || ($fingerprint !== '' && !\hash_equals($this->roles->getPersonFingerprint($accountId), $fingerprint))) {
            return false;
        }

        $all = $this->roles->getRoles();

        // The person's roles that have nothing to do with CBX stay, and so do those of another guard
        $others = \array_filter($this->roles->getRoleIdsOf($accountId), fn (int $roleId): bool => !isset($all[$roleId]) || !$this->concernsCbx($all[$roleId]));
        $wanted = \array_filter(\array_map(static fn (int|string $roleId): int => (int) $roleId, $roleIds), fn (int $roleId): bool => isset($all[$roleId]));

        $this->roles->setRoleIdsOf($accountId, \array_values(\array_unique([...$others, ...$wanted])));

        return true;
    }

    public function hasOneRolePerPerson(): bool
    {
        return false;
    }

    public function mayAddPeople(int $accountId): bool
    {
        return $this->roles->isAdministrator($accountId);
    }

    public function findAccount(string $email, bool $forBackOffice): int
    {
        return $this->users->getPlatformUserIdByEmail($email);
    }

    public function makeAccount(string $email, string $firstName, string $lastName, string $languageTag, string $password, bool $forBackOffice, int $knownId = 0): int
    {
        if (!$this->users->passwordMeetsStandards($password)) {
            throw new ValidationException('', [['field' => 'password', 'label' => '', 'message' => $this->users->getPasswordStandardsText()]]);
        }

        if ($knownId > 0 && $this->roles->accountExists($knownId)) {
            $this->users->changeUserPassword($knownId, $password);

            return $knownId;
        }

        $made = $this->users->createPlatformUser(['email' => $email, 'firstname' => $firstName, 'lastname' => $lastName, 'sendHostMail' => false], 'staff');

        if (($made['ok'] ?? false) !== true) {
            $message = (($made['code'] ?? '') === 'email_taken') ? 'An account with this e-mail address exists already.' : 'The account could not be made.';

            throw new ValidationException('', [['field' => 'email', 'label' => '', 'message' => $message]]);
        }

        $accountId = \is_int($made['platformUserId'] ?? null) ? $made['platformUserId'] : 0;
        $this->users->changeUserPassword($accountId, $password);

        return $accountId;
    }

    public function signsInToWebsite(int $accountId): bool
    {
        return true;
    }

    public function getBackOfficeUrl(string $page = ''): string
    {
        $query = \ltrim($page, '&?');
        $path = \trim(Value::text(config('cbx.routes.back_office', 'cbx-admin')), '/');

        return \rtrim($this->urls->getUrlBase(), '/') . '/' . $path . (($query !== '') ? '?' . $query : '');
    }

    public function mayChangeAccount(int $accountId, int $otherAccountId): bool
    {
        if ($accountId <= 0 || !$this->roles->accountExists($otherAccountId)) {
            return false;
        }

        return $accountId === $otherAccountId || $this->roles->isAdministrator($accountId);
    }

    /**
     * Whether a role has anything to do with CBX, as StaffRole::concernsCbx() says it.
     *
     * @param array{is_full: bool, opens_cbx: bool, only_own_partners: bool, permissions: list<string>} $role
     */
    protected function concernsCbx(array $role): bool
    {
        return $role['is_full'] || $role['opens_cbx'] || $role['only_own_partners'] || $role['permissions'] !== [];
    }
}
