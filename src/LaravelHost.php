<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel;

use Illuminate\Support\ConfigurationUrlParser;
use Rovexo\CbxCore\Framework\Console\CommandLine;
use Rovexo\CbxCore\Framework\Http\CollectedCookies;
use Rovexo\CbxCore\Framework\Http\CollectedHead;
use Rovexo\CbxCore\Framework\Http\Cookies;
use Rovexo\CbxCore\Framework\Http\ResponseDelivery;
use Rovexo\CbxCore\Framework\Platform\AccountSecurity;
use Rovexo\CbxCore\Framework\Platform\BackOfficeMenu;
use Rovexo\CbxCore\Framework\Platform\BackOfficeUsers;
use Rovexo\CbxCore\Framework\Platform\DatabaseAccess;
use Rovexo\CbxCore\Framework\Platform\DatabaseCredentials;
use Rovexo\CbxCore\Framework\Platform\Document;
use Rovexo\CbxCore\Framework\Platform\Host;
use Rovexo\CbxCore\Framework\Platform\HostSettings;
use Rovexo\CbxCore\Framework\Platform\HostUsers;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Mailer;
use Rovexo\CbxCore\Framework\Platform\Messages;
use Rovexo\CbxCore\Framework\Platform\Paths;
use Rovexo\CbxCore\Framework\Platform\ResponseHead;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Platform\Standalone;
use Rovexo\CbxCore\Framework\Platform\TestPaths;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxLaravel\Accounts\RoleBook;
use Rovexo\CbxLaravel\Accounts\SessionEnds;
use Rovexo\CbxLaravel\Http\AddressLanguage;
use Rovexo\CbxLaravel\Http\LaravelDelivery;
use Rovexo\CbxLaravel\Platform\LaravelAccountSecurity;
use Rovexo\CbxLaravel\Platform\LaravelBackOfficeMenu;
use Rovexo\CbxLaravel\Platform\LaravelBackOfficeUsers;
use Rovexo\CbxLaravel\Platform\LaravelHostSettings;
use Rovexo\CbxLaravel\Platform\LaravelLanguages;
use Rovexo\CbxLaravel\Platform\LaravelMailer;
use Rovexo\CbxLaravel\Platform\LaravelMessages;
use Rovexo\CbxLaravel\Platform\LaravelPaths;
use Rovexo\CbxLaravel\Platform\LaravelStaffRights;
use Rovexo\CbxLaravel\Platform\LaravelTestPaths;
use Rovexo\CbxLaravel\Platform\LaravelUrls;
use Rovexo\CbxLaravel\Platform\LaravelUsers;
use Rovexo\CbxLaravel\Support\Release;
use Rovexo\CbxLaravel\Support\Value;
use RuntimeException;

/**
 * Laravel as the host of CBX: what the application hands over when CBX starts (Cbx::boot()).
 *
 * The classes of the folder Platform answer CBX's contracts from Laravel. Where one is not written yet, the
 * class of CBX's own standalone host stands in; the platform guide lists which ("Who answers which contract").
 */
class LaravelHost implements Host
{
    public function getName(): string
    {
        return 'laravel';
    }

    public function getContractsVersion(): int
    {
        return 1;
    }

    public function getCustomizationDir(): string
    {
        return \rtrim(Value::text(config('cbx.customization_dir')), '/');
    }

    public function getServices(): array
    {
        // A test system only: where the component's stand-ins answer (config `test_routes`)
        $testPaths = (config('cbx.test_routes') === true) ? [TestPaths::class => LaravelTestPaths::class] : [];

        return $testPaths + $this->getOwnServices() + [
            Standalone\StandaloneSettings::class => $this->getSettings(...),
            Paths::class => LaravelPaths::class,
            Urls::class => LaravelUrls::class,
            // The address's `lang`, else the application's locale
            Languages::class => LaravelLanguages::class,
            HostSettings::class => LaravelHostSettings::class,
            DatabaseAccess::class => Standalone\StandaloneDatabaseAccess::class,
            // Collected, not sent with PHP's header(): LaravelDelivery puts it into Laravel's response
            ResponseHead::class => CollectedHead::class,
            ResponseDelivery::class => LaravelDelivery::class,
            // The customers of the shop are the users of the application
            HostUsers::class => LaravelUsers::class,
            Messages::class => LaravelMessages::class,
            // Through Laravel's mailer, with the application's mail settings
            Mailer::class => LaravelMailer::class,
            BackOfficeUsers::class => LaravelBackOfficeUsers::class,
            BackOfficeMenu::class => LaravelBackOfficeMenu::class,
            // One book of roles for the request, whoever asks: CBX or the door of the back office
            RoleBook::class => static fn (): RoleBook => app(RoleBook::class),
            StaffRights::class => LaravelStaffRights::class,
            // Authenticator apps, backup codes and passkeys, in CBX's own store
            AccountSecurity::class => LaravelAccountSecurity::class,
            SessionEnds::class => static fn (): SessionEnds => app(SessionEnds::class),
            // Kept until Laravel's response is made: Runner::finishResponse() puts them there
            Cookies::class => CollectedCookies::class,
            Document::class => Standalone\StandaloneDocument::class,
            CommandLine::class => static fn (): CommandLine => self::getCommandLine(),
        ];
    }

    /**
     * The application's own classes for what the host answers to CBX: `host_services` in config/cbx.php, a
     * contract and the class that answers it. The way a Laravel application names a class of its own
     * (`auth.providers.users.model`); the class usually extends the package's. CBX makes it and fills its
     * constructor, so a binding in Laravel's container would not be asked.
     *
     * @return array<class-string, class-string> Only pairs of a contract and a class that both exist
     */
    protected function getOwnServices(): array
    {
        $own = [];

        foreach ((array) config('cbx.host_services', []) as $contract => $class) {
            if (\is_string($contract) && \is_string($class) && (\interface_exists($contract) || \class_exists($contract)) && \class_exists($class)) {
                $own[$contract] = $class;
            }
        }

        return $own;
    }

    /**
     * Once CBX knows its services: the release for the addresses of scripts and styles (Support\Release).
     */
    public function start(): void
    {
        app(Release::class)->offer();
    }

    /**
     * How people call a command of CBX here, and how a program does.
     */
    public static function getCommandLine(): CommandLine
    {
        return new CommandLine('php artisan', [PHP_BINARY, base_path('artisan')], base_path());
    }

    /**
     * The store's address without a slash at its end: what config/cbx.php names, or the application's own.
     * A store that answers on more than one host name lists the others in cbx.further_hosts; a request under
     * one of them gets the addresses of that name.
     */
    public function getBaseUrl(): string
    {
        $main = static::getMainUrl();
        $asked = $this->getFurtherHostAsked();

        if ($asked === '') {
            return $main;
        }

        $scheme = \parse_url($main, PHP_URL_SCHEME);

        return (\is_string($scheme) ? $scheme : 'https') . '://' . $asked;
    }

    /**
     * The one address the store is known by, whatever name a request came under: what config/cbx.php names, or
     * the application's own. The licence is for this one.
     */
    public static function getMainUrl(): string
    {
        return \rtrim(Value::text(config('cbx.url') ?? config('app.url')), '/');
    }

    /**
     * @return string The host name of the present request when it is one of cbx.further_hosts, '' otherwise:
     *                on the command line, under the store's main name, and under a name nobody listed (the
     *                Host header is the visitor's to write, so only listed names count)
     */
    protected function getFurtherHostAsked(): string
    {
        $listed = config('cbx.further_hosts');

        if (!\is_array($listed) || $listed === [] || (app()->runningInConsole() && !app()->runningUnitTests())) {
            return '';
        }

        $asked = \strtolower(request()->getHost());

        foreach ($listed as $host) {
            if (\is_string($host) && \strtolower(\trim($host)) === $asked && $asked !== '') {
                return $asked;
            }
        }

        return '';
    }

    protected function getSettings(): Standalone\StandaloneSettings
    {
        return new Standalone\StandaloneSettings(
            rootDir: \rtrim(Value::text(config('cbx.data_dir')), '/'),
            componentDir: \rtrim(Value::text(config('cbx.component_dir')), '/'),
            baseUrl: $this->getBaseUrl(),
            entryPath: '/' . \trim(Value::text(config('cbx.routes.storefront')), '/'),
            database: $this->getDatabaseCredentials(),
            languages: $this->getLanguages(),
            siteName: Value::text(config('app.name')),
            customizationDir: $this->getCustomizationDir(),
            secret: Value::text(config('app.key')),
            debug: (bool) config('app.debug'),
        );
    }

    /**
     * The languages of config/cbx.php with what the site's environment adds: tag => name.
     *
     * @return array<string, string>
     */
    protected function getLanguages(): array
    {
        return AddressLanguage::getLanguages();
    }

    /**
     * The credentials of the connection config/cbx.php names. CBX opens a connection of its own with them
     * (mysqli): a transaction of the application does not cover what CBX writes.
     *
     * Understood: host, port, a socket, DB_URL, and a connection with separate hosts for reading and
     * writing, of which CBX takes the one for writing.
     */
    protected function getDatabaseCredentials(): DatabaseCredentials
    {
        $name = Value::text(config('cbx.connection') ?? config('database.default'));
        $settings = config('database.connections.' . $name);

        if (!\is_array($settings)) {
            throw new RuntimeException('CBX: config/database.php has no connection "' . $name . '". Name one in config/cbx.php (connection) or in CBX_CONNECTION.');
        }

        // DB_URL holds everything in one address
        /** @var array<string, mixed> $settings */
        $connection = (new ConfigurationUrlParser())->parseConfiguration($settings);

        if (!\in_array($connection['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('CBX needs MySQL or MariaDB, and the connection "' . $name . '" is ' . (Value::text($connection['driver'] ?? '') ?: 'of no kind') . '. Name a MySQL or MariaDB connection in config/cbx.php (connection) or in CBX_CONNECTION.');
        }

        // Separate hosts for reading and writing: CBX writes
        $connection = \array_merge($connection, (array) ($connection['write'] ?? []));
        $host = $connection['host'] ?? '127.0.0.1';
        $host = \is_array($host) ? Value::text(\reset($host)) : Value::text($host);
        $socket = Value::text($connection['unix_socket'] ?? '');

        return new DatabaseCredentials(
            $host,
            Value::text($connection['username'] ?? ''),
            Value::text($connection['password'] ?? ''),
            Value::text($connection['database'] ?? ''),
            Value::text($connection['prefix'] ?? ''),
            ($socket === '' && ($connection['port'] ?? '') !== '') ? Value::int($connection['port']) : null,
            ($socket !== '') ? $socket : null,
        );
    }
}
