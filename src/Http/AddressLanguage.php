<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use Rovexo\CbxLaravel\Support\Value;

/**
 * The language in the address of a page of the shop: every language of `languages` in config/cbx.php but the
 * first one has a word before the shop's path (/de/shop), the first one has none (/shop). With
 * `routes.language_in_path` off, the address names the language in its query instead (/shop?lang=de).
 *
 * Read from the configuration alone, so the routes can be made before CBX is started.
 */
class AddressLanguage
{
    /** The route's default that says which language the address names: its tag (de-DE) */
    public const ROUTE_DEFAULT = 'cbx_language';

    public static function isInPath(): bool
    {
        return (bool) config('cbx.routes.language_in_path', true);
    }

    /**
     * The store's languages: `languages` of config/cbx.php, then what `further_languages` names for this site
     * (tag=name, with commas). A tag that is listed twice keeps its first name.
     *
     * @return array<string, string> tag => the name people read
     */
    public static function getLanguages(): array
    {
        $languages = [];

        foreach ((array) config('cbx.languages', []) as $tag => $name) {
            if (\is_string($tag) && \is_string($name)) {
                $languages[$tag] = $name;
            }
        }

        foreach (\explode(',', Value::text(config('cbx.further_languages'))) as $pair) {
            [$tag, $name] = \array_map(trim(...), \explode('=', $pair, 2) + [1 => '']);

            if (\preg_match('/^[a-z]{2,3}-[A-Z]{2}$/', $tag) === 1 && !isset($languages[$tag])) {
                $languages[$tag] = ($name !== '') ? $name : $tag;
            }
        }

        return $languages;
    }

    /**
     * @return array<string, string> The word of every language of the list for an address, by tag: de-DE => de.
     *                               Of two languages with the same first part the first keeps the short word and
     *                               the later one gets its whole tag (fr-FR => fr, fr-CA => fr-ca), so that a
     *                               language added later never changes the addresses a store has
     */
    public static function getCodes(): array
    {
        $codes = [];

        foreach (\array_keys(static::getLanguages()) as $tag) {
            $short = \strtolower(\explode('-', $tag)[0]);
            $codes[$tag] = \in_array($short, $codes, true) ? \strtolower($tag) : $short;
        }

        return $codes;
    }

    public static function getMainTag(): string
    {
        return \array_key_first(static::getCodes()) ?? 'en-GB';
    }

    /**
     * @param string $asked A tag or a word of an address, in any case: de-DE, de_DE, de
     * @return string The language's tag; '' when the list has no such language
     */
    public static function getTagOf(string $asked): string
    {
        $asked = \strtolower(\str_replace('_', '-', $asked));

        if ($asked === '') {
            return '';
        }

        foreach (static::getCodes() as $tag => $code) {
            if ($asked === \strtolower($tag) || $asked === $code) {
                return $tag;
            }
        }

        return '';
    }

    /**
     * @return array<string, string> The words before the shop's path, by tag: de-DE => de. Without the main
     *                               language; empty when the path names no language
     */
    public static function getPathWords(): array
    {
        if (!static::isInPath()) {
            return [];
        }

        $codes = static::getCodes();
        unset($codes[static::getMainTag()]);

        return $codes;
    }

    /**
     * @return string What stands before the shop's path for that language: /de; '' for the main language,
     *                an unknown one, and when the path names no language
     */
    public static function getPathPrefix(string $languageTag): string
    {
        $word = static::getPathWords()[$languageTag] ?? '';

        return ($word === '') ? '' : '/' . $word;
    }

    /**
     * @return string The tag of the language this request's address names in its path; '' when it names none
     */
    public static function getTagOfPath(): string
    {
        if (!app()->bound('request')) {
            return '';
        }

        $route = request()->route();
        $tag = \is_object($route) ? ($route->defaults[self::ROUTE_DEFAULT] ?? '') : '';

        return \is_string($tag) ? $tag : '';
    }
}
