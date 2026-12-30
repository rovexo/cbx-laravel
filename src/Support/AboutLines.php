<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Support;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;
use Rovexo\CbxCore\Framework\Runtime;
use Rovexo\CbxCore\Framework\Updates\Updates;
use Rovexo\CbxLaravel\CbxServiceProvider;
use Rovexo\CbxLaravel\Http\AddressLanguage;
use Rovexo\CbxLaravel\Http\ApplicationLocale;
use Rovexo\CbxLaravel\Http\Area;
use Rovexo\CbxLaravel\LaravelHost;
use Throwable;

/**
 * What `php artisan about` says of CBX: its version, where its folders and addresses are, its languages, and
 * whether its database is up to date. Read from the configuration; only the last line starts CBX, and says
 * why where it could not.
 */
class AboutLines
{
    public function __construct(protected LaravelHost $host, protected Release $release, protected ApplicationLocale $locale)
    {
    }

    /**
     * @return array<string, string> What is told => its value, in the order of the list
     */
    public function get(): array
    {
        $release = $this->release->get();
        $storefront = '/' . \trim(Value::text(config('cbx.routes.storefront')), '/');

        return [
            'Version' => CbxServiceProvider::VERSION . (($release !== '') ? ' (' . $release . ')' : ''),
            'Store' => LaravelHost::getMainUrl() . $storefront,
            'Back office' => LaravelHost::getMainUrl() . '/' . \ltrim(Area::getBackOfficePath(), '/'),
            'Languages' => \implode(', ', \array_keys(AddressLanguage::getLanguages())),
            'Locale follows the page' => $this->locale->isFollowing() ? 'yes' : 'no',
            'Component' => $this->toShortPath(Value::text(config('cbx.component_dir'))),
            'Data' => $this->toShortPath(Value::text(config('cbx.data_dir'))),
            'Customization' => $this->toShortPath($this->host->getCustomizationDir()),
            'Database updates' => $this->getUpdates(),
        ];
    }

    /**
     * Whether CBX's database is at the version of its files. Asks only: nothing is applied here.
     */
    protected function getUpdates(): string
    {
        if (!\is_file(\rtrim(Value::text(config('cbx.component_dir')), '/') . '/src/autoload.php')) {
            return 'the component is not installed';
        }

        try {
            Runtime::declare(console: true, trusted: true);
            Runtime::applyUpdatesAtBoot(false);
            Cbx::boot($this->host);

            try {
                $updates = Cbx::get(Updates::class);
                \assert($updates instanceof Updates);

                return $updates->isUnfinished() ? 'PENDING - run php artisan configbox:migrate' : 'up to date';
            } finally {
                Cbx::get(Kernel::class)->forgetRequest();
            }
        } catch (Throwable $problem) {
            return 'not known: ' . $problem->getMessage();
        }
    }

    /**
     * @return string The folder as seen from the application's own, where it is inside
     */
    protected function toShortPath(string $folder): string
    {
        $folder = \rtrim($folder, '/');
        $base = \rtrim(base_path(), '/') . '/';

        return \str_starts_with($folder . '/', $base) ? \substr($folder, \strlen($base)) : $folder;
    }
}
