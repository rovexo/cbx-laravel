# CBX for Laravel

CBX is a product configurator with a shop. Your customers answer questions about a product, see the price at once
and order or ask for a quote. This package runs CBX inside your own Laravel application: the configurator, cart,
checkout, quotes, orders and a back office. Your application's users are the shop's customers, and the shop's pages
appear in your Blade layout.

- Website and licences: [cbx-configurator.com](https://www.cbx-configurator.com)
- Documentation: [docs.cbx-configurator.com](https://docs.cbx-configurator.com)

CBX itself is the package [rovexo/cbx-lib](https://packagist.org/packages/rovexo/cbx-lib). Composer installs it together
with this one, so please do not require it yourself.

## Requirements

| | |
|---|---|
| Laravel | 13 |
| PHP | 8.3 or later, served by php-fpm. Tested on 8.4 |
| ionCube Loader | 14 for PHP 8.3, 15 for PHP 8.4, 15.5 for PHP 8.5 |
| Database | MySQL 8 or MariaDB 10.6, or later. No other database |
| Files | a local disk for `storage/cbx` |

Install the ionCube Loader first, for the web server's PHP **and** for the command line's. `php -v` has to name the
"ionCube PHP Loader". The loader is free.

CBX needs a licence key to run. You get one, also for a trial, on [cbx-configurator.com](https://www.cbx-configurator.com).

## Install

Make a backup of the database first. Your application has to use MySQL or MariaDB (`DB_CONNECTION=mysql` in `.env`),
and `APP_URL` has to be the address the site is opened under. In the application's folder:

```bash
composer require rovexo/cbx-laravel --with-all-dependencies
php artisan cbx:host:install
php artisan cbx:account:create you@your-store.example --administrator
```

- `cbx:host:install` makes the folders CBX writes into, the links into `public/`, the tables for the staff's roles and
  CBX's own tables. It ends with a check of what CBX needs and says what is missing. You can run it again at any time.
- `cbx:account:create` makes the first account for the back office and asks for its password.

Then open `/cbx-admin`, sign in and enter the licence key. The setup assistant leads through what a store needs before it
can sell. The shop is at `/shop`.

## Update

Make a backup of the database and of `storage/cbx` first, and read the notes of the
[new release](https://github.com/rovexo/cbx-laravel/releases).

```bash
php artisan down
composer update rovexo/cbx-laravel rovexo/cbx-lib --with-all-dependencies
php artisan cbx:host:install
php artisan view:clear
php artisan up
```

Always name both packages in `composer update`: they are released together, and this package requires exactly the
version of CBX it was built with. `cbx:host:install` brings CBX's tables up to date; a page view never does. A
deployment that runs `php artisan migrate` needs no line more, because `migrate` runs it at its end.

Never install an older version over a newer database. The way back is the backup.

## Remove

```bash
composer remove rovexo/cbx-laravel rovexo/cbx-lib
```

This takes the code away. The data stays: CBX's tables, `storage/cbx`, `public/cbx`, `cbx/customization` and the roles.
Remove them by hand when the store is really gone, after a backup.

## For developers

The documentation's pages on Laravel (quickstart, platform guide, configuration, deployment, extending, troubleshooting)
are also in the installed package: `vendor/rovexo/cbx-lib/docs/platform/laravel/`. The platform guide's section
"Who answers which contract" says which class of this package answers which of CBX's contracts today, and which you can
replace in `config/cbx.php`.

## Changes a store notices

[CHANGELOG.md](CHANGELOG.md) has the changes of every release. What an update changes for your own code is in the
documentation, under "Breaking changes".

## Licence

CBX for Laravel is proprietary software of CBCRV LLC, see [LICENSE](LICENSE). The terms are at
[cbx-configurator.com/en/terms](https://www.cbx-configurator.com/en/terms).
