<?php

/*
 * CBX for Laravel. Values only: the file has to survive `php artisan config:cache`.
 */
return [

    // The CBX component. Composer puts it into vendor/; a development checkout names its folder in CBX_DIR.
    'component_dir' => env('CBX_DIR', base_path('vendor/rovexo/cbx-lib')),

    // What follows the version in the addresses of CBX's scripts and styles, so that browsers fetch them again
    // after a deployment: a build number, a commit, a date. null: the commit of the component's checkout where it
    // is one, nothing for a package as Composer unpacks it. false: the store's customization folder declares
    // getReleaseNumber() itself.
    'release' => env('CBX_RELEASE'),

    // A PHP warning or notice in CBX's own code (the component, the store's customization folder): `log` writes
    // it to the application's log and answers the page, as the other platforms do; `throw` leaves it to Laravel,
    // which makes an error page of it.
    'warnings' => env('CBX_WARNINGS', 'log'),

    // The database connection CBX signs in with (a name of config/database.php, MySQL or MariaDB); null takes
    // the application's default. CBX opens a connection of its own with these credentials, and its tables get
    // the connection's prefix: cbx_..., or shop_cbx_... with the prefix shop_.
    'connection' => env('CBX_CONNECTION'),

    // The store's address without a slash at its end; null takes APP_URL. Mails, scheduled jobs and the
    // licence use it, so it has to be the address visitors see.
    'url' => env('CBX_URL'),

    // Further host names the store answers on, beside the one of its address (a public name beside a local
    // one, a second domain). A request under one of them gets its links and its sign-in under that name. The
    // licence stays one: it is for the store's main address, under whichever name a request arrives. Only
    // names listed here count: the Host header alone never changes an address.
    'further_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('CBX_FURTHER_HOSTS', ''))))),

    // The languages of the store by their tag, with the name people read. The first is the main one.
    // What the store shows is what is ticked in CBX's settings (Active languages); this list is what can be ticked.
    'languages' => [
        'en-GB' => 'English',
        'de-DE' => 'Deutsch',
    ],

    // More languages for one site, without a change of this file: CBX_FURTHER_LANGUAGES="fr-FR=Français,it-IT=Italiano".
    // They come after the list above. For a site that differs from the code: a test system, a store in a pilot.
    'further_languages' => (string) env('CBX_FURTHER_LANGUAGES', ''),

    // The application's locale on CBX's addresses (the shop, the endpoint, the back office). follow: the application
    // is told the language of the page (app()->setLocale()), so that the texts of its layout, its dates and the mails
    // of its listeners are in the same one. names: what the application calls a language, where the package cannot
    // tell: 'de-DE' => 'de_AT'. Without a name it is the application's present or fallback locale where that means
    // the language already, else the name it has texts under (lang/de_DE, lang/de-DE, lang/de), else the short word (de).
    'locale' => [
        'follow' => (bool) env('CBX_FOLLOW_LOCALE', true),
        'names' => [],
    ],

    // Where the store's own templates, classes, texts and styles are. It need not exist.
    'customization_dir' => env('CBX_CUSTOMIZATION_DIR', base_path('cbx/customization')),

    // Where CBX writes: cache, temporary files, logs, and the data of the store and of its customers.
    // Outside of vendor/ and outside of public/; `php artisan cbx:host:install` links what a browser may fetch.
    'data_dir' => env('CBX_DATA_DIR', storage_path('cbx')),

    // The folder below public/ in which the links to assets and public data are, and so their address.
    'public_dir' => 'cbx',

    // Columns of the users table for what CBX likes to know of an account and Laravel's own table does not hold.
    // null: there is none, and CBX shows that account times in the store's zone and no last sign-in.
    // `php artisan vendor:publish --tag=cbx-user-columns` brings a migration that adds them; an application
    // that has its own (a `timezone` already) names those.
    'user_columns' => [
        // The language the person reads, as a tag (de-DE): written when they choose one in CBX
        'language' => null,
        // Their time zone, an IANA name (Europe/Vienna): read
        'timezone' => null,
        // When they last signed in at the accounts' guard: written by the package at every sign-in, and read
        'last_sign_in' => null,
        // Whether the account is kept from signing in: a yes/no column or a moment (`blocked_at`), read. Such an
        // account is refused at every sign-in at the accounts' guard and signed out at its next request; CBX
        // names it as blocked, asks it for nothing and leaves it out where it looks for people.
        'blocked' => null,
    ],

    // The customers of the shop are the application's users. The guard they sign in at: null for the
    // default guard of config/auth.php. It has to be a session guard with an Eloquent model.
    'accounts' => [
        'guard' => env('CBX_GUARD'),

        // CBX keeps a customer record for a user. true: it hears of every user the application stores or
        // deletes (the model's events). false: only of those who sign in or register on CBX's own pages.
        'sync' => env('CBX_ACCOUNT_SYNC', true),

        // An account with an authenticator app signs in where the second step is asked (CBX's sign-in page, the
        // staff's). true: the application's own sign-in form refuses such an account. false: only when that form
        // asks for the second step itself.
        'guard_own_form' => true,
    ],

    'routes' => [
        // The address of the shop's pages: /shop?view=cart
        'storefront' => 'shop',
        // true: a page in another language than the main one names it before the shop's path (/de/shop?view=cart),
        // and an address that names it in its query (/shop?lang=de) is sent on to that one. false: the query alone.
        'language_in_path' => true,
        // true: a page's address is made of words below the shop's path (/shop/belt-conveyor/dimensions, /de/shop/kasse),
        // and the plain address of such a page (/shop?view=cart) is sent on to it. false: the view in the query only.
        'readable' => true,
        // The address of the back office: /cbx-admin
        'back_office' => 'cbx-admin',
        // Middleware of the shop's pages and of the endpoints. Laravel's own form token is left out for
        // both by the package: CBX checks a token of its own.
        'middleware' => ['web'],
    ],

    // Classes of your own for what the host answers to CBX (how mail is sent, who the customers are, the
    // addresses): the contract and your class, which usually extends the package's. The contracts are in the
    // platform guide ("Who answers which contract").
    'host_services' => [
        // \Rovexo\CbxCore\Framework\Platform\Mailer::class => \App\Cbx\Mailer::class,
    ],

    // The Blade view around a page of CBX. Publish cbx::layout and change it, or name the application's
    // own layout: it has to print what the published one prints in the head and before </body>.
    'layout' => 'cbx::layout',
    // What a person reads when CBX refuses a page (403, 404, 410), inside that layout or the back office's frame
    'unavailable_view' => 'cbx::unavailable',

    // A test system only: routes for the component's stand-ins (licence server, AI model, VAT check) and the
    // test controller's receiver, below /cbx-test. Leave it off on a shop. Only true, or 1 (what
    // PHPUnit makes of true in a phpunit.xml), switches them on.
    'test_routes' => in_array(env('CBX_TEST_ROUTES', false), [true, '1'], true),

    // CBX's database updates run at the end of `php artisan migrate` (with the folders and links of
    // cbx:host:install), so a deployment needs no step of its own for the shop. false: you run
    // `php artisan cbx:host:install` yourself after every update of CBX.
    'updates' => [
        'with_migrate' => (bool) env('CBX_UPDATES_WITH_MIGRATE', true),
        // A test run migrates over and over, and often SQLite: not there, unless your tests wipe CBX's database
        // too (`migrate:fresh` on MySQL) and want its tables made again
        'in_tests' => (bool) env('CBX_UPDATES_IN_TESTS', false),
    ],

    // CBX's mails go out through Laravel's mailer. null: the application's default mailer; or the name of one of
    // `mail.mailers`.
    'mail' => [
        'mailer' => env('CBX_MAILER'),

        // true: a mail waits in the application's queue and a worker sends it (php artisan queue:work), so an
        // order or a quote does not wait for the mail server. CBX is then told "taken" at once; a mail that
        // cannot leave is tried again and ends among Laravel's failed jobs. The worker needs the same disk as
        // the web server: the files of a waiting mail are kept under CBX's data folder (tmp/mail-queue).
        'queue' => (bool) env('CBX_MAIL_QUEUE', false),
        // null: the application's default connection and queue
        'queue_connection' => env('CBX_MAIL_QUEUE_CONNECTION'),
        'queue_name' => env('CBX_MAIL_QUEUE_NAME'),
        'tries' => (int) env('CBX_MAIL_TRIES', 3),
        'backoff' => (int) env('CBX_MAIL_BACKOFF', 60),
        // The job a worker runs; a class of yours gets the Mail\OutgoingMail in its constructor
        'job' => \Rovexo\CbxLaravel\Mail\SendCbxMail::class,
    ],

    // The back office (/cbx-admin). Its frame is the package's side bar with CBX's menu and the bar above; an
    // application with a back-office layout of its own names it here and may switch the frame off, CBX then prints
    // its menu in a column beside the screen.
    'back_office_layout' => 'cbx::back-office',
    'back_office_frame' => true,
    'staff_sign_in_view' => 'cbx::staff-sign-in',
    // The staff's own page for their sign-in, inside the back office: /cbx-admin/security
    'staff_security_view' => 'cbx::staff-security',
];
