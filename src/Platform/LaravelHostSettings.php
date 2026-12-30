<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Composer\InstalledVersions;
use DateTimeZone;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneHostSettings;
use Rovexo\CbxLaravel\CbxServiceProvider;
use Rovexo\CbxLaravel\Support\Value;

/**
 * What CBX asks about the website system: its own version and Laravel's, and the application's time zone
 * (`timezone` in config/app.php). The rest (the shop's name, the secret, debug) arrives with the
 * settings LaravelHost reads.
 */
class LaravelHostSettings extends StandaloneHostSettings
{
    /**
     * The version of CBX: the installed package's, or this package's own where the component is no package (a
     * checkout beside the application).
     */
    public function getApplicationVersion(): string
    {
        $version = InstalledVersions::isInstalled('rovexo/cbx-lib') ? Value::text(InstalledVersions::getPrettyVersion('rovexo/cbx-lib')) : '';

        return (\preg_match('/^v?(\d+\.\d+(\.\d+)*)/', $version, $parts) === 1) ? $parts[1] : CbxServiceProvider::VERSION;
    }

    /**
     * @return string Laravel's version as far as it matters: 13.4
     */
    public function getVersionShort(): string
    {
        $parts = \explode('.', app()->version());

        return $parts[0] . '.' . ($parts[1] ?? '0');
    }

    public function getSiteTimezoneName(): string
    {
        $name = Value::text(config('app.timezone'));

        return \in_array($name, DateTimeZone::listIdentifiers(), true) ? $name : parent::getSiteTimezoneName();
    }
}
