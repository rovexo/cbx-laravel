<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use Illuminate\Http\Request;
use Rovexo\CbxLaravel\Support\Value;

/**
 * The page of the shop a request shows, for the application's own layout (a menu's current entry, the same
 * page in another language): a readable address has no `view` in its query, so the query alone does not say.
 */
class ShopPage
{
    /** The request attribute CbxController keeps the parameters of a readable address in */
    public const ATTRIBUTE = 'cbx.page';

    /** Whether a page's address is made of words (config `routes.readable`) */
    public static function isReadable(): bool
    {
        return config('cbx.routes.readable') !== false;
    }

    /**
     * @return array<array-key, mixed> What the request asks the shop for: view, prod_id, tab ... - the words of a
     *                                 readable address first, then the query
     */
    public static function getParameters(?Request $request = null): array
    {
        $request ??= request();
        $read = $request->attributes->get(static::ATTRIBUTE);

        return (\is_array($read) ? $read : []) + $request->query();
    }

    /**
     * @return string The view the request asks for in small letters; '' for none (the shop's first page)
     */
    public static function getView(?Request $request = null): string
    {
        $view = static::getParameters($request)['view'] ?? '';

        return \is_string($view) ? \strtolower($view) : '';
    }

    /**
     * The address of a page of the shop below the application's base: /de/shop/kasse/zahlung/9?payment=cancelled.
     *
     * @param string                  $path  The words of a readable address joined by "/"; '' for none
     * @param array<array-key, mixed> $query
     */
    public static function getAddress(string $languageTag, string $path = '', array $query = []): string
    {
        if (!AddressLanguage::isInPath() && $languageTag !== '' && $languageTag !== AddressLanguage::getMainTag()) {
            $query['lang'] = AddressLanguage::getCodes()[$languageTag] ?? $languageTag;
        }

        $address = AddressLanguage::getPathPrefix($languageTag) . '/' . \trim(Value::text(config('cbx.routes.storefront')), '/');

        if ($path !== '') {
            $address .= '/' . \implode('/', \array_map('rawurlencode', \explode('/', $path)));
        }

        $query = \http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return $address . (($query === '') ? '' : '?' . $query);
    }
}
