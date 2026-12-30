<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Standalone\NoBackOfficeUsers;
use Rovexo\CbxLaravel\Accounts\RoleBook;

/**
 * Who works in the back office: the application's users with a back-office role, or the administrator's mark
 * (Accounts\RoleBook). They are the same people as the shop's accounts, so the ids agree.
 */
class LaravelBackOfficeUsers extends NoBackOfficeUsers
{
    public function __construct(protected HostUsers $users, protected RoleBook $roles)
    {
    }

    public function getBackOfficeUserId(): int
    {
        $accountId = $this->users->getUserId();

        return ($accountId > 0 && $this->roles->opensCbx($accountId)) ? $accountId : 0;
    }

    public function getBackOfficeUsers(): array
    {
        return $this->describe($this->roles->getAccountIdsWhere(static fn (array $role): bool => $role['opens_cbx']), true);
    }

    public function backOfficeUsersAreStorefrontAccounts(): bool
    {
        return true;
    }

    public function getBackOfficeAccessLevel(int $backOfficeUserId): string
    {
        if ($this->roles->isAdministrator($backOfficeUserId)) {
            return 'full';
        }

        if (!$this->roles->opensCbx($backOfficeUserId)) {
            return '';
        }

        return $this->roles->seesOnlyOwnPartners($backOfficeUserId) ? 'regional_manager' : 'standard';
    }

    public function isAuthorized(string $task, ?int $userId = null, ?int $minGroupId = null): bool
    {
        return $this->roles->opensCbx($userId ?? $this->users->getUserId());
    }

    public function canBackOfficeUser(string $capability, ?int $backOfficeUserId = null): bool
    {
        return $this->roles->hasCapability($capability, $backOfficeUserId ?? $this->users->getUserId(), true);
    }

    public function canPlatformUser(string $capability, ?int $platformUserId = null): bool
    {
        return $this->roles->hasCapability($capability, $platformUserId ?? $this->users->getUserId(), false);
    }

    public function getPlatformUsersWithCapability(string $capability): array
    {
        $decided = $this->roles->isCapabilityDecided($capability);

        return $this->describe($this->roles->getAccountIdsWhere(
            static fn (array $role): bool => $decided ? \in_array($capability, $role['capabilities'], true) : $role['opens_cbx']
        ), false);
    }

    public function isCapabilityGrantedToAnyGroup(string $capability): ?bool
    {
        return $this->roles->isCapabilityDecided($capability);
    }

    public function grantBackOfficeCapabilityToManagers(string $capability): array
    {
        return $this->giveCapability($capability, static fn (array $role): bool => $role['opens_cbx']);
    }

    public function seedCapability(string $capability, array $groupIds = []): array
    {
        if ($this->roles->isCapabilityDecided($capability)) {
            return [];
        }

        $groupIds = \array_map(static fn (int|string $groupId): int => (int) $groupId, $groupIds);

        return $this->giveCapability($capability, static fn (array $role): bool => \in_array($role['id'], $groupIds, true));
    }

    public function platformUserIsSuperUser(int $platformUserId): bool
    {
        return $this->roles->isAdministrator($platformUserId);
    }

    public function isPlatformBackOfficeUser(int $platformUserId): ?bool
    {
        return $this->roles->opensCbx($platformUserId);
    }

    public function userCanEditPlatformUsers(): bool
    {
        return $this->roles->isAdministrator($this->users->getUserId());
    }

    /**
     * @param callable(array{id: int, title: string, is_full: bool, opens_cbx: bool, only_own_partners: bool, permissions: list<string>, capabilities: list<string>, people: int}): bool $matches
     * @return list<string> The titles of the roles given it now
     */
    protected function giveCapability(string $capability, callable $matches): array
    {
        $titles = [];

        foreach ($this->roles->getRoles() as $role) {
            // A role that may do everything has it without being given
            if ($matches($role) && !$role['is_full'] && !\in_array($capability, $role['capabilities'], true)) {
                $this->roles->addRoleCapability($role['id'], $capability);
                $titles[] = $role['title'];
            }
        }

        return $titles;
    }

    /**
     * @param list<int> $accountIds
     * @return list<object> id, name, email and (with $withUsername) username, by name
     */
    protected function describe(array $accountIds, bool $withUsername): array
    {
        $people = [];

        foreach ($accountIds as $accountId) {
            $contact = $this->users->getPlatformUserContact($accountId);

            if ($contact === null) {
                continue;
            }

            $person = ['id' => $accountId, 'name' => \is_string($contact['name'] ?? null) ? $contact['name'] : ''];

            if ($withUsername) {
                $person['username'] = \is_string($contact['username'] ?? null) ? $contact['username'] : '';
            }

            $people[] = (object) ($person + ['email' => \is_string($contact['email'] ?? null) ? $contact['email'] : '']);
        }

        \usort($people, static fn (object $one, object $other): int => \strcasecmp((string) ($one->name ?? ''), (string) ($other->name ?? '')));

        return $people;
    }
}
