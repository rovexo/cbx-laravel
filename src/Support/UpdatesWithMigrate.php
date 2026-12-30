<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Support;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Database\Events\MigrationEvent;
use Illuminate\Database\Events\MigrationsEvent;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * CBX's database updates at the end of `php artisan migrate`, so that a deployment needs no step of its own for
 * the shop: what every deploy script runs (`migrate --force`) brings CBX's tables up to date as well, with the
 * folders and links a new release needs (`cbx:host:install`, which only adds what is missing).
 *
 * It runs after the application's migrations went up, also when there were none to run, and in a process of its
 * own. It does not run
 * - for `--pretend`, a rollback, or `--database=` with another connection than the application's;
 * - in a test run (`updates.in_tests` switches it on there);
 * - before CBX was set up once (`php artisan cbx:host:install`): it says so instead;
 * - with `updates.with_migrate` off in config/cbx.php (CBX_UPDATES_WITH_MIGRATE=false).
 *
 * An update of CBX that fails makes `migrate` fail, so a deployment stops there. CBX's updates have no way back:
 * `migrate:rollback` does not undo them.
 */
class UpdatesWithMigrate
{
    protected bool $paused = false;

    /** `migrate --pretend` with nothing to migrate tells its listeners nothing of the option: read from the command */
    protected bool $pretended = false;

    /** The connection named with `--database=`, or '': while it migrates, Laravel makes that one the default */
    protected string $named = '';

    protected string $defaultAtStart = '';

    /**
     * For the time a caller sees to CBX's updates itself (cbx:host:install runs `migrate` for the roles' tables).
     */
    public function pause(): void
    {
        $this->paused = true;
    }

    public function resume(): void
    {
        $this->paused = false;
    }

    public function onCommandStarting(CommandStarting $event): void
    {
        $this->pretended = $event->input->hasParameterOption('--pretend');
        $this->named = Value::text($event->input->getParameterOption('--database', ''));
        $this->defaultAtStart = Value::text(config('database.default'));
    }

    public function handle(MigrationEvent $event): void
    {
        if ($this->paused || !$this->isWantedFor($event)) {
            return;
        }

        $output = $this->getOutput();

        if (!$this->isSetUp()) {
            $output->writeln('  <comment>CBX is not set up in this application yet:</comment> php artisan cbx:host:install');

            return;
        }

        $output->writeln('  <info>CBX:</info> folders, links and database updates (cbx:host:install)');

        $result = Process::path(base_path())->forever()->run(
            $this->getCommand(),
            static function (string $type, string $text) use ($output): void {
                $output->write($text);
            },
        );

        if ($result->failed()) {
            throw new RuntimeException(
                'CBX\'s database updates did not go through (exit code ' . $result->exitCode() . '). The application\'s own migrations did. '
                . 'See php artisan configbox:migrate --status, repair, and run php artisan migrate again.',
            );
        }
    }

    protected function isWantedFor(MigrationEvent $event): bool
    {
        if (!(bool) config('cbx.updates.with_migrate', true)) {
            return false;
        }

        if (!\property_exists($event, 'method') || $event->method !== 'up') {
            return false;
        }

        if ($this->pretended || ($event instanceof MigrationsEvent && ($event->options['pretend'] ?? false))) {
            return false;
        }

        // A test run migrates its own database again and again, often another one than CBX's (SQLite)
        if (app()->runningUnitTests() && !(bool) config('cbx.updates.in_tests', false)) {
            return false;
        }

        return $this->isMainMigration();
    }

    /**
     * Whether the application's own database was migrated: not `migrate --database=...` for some other connection.
     * CBX's own connection is no exception: it has CBX's table prefix, and nobody migrates an application with it.
     */
    protected function isMainMigration(): bool
    {
        return $this->named === '' || $this->named === $this->defaultAtStart;
    }

    /**
     * Whether cbx:host:install ran here once: the component is there and the tables of the roles are, which CBX's
     * updates write to.
     */
    protected function isSetUp(): bool
    {
        if (!\is_file(\rtrim(Value::text(config('cbx.component_dir')), '/') . '/src/autoload.php')) {
            return false;
        }

        return $this->hasRoleTables();
    }

    protected function hasRoleTables(): bool
    {
        $roles = config('permission.table_names.roles');

        return \is_string($roles) && Schema::hasTable($roles);
    }

    /**
     * @return list<string>
     */
    protected function getCommand(): array
    {
        $php = (new PhpExecutableFinder())->find(false);

        return [($php !== false) ? $php : 'php', \defined('ARTISAN_BINARY') ? ARTISAN_BINARY : 'artisan', 'cbx:host:install', '--no-accounts', '--brief', '--no-interaction'];
    }

    protected function getOutput(): OutputInterface
    {
        return (app()->runningInConsole() && !app()->runningUnitTests()) ? new ConsoleOutput() : new NullOutput();
    }
}
