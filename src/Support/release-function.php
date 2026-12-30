<?php

declare(strict_types=1);

use Rovexo\CbxLaravel\Support\Release;

/**
 * CBX's hook for what follows the version in the addresses of scripts and styles (ConfigboxViewHelper). Declared
 * by Support\Release::offer() only where no file of the store has declared it.
 */
function getReleaseNumber(): string
{
    return app(Release::class)->get();
}
