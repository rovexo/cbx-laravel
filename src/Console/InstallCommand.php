<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Schema;
use Rovexo\CbxLaravel\Support\UpdatesWithMigrate;
use Rovexo\CbxLaravel\Support\Value;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Makes the folders CBX writes into and the links for what a browser may fetch, then the tables.
 * Safe to run again: it only adds what is missing. `php artisan migrate` runs it at its end
 * (Support\UpdatesWithMigrate), so a deployment brings CBX up to date without a step of its own.
 */
class InstallCommand extends Command
{
    protected $signature = 'cbx:host:install {--no-accounts : The tables of the roles are there already, or made by the application itself} {--no-migrate : Make folders and links only, leave the database alone} {--brief : Say one line about the platform check unless it finds something}';

    protected $description = 'Sets CBX up in this application: folders, links into public/, and the tables';

    public function handle(Filesystem $files): int
    {
        $component = \rtrim(Value::text(config('cbx.component_dir')), '/');

        if (!\is_file($component . '/src/autoload.php')) {
            $this->error('The CBX component is not at ' . $component . '. Install it with Composer (rovexo/cbx-lib), or name its folder in CBX_DIR.');

            return self::FAILURE;
        }

        $data = \rtrim(Value::text(config('cbx.data_dir')), '/');
        $public = public_path(\trim(Value::text(config('cbx.public_dir')), '/'));
        $customization = \rtrim(Value::text(config('cbx.customization_dir')), '/');

        foreach ([
            $data . '/cache', $data . '/tmp', $data . '/logs',
            $data . '/store/public', $data . '/store/private/settings',
            $data . '/customer/public', $data . '/customer/private',
            $customization . '/assets',
            $public . '/store', $public . '/customer', $public . '/customization', $public . '/docs',
        ] as $folder) {
            if (!$files->isDirectory($folder)) {
                $files->makeDirectory($folder, 0775, true);
                $this->line('Folder made: ' . $folder);
            }
        }

        // Only what a browser may fetch. Private data, settings, cache and logs stay outside of public/.
        $this->link($component . '/assets', $public . '/assets');
        $this->link($data . '/store/public', $public . '/store/public');
        $this->link($data . '/customer/public', $public . '/customer/public');
        $this->link($customization . '/assets', $public . '/customization/assets');
        // The pictures of the back office's help panel: the admin guide alone, never the other documents
        $this->link($component . '/docs/admin-guide', $public . '/docs/admin-guide');
        // The look of the back office's frame and of the staff's sign-in
        $this->link(\dirname(__DIR__, 2) . '/resources/assets', $public . '/host');

        if ($this->option('no-migrate')) {
            return self::SUCCESS;
        }

        // CBX's updates make roles (StaffRights::createRole()), so the tables of the roles have to be there first
        if (!$this->option('no-accounts') && !$this->makeRoleTables()) {
            return self::FAILURE;
        }

        $status = $this->call('configbox:migrate', ['--no-interaction' => true]);

        if ($status !== 0) {
            return $status;
        }

        return $this->option('brief') ? $this->checkBriefly() : $this->call('configbox:platform:check');
    }

    /**
     * The platform check with its table kept back while nothing is wrong: at the end of every `php artisan migrate`
     * the table would bury what the application's own migrations said.
     */
    protected function checkBriefly(): int
    {
        $said = new BufferedOutput();
        $status = $this->runCommand('configbox:platform:check', [], $said);

        if ($status === 0) {
            $this->line('  CBX: the platform check found nothing wrong');
        } else {
            $this->getOutput()->write($said->fetch());
        }

        return $status;
    }

    protected function link(string $target, string $link): void
    {
        if (\is_link($link) || \file_exists($link)) {
            return;
        }

        // Relative, so that the link holds when the application's folder is moved or mounted elsewhere
        \symlink($this->getRelativePath(\dirname($link), $target), $link);
        $this->line('Link made: ' . $link);
    }

    protected function getRelativePath(string $from, string $to): string
    {
        $from = \explode('/', \trim((string) \realpath($from), '/'));
        $to = \explode('/', \trim(\realpath($to) ?: $to, '/'));

        while ($from !== [] && $to !== [] && $from[0] === $to[0]) {
            \array_shift($from);
            \array_shift($to);
        }

        return \str_repeat('../', \count($from)) . \implode('/', $to);
    }

    /**
     * The tables of spatie/laravel-permission, where they are missing: its migration is published into the
     * application and the application's migrations run.
     */
    protected function makeRoleTables(): bool
    {
        $table = config('permission.table_names.roles');

        if (!\is_string($table)) {
            $this->error('The roles of CBX are kept by spatie/laravel-permission, and its settings are missing. Is the package installed?');

            return false;
        }

        if (Schema::hasTable($table)) {
            return true;
        }

        $this->line('Making the tables of the roles (spatie/laravel-permission).');
        $this->call('vendor:publish', ['--tag' => 'permission-migrations']);

        // This command runs CBX's updates itself, right after: not a second time at the end of `migrate`
        $updates = app(UpdatesWithMigrate::class);
        $updates->pause();

        try {
            return $this->call('migrate', ['--force' => true]) === 0;
        } finally {
            $updates->resume();
        }
    }
}
