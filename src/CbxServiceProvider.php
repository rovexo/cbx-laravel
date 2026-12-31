<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel;

use Illuminate\Auth\Events\Login;
use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Database\Events\MigrationEvent;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Console\Symfony\SymfonyCommands;
use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Store\ScheduledJobs\JobRunner;
use Rovexo\CbxLaravel\Accounts\RoleBook;
use Rovexo\CbxLaravel\Accounts\SessionEnds;
use Rovexo\CbxLaravel\Console\AccountCreateCommand;
use Rovexo\CbxLaravel\Console\InstallCommand;
use Rovexo\CbxLaravel\Console\StoreAddressOption;
use Rovexo\CbxLaravel\Http\AddressLanguage;
use Rovexo\CbxLaravel\Http\Area;
use Rovexo\CbxLaravel\Http\CbxController;
use Rovexo\CbxLaravel\Http\Middleware\EnterBackOffice;
use Rovexo\CbxLaravel\Http\Middleware\FinishCbxResponse;
use Rovexo\CbxLaravel\Http\Middleware\KeepBrowsersSession;
use Rovexo\CbxLaravel\Http\Middleware\SignOutEndedSessions;
use Rovexo\CbxLaravel\Http\ShopPage;
use Rovexo\CbxLaravel\Http\StaffSecurityController;
use Rovexo\CbxLaravel\Http\StaffSignInController;
use Rovexo\CbxLaravel\Http\TestRoutesController;
use Rovexo\CbxLaravel\Platform\AccountEvents;
use Rovexo\CbxLaravel\Platform\LaravelTestPaths;
use Rovexo\CbxLaravel\Support\AboutLines;
use Rovexo\CbxLaravel\Support\CbxWarnings;
use Rovexo\CbxLaravel\Support\Release;
use Rovexo\CbxLaravel\Support\UpdatesWithMigrate;
use Rovexo\CbxLaravel\Support\Value;

class CbxServiceProvider extends ServiceProvider
{
    /** The version of CBX this package belongs to: the two are released together */
    public const VERSION = '4.2.1';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/cbx.php', 'cbx');

        $this->app->singleton(LaravelHost::class);
        $this->app->singleton(Runner::class);
        $this->app->singleton(CbxWarnings::class);
        $this->app->singleton(UpdatesWithMigrate::class);
        $this->app->singleton(Release::class);
        $this->app->scoped(RoleBook::class);
        $this->app->scoped(SessionEnds::class);
        // One for a request or a command: it can hold back what it tells CBX (AccountEvents::hold())
        $this->app->scoped(AccountEvents::class);
    }

    public function boot(): void
    {
        $this->publishes([__DIR__ . '/../config/cbx.php' => config_path('cbx.php')], 'cbx-config');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'cbx');
        $this->publishes([__DIR__ . '/../resources/views' => resource_path('views/vendor/cbx')], 'cbx-views');
        $this->publishes([
            __DIR__ . '/../database/migrations/add_cbx_columns_to_users_table.php.stub' => database_path('migrations/' . \date('Y_m_d_His') . '_add_cbx_columns_to_users_table.php'),
        ], 'cbx-user-columns');

        $this->commands([InstallCommand::class, AccountCreateCommand::class]);

        // `php artisan about` has a part for CBX, also where the component is still missing
        AboutCommand::add('CBX', fn (): array => $this->app->make(AboutLines::class)->get());

        $autoload = \rtrim(Value::text(config('cbx.component_dir')), '/') . '/src/autoload.php';

        if (!\is_file($autoload)) {
            // The application still starts, so that `composer require` and `cbx:host:install` can say what is missing
            return;
        }

        // Makes the classes known and starts nothing: CBX starts when a page or a command needs it
        require_once $autoload;

        // A warning in CBX's own code is a line in the log, not an error page (Support\CbxWarnings says why)
        $this->app->make(CbxWarnings::class)->listen();

        // For pages of the application's own that show a view of CBX: <x-cbx::view name="productlist" />,
        // <x-cbx::head /> and <x-cbx::body-end />
        Blade::componentNamespace('Rovexo\\CbxLaravel\\View\\Components', 'cbx');

        $this->addMiddleware();
        $this->addRoutes();
        $this->addCommands();

        // `php artisan optimize:clear` empties CBX's caches with Laravel's own: one command for a deployment
        $this->optimizes(clear: 'configbox:cache:clear', key: 'cbx');

        $this->addScheduledJobs();
        $this->addAccountEvents();

        // Once for the application, not once per request: a process that answers many requests would pile them up
        $this->app->terminating(fn () => $this->app->make(Runner::class)->endRequest());

        // A queue worker lives on after a job: what CBX kept for the job is dropped, however the job ended
        Event::listen([JobProcessed::class, JobFailed::class, JobExceptionOccurred::class], fn () => $this->app->make(Runner::class)->endWork());
    }

    /**
     * What every page of the group `web` passes, the application's own too.
     */
    protected function addMiddleware(): void
    {
        // On every page of the group `web`, the application's own too: an account that was signed out everywhere
        // stays out, and a page that showed a view of CBX gets CBX's session stored, its cookies and its styles
        // and scripts (FinishCbxResponse). Through the kernel: it writes its groups to the router whenever one
        // changes, and a middleware that was given to the router alone is lost then.
        $kernel = $this->app->make(HttpKernel::class);

        foreach ([SignOutEndedSessions::class, FinishCbxResponse::class] as $middleware) {
            if (\method_exists($kernel, 'appendMiddlewareToGroup')) {
                $kernel->appendMiddlewareToGroup('web', $middleware);
            } else {
                Route::pushMiddlewareToGroup('web', $middleware);
            }
        }
    }

    protected function addRoutes(): void
    {
        // `php artisan route:cache` has them all: nothing to say again
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        $storefront = \trim(Value::text(config('cbx.routes.storefront')), '/');

        // CBX checks a form token of its own, on every request that writes
        Route::middleware((array) config('cbx.routes.middleware'))
            ->withoutMiddleware(PreventRequestForgery::class)
            ->group(static function () use ($storefront): void {
                Route::any('/' . $storefront, [CbxController::class, 'page'])->name('cbx.storefront');

                // A page by its words: /shop/belt-conveyor/dimensions. Everything below the shop's path is CBX's
                if (ShopPage::isReadable()) {
                    Route::any('/' . $storefront . '/{path}', [CbxController::class, 'pageByPath'])->where('path', '.+')->name('cbx.storefront.path');
                }

                // The same in another language than the main one: /de/shop, /de/shop/bandfoerderer/abmessungen
                foreach (AddressLanguage::getPathWords() as $languageTag => $word) {
                    Route::any('/' . $word . '/' . $storefront, [CbxController::class, 'page'])
                        ->defaults(AddressLanguage::ROUTE_DEFAULT, $languageTag)
                        ->name('cbx.storefront.' . $word);

                    if (ShopPage::isReadable()) {
                        Route::any('/' . $word . '/' . $storefront . '/{path}', [CbxController::class, 'pageByPath'])
                            ->where('path', '.+')
                            ->defaults(AddressLanguage::ROUTE_DEFAULT, $languageTag)
                            ->name('cbx.storefront.' . $word . '.path');
                    }
                }

                // The same on every platform, so not a setting: whoever calls these addresses has stored them.
                // What each one means is the core's to say (EndpointAddresses).
                Route::any('/' . EndpointAddresses::FIRST_WORD . '/{rest?}', [CbxController::class, 'endpoint'])->where('rest', '.*')->name('cbx.endpoint');

                // With the language in front, for an address a person is given and passes on: the short link
                // to a configuration (/de/cbx-api/c/k3v9...) opens it in the language it was made in
                foreach (AddressLanguage::getPathWords() as $languageTag => $word) {
                    Route::any('/' . $word . '/' . EndpointAddresses::FIRST_WORD . '/{rest?}', [CbxController::class, 'endpoint'])
                        ->where('rest', '.*')
                        ->defaults(AddressLanguage::ROUTE_DEFAULT, $languageTag)
                        ->name('cbx.endpoint.' . $word);
                }
            });

        // The back office: one address for its screens and for what their scripts ask, behind the staff's sign-in.
        // The sign-in's own forms keep Laravel's token.
        $backOffice = Area::getBackOfficePath();

        Route::middleware((array) config('cbx.routes.middleware'))->group(static function () use ($backOffice): void {
            Route::get($backOffice . '/sign-in', [StaffSignInController::class, 'show'])->name('cbx.staff.sign-in');
            Route::post($backOffice . '/sign-in', [StaffSignInController::class, 'signIn']);
            Route::post($backOffice . '/sign-in/confirm', [StaffSignInController::class, 'confirm'])->name('cbx.staff.sign-in.confirm');
            Route::post($backOffice . '/sign-in/passkey-options', [StaffSignInController::class, 'passkeyOptions'])->name('cbx.staff.sign-in.passkey-options');
            Route::post($backOffice . '/sign-in/passkey', [StaffSignInController::class, 'passkey'])->name('cbx.staff.sign-in.passkey');
            Route::match(['get', 'post'], $backOffice . '/sign-in/help', [StaffSignInController::class, 'help'])->name('cbx.staff.sign-in.help');
            Route::post($backOffice . '/sign-in/cancel', [StaffSignInController::class, 'cancel'])->name('cbx.staff.sign-in.cancel');
            Route::post($backOffice . '/sign-out', [StaffSignInController::class, 'signOut'])->name('cbx.staff.sign-out');
        });

        // A test system's stand-ins and receiver: never on a shop
        if (config('cbx.test_routes') === true) {
            Route::middleware((array) config('cbx.routes.middleware'))
                ->withoutMiddleware(PreventRequestForgery::class)
                ->group(static function (): void {
                    Route::any('/' . LaravelTestPaths::FIRST_WORD . '/mock/{name}', [TestRoutesController::class, 'mock'])->name('cbx.test.mock');
                    Route::any('/' . LaravelTestPaths::FIRST_WORD . '/receiver', [TestRoutesController::class, 'receiver'])->name('cbx.test.receiver');
                    Route::any('/' . LaravelTestPaths::FIRST_WORD . '/customization/{path}', [TestRoutesController::class, 'customization'])
                        ->where('path', '[A-Za-z0-9_\-/]+')->name('cbx.test.customization');
                });
        }

        // The staff's own page for their sign-in (password, app, backup codes, passkeys): behind the same door,
        // with Laravel's token on its forms
        Route::middleware([...(array) config('cbx.routes.middleware'), EnterBackOffice::class])->group(static function () use ($backOffice): void {
            Route::get($backOffice . '/security', [StaffSecurityController::class, 'show'])->name('cbx.staff.security');
            Route::post($backOffice . '/security/{action}', [StaffSecurityController::class, 'act'])->name('cbx.staff.security.act');
        });

        Route::middleware([KeepBrowsersSession::class, ...(array) config('cbx.routes.middleware'), EnterBackOffice::class])
            ->withoutMiddleware(PreventRequestForgery::class)
            ->group(static function () use ($backOffice): void {
                Route::any($backOffice, [CbxController::class, 'backOffice'])->name('cbx.back-office');
            });

        // /llms.txt and the few addresses below /.well-known that are CBX's, each by its name: every other
        // address there stays the application's. Without the group `web`: machines read these, some may be
        // kept by caches, and Laravel's session would put a cookie on each and make it private.
        foreach ((new EndpointAddresses())->getRootDocuments() as $document) {
            Route::get('/' . $document, [CbxController::class, 'endpoint']);
        }
    }

    /**
     * CBX hears of users the application stores or deletes itself: the events of the model behind the guard
     * of the shop's customers. Named by the class's name, so the model is not loaded for it.
     */
    protected function addAccountEvents(): void
    {
        // Always: a sign-in is noted in its session, and an account with an authenticator app is kept to the
        // sign-in pages that ask for the second step. What CBX's customer records hear of depends on `sync`.
        Event::listen(Login::class, fn (Login $event) => $this->app->make(AccountEvents::class)->onSignedIn($event));

        if (!config('cbx.accounts.sync', true)) {
            return;
        }

        $guard = Value::text(config('cbx.accounts.guard') ?? config('auth.defaults.guard'));
        $model = config('auth.providers.' . Value::text(config('auth.guards.' . $guard . '.provider')) . '.model');

        if (!\is_string($model) || $model === '') {
            return;
        }

        Event::listen('eloquent.saved: ' . $model, fn (Model $user) => $this->app->make(AccountEvents::class)->onSaved($user));
        Event::listen('eloquent.deleted: ' . $model, fn (Model $user) => $this->app->make(AccountEvents::class)->onDeleted($user));
    }

    /**
     * CBX's jobs of the server in Laravel's scheduler: one entry every minute, CBX knows which job is due.
     * It needs `php artisan schedule:run` every minute, as every scheduled task of the application does.
     */
    protected function addScheduledJobs(): void
    {
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->call(function (): void {
                // A command of the store; a waiting update of the database is left to the deployment
                $this->app->make(Runner::class)->declareCommand();
                Cbx::boot($this->app->make(LaravelHost::class));

                try {
                    Cbx::get(JobRunner::class)->runDue('laravel-scheduler');
                } finally {
                    Cbx::get(Kernel::class)->forgetRequest();
                }
            })->name('cbx-jobs')->everyMinute()->withoutOverlapping();
        });
    }

    /**
     * Every command of CBX as a command of artisan, under the name it has on every platform (configbox:migrate),
     * each with --live-site for the address of another store (Console\StoreAddressOption).
     */
    protected function addCommands(): void
    {
        Artisan::starting(function (Artisan $artisan): void {
            $host = $this->app->make(LaravelHost::class);
            $commands = new SymfonyCommands($host->getCustomizationDir(), static fn () => Cbx::boot($host), LaravelHost::getCommandLine());

            $words = $_SERVER['argv'] ?? [];

            $address = $this->app->make(StoreAddressOption::class);

            foreach ($commands->getAllFor(\is_array($words) ? $words : []) as $command) {
                $address->addTo($command);
                $artisan->add($command);
            }
        });

        Event::listen(CommandStarting::class, [StoreAddressOption::class, 'onStarting']);

        // CBX's updates at the end of `php artisan migrate`, also when the application had nothing to migrate
        Event::listen(CommandStarting::class, fn (CommandStarting $event) => $this->app->make(UpdatesWithMigrate::class)->onCommandStarting($event));
        Event::listen(
            [MigrationsEnded::class, NoPendingMigrations::class],
            fn (MigrationEvent $event) => $this->app->make(UpdatesWithMigrate::class)->handle($event),
        );
    }
}
