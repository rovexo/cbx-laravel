<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Console;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputOption;

/**
 * `--live-site=https://www.example.com` on every command of CBX: the address of the store for this one call,
 * where it is another than the application's (an export for the live store, written on the staging server).
 * The same option under the same name as on Joomla's console, which CBX's own help and messages name; here
 * the address is otherwise CBX_URL or APP_URL, and `CBX_URL=... php artisan ...` does the same.
 *
 * It says which addresses a command writes, not which installation runs it: the licence stays with the
 * address the store is known by (Rovexo\CbxCore\Store\Licence\InstallationAddress).
 */
class StoreAddressOption
{
    public const NAME = 'live-site';

    public function addTo(Command $command): void
    {
        if ($command->getDefinition()->hasOption(static::NAME)) {
            return;
        }

        $command->addOption(static::NAME, null, InputOption::VALUE_REQUIRED, 'The address of the store for this call, where it is not the application\'s own: https://www.example.com');
    }

    /**
     * Before a command runs: the address it was given becomes the store's for this process. Commands of the
     * application's own do not know the option and refuse it themselves.
     */
    public function onStarting(CommandStarting $event): void
    {
        $address = $event->input->getParameterOption('--' . static::NAME, null);

        if ($address === null || $address === false) {
            return;
        }

        if (!\is_string($address) || !$this->isAddress($address)) {
            throw new InvalidOptionException('--' . static::NAME . ' takes the whole address of the store, like https://www.example.com');
        }

        $address = \rtrim($address, '/');

        config(['cbx.url' => $address]);
        URL::useOrigin($address);
    }

    protected function isAddress(string $address): bool
    {
        return \preg_match('#^https?://[^/\s?\#]+(/[^\s?\#]*)?$#i', $address) === 1;
    }
}
