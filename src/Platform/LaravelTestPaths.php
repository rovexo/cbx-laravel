<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Framework\Platform\TestPaths;

/**
 * Where the stand-ins of a test system answer. Laravel serves only public/, so the component's build/ folder
 * cannot be called directly: the package has routes for them (TestRoutesController), and only while
 * `test_routes` in config/cbx.php is on. CBX gets this service only then.
 */
class LaravelTestPaths implements TestPaths
{
    public const FIRST_WORD = 'cbx-test';

    public function getAiMockPath(): string
    {
        return '/' . self::FIRST_WORD . '/mock/ai?p=';
    }

    public function getLicenceMockPath(): string
    {
        return '/' . self::FIRST_WORD . '/mock/licence?p=';
    }

    public function getViesMockPath(): string
    {
        return '/' . self::FIRST_WORD . '/mock/vies?p=/check-vat-number';
    }

    public function getTestReceiverPath(): string
    {
        return '/' . self::FIRST_WORD . '/receiver?';
    }
}
