<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Accounts;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Rovexo\CbxLaravel\Support\Value;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Throwable;

/**
 * The staff's roles and what they add up to, kept in the tables of spatie/laravel-permission: the roles of the
 * application are the roles of CBX, and the application's own gates see CBX's rights (`$user->can('cbx.quotes:view')`
 * with the trait HasRoles on its user model; this class does not need the trait).
 *
 * Everything of CBX is a permission of that library whose name begins with `cbx.`:
 *   cbx.<permission>            a permission of CBX (`cbx.quotes:view`, see Rovexo\CbxCore\Access\Permissions)
 *   cbx.can.<capability>        a capability from before there were single permissions (`cbx.can.approvals`)
 *   cbx.is.back-office          on a role: its people open CBX in the back office
 *   cbx.is.own-partners-only    on a role: it is for regional sales managers
 *   cbx.is.administrator        on a role or on an account itself: may do everything
 *
 * Read by the two classes that answer CBX about staff (LaravelBackOfficeUsers, LaravelStaffRights), so that both say
 * the same. What was read is kept for the request; forget() after a change made elsewhere.
 *
 * Not supported: the library's teams.
 *
 * @phpstan-type Role array{id: int, title: string, is_full: bool, opens_cbx: bool, only_own_partners: bool, permissions: list<string>, capabilities: list<string>, people: int}
 */
class RoleBook
{
    public const PREFIX = 'cbx.';
    public const CAPABILITY = 'cbx.can.';
    public const BACK_OFFICE = 'cbx.is.back-office';
    public const OWN_PARTNERS = 'cbx.is.own-partners-only';
    public const ADMINISTRATOR = 'cbx.is.administrator';

    /** @var array<int, Role>|null */
    protected ?array $roles = null;

    /** @var array<int, array{roleIds: list<int>, isAdministrator: bool, isBlocked: bool}|null> */
    protected array $accounts = [];

    public function forget(): void
    {
        $this->roles = null;
        $this->accounts = [];
    }

    /**
     * @return array<int, Role> Every role of the customers' guard, by id, in the order of their titles
     */
    public function getRoles(): array
    {
        if ($this->roles !== null) {
            return $this->roles;
        }

        $people = DB::table($this->table('model_has_roles'))
            ->where('model_type', $this->newUser()->getMorphClass())
            ->select($this->column('role') . ' as role_id')
            ->selectRaw('COUNT(*) AS people')
            ->groupBy($this->column('role'))
            ->pluck('people', 'role_id');

        $this->roles = [];

        foreach ($this->roleQuery()->with('permissions')->orderBy('name')->get() as $role) {
            $names = $this->getPermissionNames($role);
            $own = [];
            $capabilities = [];

            foreach ($names as $name) {
                if (!\is_string($name) || !\str_starts_with($name, self::PREFIX) || \str_starts_with($name, 'cbx.is.')) {
                    continue;
                }

                if (\str_starts_with($name, self::CAPABILITY)) {
                    $capabilities[] = \substr($name, \strlen(self::CAPABILITY));
                } else {
                    $own[] = \substr($name, \strlen(self::PREFIX));
                }
            }

            \sort($own);
            \sort($capabilities);
            $id = Value::int($role->getKey());

            $this->roles[$id] = [
                'id' => $id,
                'title' => Value::text($role->getAttribute('name')),
                'is_full' => \in_array(self::ADMINISTRATOR, $names, true),
                'opens_cbx' => \in_array(self::BACK_OFFICE, $names, true) || \in_array(self::ADMINISTRATOR, $names, true),
                'only_own_partners' => \in_array(self::OWN_PARTNERS, $names, true),
                'permissions' => $own,
                'capabilities' => $capabilities,
                'people' => Value::int($people[$id] ?? 0),
            ];
        }

        return $this->roles;
    }

    public function accountExists(int $accountId): bool
    {
        return $this->getAccount($accountId) !== null;
    }

    /**
     * @return list<int> Every role of an account, also those that give nothing in CBX
     */
    public function getRoleIdsOf(int $accountId): array
    {
        return $this->getAccount($accountId)['roleIds'] ?? [];
    }

    /**
     * Whether the account is kept from signing in (the column `blocked` of `user_columns`). Its roles give it
     * nothing meanwhile: no screen, no decision, and its API keys and apps are closed with it.
     */
    public function isBlocked(int $accountId): bool
    {
        return $this->getAccount($accountId)['isBlocked'] ?? false;
    }

    /**
     * @return list<Role> The roles of an account that this guard has and that count now: none while it is blocked
     */
    public function getRolesOf(int $accountId): array
    {
        return $this->isBlocked($accountId) ? [] : $this->getRolesGivenTo($accountId);
    }

    /**
     * Whether an account may do everything: the mark is on the account itself or on one of its roles. Not while
     * the account is blocked.
     */
    public function isAdministrator(int $accountId): bool
    {
        return !$this->isBlocked($accountId) && $this->isMarkedAdministrator($accountId);
    }

    /**
     * Whether an account has the administrator's mark, on itself or on one of its roles, blocked or not: what the
     * list of the store's people shows.
     */
    public function isMarkedAdministrator(int $accountId): bool
    {
        $account = $this->getAccount($accountId);

        if ($account === null) {
            return false;
        }

        if ($account['isAdministrator']) {
            return true;
        }

        foreach ($this->getRolesGivenTo($accountId) as $role) {
            if ($role['is_full']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an account may open CBX in the back office: an administrator, or somebody with a back-office role.
     */
    public function opensCbx(int $accountId): bool
    {
        if ($this->isAdministrator($accountId)) {
            return true;
        }

        foreach ($this->getRolesOf($accountId) as $role) {
            if ($role['opens_cbx']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether every back-office role of an account is one for regional sales managers.
     */
    public function seesOnlyOwnPartners(int $accountId): bool
    {
        if ($this->isAdministrator($accountId)) {
            return false;
        }

        $roles = \array_filter($this->getRolesOf($accountId), static fn (array $role): bool => $role['opens_cbx']);

        if ($roles === []) {
            return false;
        }

        foreach ($roles as $role) {
            if (!$role['only_own_partners']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether an account has a permission of CBX through its roles. `manage` counts for `view`.
     */
    public function holds(string $permission, int $accountId): bool
    {
        if ($this->isAdministrator($accountId)) {
            return true;
        }

        foreach ($this->getRolesOf($accountId) as $role) {
            if ($this->roleHolds($role, $permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Role $role
     */
    public function roleHolds(array $role, string $permission): bool
    {
        if ($role['is_full'] || \in_array($permission, $role['permissions'], true)) {
            return true;
        }

        // The higher level of the same area
        return \str_ends_with($permission, ':view') && \in_array(\substr($permission, 0, -4) . 'manage', $role['permissions'], true);
    }

    /**
     * Whether any role was ever given a capability. Until then it is "as before": whoever opens CBX has it.
     */
    public function isCapabilityDecided(string $capability): bool
    {
        foreach ($this->getRoles() as $role) {
            if (\in_array($capability, $role['capabilities'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param bool $mustOpenCbx Whether only somebody who opens CBX in the back office can have it
     */
    public function hasCapability(string $capability, int $accountId, bool $mustOpenCbx): bool
    {
        if ($accountId <= 0 || !$this->accountExists($accountId)) {
            return false;
        }

        if ($this->isAdministrator($accountId)) {
            return true;
        }

        $opensCbx = $this->opensCbx($accountId);

        if ($mustOpenCbx && !$opensCbx) {
            return false;
        }

        if (!$this->isCapabilityDecided($capability)) {
            return $opensCbx;
        }

        foreach ($this->getRolesOf($accountId) as $role) {
            if (\in_array($capability, $role['capabilities'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<int> The accounts that are administrators, by the mark on themselves or by a role
     */
    public function getAdministratorIds(): array
    {
        $direct = DB::table($this->table('model_has_permissions') . ' AS has')
            ->join($this->table('permissions') . ' AS permission', 'permission.id', '=', 'has.' . $this->column('permission'))
            ->where('has.model_type', $this->newUser()->getMorphClass())
            ->where('permission.name', self::ADMINISTRATOR)
            ->where('permission.guard_name', $this->getGuardName())
            ->pluck('has.' . $this->column('model'))
            ->all();

        return $this->asIds([...$direct, ...$this->getAccountIdsWhere(static fn (array $role): bool => $role['is_full'], false)]);
    }

    /**
     * @param callable(Role): bool $matches Asked for each role
     * @return list<int> The accounts with a role that matches; administrators too unless $withAdministrators is false
     */
    public function getAccountIdsWhere(callable $matches, bool $withAdministrators = true): array
    {
        $roleIds = \array_keys(\array_filter($this->getRoles(), $matches));

        $ids = ($roleIds === []) ? [] : DB::table($this->table('model_has_roles'))
            ->where('model_type', $this->newUser()->getMorphClass())
            ->whereIn($this->column('role'), $roleIds)
            ->pluck($this->column('model'))
            ->all();

        return $this->asIds($withAdministrators ? [...$ids, ...$this->getAdministratorIds()] : $ids);
    }

    /**
     * @return int The new role; 0 when its title is taken or empty
     */
    public function addRole(string $title, bool $opensCbx, bool $onlyOwnPartners, bool $isFull = false): int
    {
        $title = \trim($title);

        if ($title === '' || $this->roleQuery()->where('name', $title)->exists()) {
            return 0;
        }

        $class = $this->getRoleClass();
        $role = $class::create(['name' => $title, 'guard_name' => $this->getGuardName()]);

        $marks = \array_keys(\array_filter([self::BACK_OFFICE => $opensCbx, self::OWN_PARTNERS => $onlyOwnPartners, self::ADMINISTRATOR => $isFull]));

        if ($marks !== []) {
            $this->giveToRole($role, \array_map($this->getPermission(...), $marks), false);
        }

        $this->changed();

        return Value::int($role->getKey());
    }

    public function renameRole(int $roleId, string $title): bool
    {
        $title = \trim($title);
        $role = $this->roleQuery()->find($roleId);

        if ($role === null || $title === '' || $this->roleQuery()->where('name', $title)->whereKeyNot($roleId)->exists()) {
            return false;
        }

        $role->setAttribute('name', $title);
        $role->save();
        $this->changed();

        return true;
    }

    /**
     * Gives a role exactly these permissions of CBX. Its marks, its capabilities and what the application gave it
     * besides stay.
     *
     * @param list<string> $permissions Names of CBX (`quotes:view`)
     */
    public function setRolePermissions(int $roleId, array $permissions): bool
    {
        return $this->changeRolePermissions(
            $roleId,
            static fn (string $name): bool => !\str_starts_with($name, self::PREFIX) || \str_starts_with($name, self::CAPABILITY) || \str_starts_with($name, 'cbx.is.'),
            \array_map(static fn (string $permission): string => self::PREFIX . $permission, $permissions)
        );
    }

    /**
     * Makes a role one whose people open the back office. What else it holds stays.
     */
    public function letRoleOpenCbx(int $roleId): bool
    {
        return $this->changeRolePermissions($roleId, static fn (string $name): bool => true, [self::BACK_OFFICE]);
    }

    public function addRoleCapability(int $roleId, string $capability): bool
    {
        return $this->changeRolePermissions($roleId, static fn (string $name): bool => true, [self::CAPABILITY . $capability]);
    }

    /**
     * Gives an account exactly these roles.
     *
     * @param list<int> $roleIds
     */
    public function setRoleIdsOf(int $accountId, array $roleIds): void
    {
        $user = $this->findUser($accountId);

        if ($user === null) {
            return;
        }

        $known = $this->roleQuery()->whereKey(\array_values(\array_unique($roleIds)))->pluck('id')->all();
        $base = [$this->column('model') => $accountId, 'model_type' => $user->getMorphClass()];

        DB::transaction(function () use ($base, $known): void {
            DB::table($this->table('model_has_roles'))->where($base)->delete();

            foreach ($known as $roleId) {
                DB::table($this->table('model_has_roles'))->insert($base + [$this->column('role') => $roleId]);
            }
        });

        $this->changed();
    }

    /**
     * Makes an account an administrator, or takes it away: the mark on the account itself.
     */
    public function setAdministrator(int $accountId, bool $isAdministrator): void
    {
        $user = $this->findUser($accountId);

        if ($user === null) {
            return;
        }

        $row = [
            $this->column('permission') => $this->getPermission(self::ADMINISTRATOR)->getKey(),
            $this->column('model') => $accountId,
            'model_type' => $user->getMorphClass(),
        ];

        DB::table($this->table('model_has_permissions'))->where($row)->delete();

        if ($isAdministrator) {
            DB::table($this->table('model_has_permissions'))->insert($row);
        }

        $this->changed();
    }

    /**
     * Changes when the rights of a role change.
     *
     * @param Role $role
     */
    public function getRoleFingerprint(array $role): string
    {
        return \sha1($role['id'] . '|' . $role['title'] . '|' . (int) $role['opens_cbx'] . '|' . (int) $role['only_own_partners'] . '|' . (int) $role['is_full'] . '|' . \implode(',', $role['permissions']));
    }

    /**
     * Changes when the roles of an account change.
     */
    public function getPersonFingerprint(int $accountId): string
    {
        $roleIds = $this->getRoleIdsOf($accountId);
        \sort($roleIds);

        return \sha1($accountId . '|' . (int) ($this->getAccount($accountId)['isAdministrator'] ?? false) . '|' . \implode(',', $roleIds));
    }

    public function findUser(int $accountId): ?Model
    {
        $user = ($accountId > 0) ? $this->newUser()->newQuery()->find($accountId) : null;

        return ($user instanceof Model) ? $user : null;
    }

    /**
     * The guard the roles belong to: the one the customers of the shop sign in at.
     */
    public function getGuardName(): string
    {
        $name = config('cbx.accounts.guard') ?? config('auth.defaults.guard');

        return \is_string($name) ? $name : 'web';
    }

    /**
     * An empty user of the model behind the guard.
     */
    public function newUser(): Model
    {
        $guard = Auth::guard($this->getGuardName());
        $provider = \method_exists($guard, 'getProvider') ? $guard->getProvider() : null;
        $user = ($provider instanceof EloquentUserProvider) ? $provider->createModel() : null;

        if (!$user instanceof Model) {
            throw new RuntimeException('CBX needs users that are an Eloquent model (the driver "eloquent" in config/auth.php) for its staff.');
        }

        return $user;
    }

    /**
     * @return list<Role> The roles an account was given, whether they count now or not
     */
    protected function getRolesGivenTo(int $accountId): array
    {
        return \array_values(\array_intersect_key($this->getRoles(), \array_flip($this->getRoleIdsOf($accountId))));
    }

    /**
     * @return array{roleIds: list<int>, isAdministrator: bool, isBlocked: bool}|null Null for an account that does not exist
     */
    protected function getAccount(int $accountId): ?array
    {
        if (\array_key_exists($accountId, $this->accounts)) {
            return $this->accounts[$accountId];
        }

        $user = $this->findUser($accountId);

        if ($user === null) {
            return $this->accounts[$accountId] = null;
        }

        $base = [$this->column('model') => $accountId, 'model_type' => $user->getMorphClass()];

        $isAdministrator = DB::table($this->table('model_has_permissions') . ' AS has')
            ->join($this->table('permissions') . ' AS permission', 'permission.id', '=', 'has.' . $this->column('permission'))
            ->where('has.' . $this->column('model'), $accountId)
            ->where('has.model_type', $user->getMorphClass())
            ->where('permission.name', self::ADMINISTRATOR)
            ->where('permission.guard_name', $this->getGuardName())
            ->exists();

        return $this->accounts[$accountId] = [
            'roleIds' => $this->asIds(DB::table($this->table('model_has_roles'))->where($base)->pluck($this->column('role'))->all()),
            'isAdministrator' => $isAdministrator,
            'isBlocked' => app(UserColumns::class)->isBlocked($user),
        ];
    }

    /**
     * @param callable(string): bool $keeps Asked for each permission the role has: whether it stays
     * @param list<string> $add Names of the library's permissions to add
     */
    protected function changeRolePermissions(int $roleId, callable $keeps, array $add): bool
    {
        $role = $this->roleQuery()->with('permissions')->find($roleId);

        if ($role === null) {
            return false;
        }

        $names = \array_filter($this->getPermissionNames($role), $keeps);
        $names = \array_values(\array_unique([...$names, ...$add]));

        $this->giveToRole($role, \array_map($this->getPermission(...), $names), true);
        $this->changed();

        return true;
    }

    /**
     * The library's permission of a name, made when it is not there yet.
     */
    protected function getPermission(string $name): Model
    {
        $class = config('permission.models.permission');
        \assert(\is_string($class) && \is_a($class, Model::class, true));

        try {
            $permission = $class::query()->where('name', $name)->where('guard_name', $this->getGuardName())->first()
                ?? $class::create(['name' => $name, 'guard_name' => $this->getGuardName()]);
        } catch (Throwable $failure) {
            throw new RuntimeException('The permission ' . $name . ' could not be made: ' . $failure->getMessage(), 0, $failure);
        }

        \assert($permission instanceof Model);

        return $permission;
    }

    /**
     * After a change: the library forgets what it cached, and so does this class.
     */
    protected function changed(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->forget();
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Model>
     */
    protected function roleQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $class = $this->getRoleClass();

        return $class::query()->where('guard_name', $this->getGuardName());
    }

    /**
     * @return class-string<Model>
     */
    protected function getRoleClass(): string
    {
        $class = config('permission.models.role');
        \assert(\is_string($class) && \is_a($class, Model::class, true));

        return $class;
    }

    /**
     * The names of everything a role (loaded with its permissions) was given.
     *
     * @return list<string>
     */
    protected function getPermissionNames(Model $role): array
    {
        $permissions = $role->getRelation('permissions');
        $names = ($permissions instanceof Collection) ? $permissions->pluck('name')->all() : [];

        return \array_values(\array_filter($names, \is_string(...)));
    }

    /**
     * Gives a role permissions, or exactly these. The role is spatie's own model or the application's with the
     * same trait (HasPermissions).
     *
     * @param array<int, mixed> $permissions
     */
    protected function giveToRole(Model $role, array $permissions, bool $exactly): void
    {
        if (!\method_exists($role, 'givePermissionTo') || !\method_exists($role, 'syncPermissions')) {
            throw new RuntimeException('CBX needs a role model with the trait HasPermissions of spatie/laravel-permission (config/permission.php, models.role); ' . $role::class . ' has none.');
        }

        if ($exactly) {
            $role->syncPermissions($permissions);
        } else {
            $role->givePermissionTo($permissions);
        }
    }

    protected function table(string $name): string
    {
        $table = config('permission.table_names.' . $name);

        return \is_string($table) ? $table : $name;
    }

    /**
     * @param string $which role | permission | model
     */
    protected function column(string $which): string
    {
        $column = config('permission.column_names.' . (($which === 'model') ? 'model_morph_key' : $which . '_pivot_key'));

        return \is_string($column) ? $column : $which . '_id';
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<int>
     */
    protected function asIds(array $values): array
    {
        $ids = \array_values(\array_unique(\array_map(static fn (mixed $value): int => \is_numeric($value) ? (int) $value : 0, $values)));
        \sort($ids);

        return \array_values(\array_filter($ids));
    }
}
