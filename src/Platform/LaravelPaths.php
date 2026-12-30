<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Framework\Platform\Standalone\StandalonePaths;
use Rovexo\CbxLaravel\Support\Value;

/**
 * Where CBX's folders are in a Laravel application, and the address of those a browser may fetch.
 *
 * Laravel serves public/ alone. What CBX writes is in the data folder (storage/cbx); `php artisan
 * cbx:host:install` links the component's assets and the two public data folders into public/cbx.
 */
class LaravelPaths extends StandalonePaths
{
    public function getDirCustomizationSettings(): string
    {
        return $this->getDirDataStore() . '/private/settings';
    }

    public function getDirDataStore(): string
    {
        return $this->settings->rootDir . '/store';
    }

    public function getDirDataCustomer(): string
    {
        return $this->settings->rootDir . '/customer';
    }

    protected function getUrlOf(string $folder): string
    {
        // assets, data/store, data/customer, data/customization
        return $this->getUrlBaseAssets() . '/' . \trim(Value::text(config('cbx.public_dir')), '/') . '/' . \preg_replace('#^data/#', '', $folder);
    }
}
