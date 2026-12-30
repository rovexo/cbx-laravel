<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

/**
 * Which part of CBX a request of Laravel is for. The middleware of the back office's route writes it into the
 * request's attributes; LaravelUrls reads it, and so CBX knows where it is (Urls::isAdminArea()).
 */
class Area
{
    public const ATTRIBUTE = 'cbx.area';
    public const BACK_OFFICE = 'back_office';

    public static function isBackOffice(): bool
    {
        return app()->bound('request') && request()->attributes->get(self::ATTRIBUTE) === self::BACK_OFFICE;
    }

    /**
     * The path of the back office below the website's address: /cbx-admin
     */
    public static function getBackOfficePath(): string
    {
        $path = config('cbx.routes.back_office');

        return '/' . \trim(\is_string($path) ? $path : 'cbx-admin', '/');
    }
}
