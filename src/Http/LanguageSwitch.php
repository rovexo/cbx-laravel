<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\PageAddresses;
use Rovexo\CbxCore\Framework\Http\WrittenAddress;
use Rovexo\CbxCore\Framework\Texts\Languages;
use Rovexo\CbxLaravel\Runner;
use Rovexo\CbxLaravel\Support\Value;

/**
 * The links from a page of the shop to the same page in the store's other languages, for the part
 * `cbx::parts.languages` and for an application's own layout: app(LanguageSwitch::class)->getLinks($language).
 */
class LanguageSwitch
{
    /**
     * @param string $currentTag The language of the page that is shown: de-DE
     * @return list<array{tag: string, code: string, name: string, url: string, current: bool}> One per language
     *         the store shows, in the order of `languages` in config/cbx.php; empty for a store with one language
     */
    public function getLinks(string $currentTag): array
    {
        $codes = AddressLanguage::getCodes();
        $active = $this->getActiveTags();

        if ($active !== null) {
            // What the store shows: the languages ticked in CBX's settings. The page's own language stays in any case
            $codes = \array_filter($codes, static fn (string $tag): bool => $tag === $currentTag || \in_array($tag, $active, true), ARRAY_FILTER_USE_KEY);
        }

        if (\count($codes) < 2) {
            return [];
        }

        $names = AddressLanguage::getLanguages();
        $query = $this->getQueryOfSamePage();
        $links = [];

        foreach ($codes as $tag => $code) {
            $links[] = [
                'tag' => $tag,
                'code' => $code,
                'name' => Value::text($names[$tag] ?? $tag),
                'url' => $this->getAddress($tag, $query),
                'current' => $tag === $currentTag,
            ];
        }

        return $links;
    }

    /**
     * @return list<string>|null The tags of the languages that are ticked in CBX's settings; null where CBX was not
     *                           started for this request (a page of the application), and every language is listed
     */
    protected function getActiveTags(): ?array
    {
        if (!app(Runner::class)->isInRequest()) {
            return null;
        }

        return \array_values(\array_map(strval(...), Languages::getActiveLanguageTags()));
    }

    /**
     * What the address of the page in another language keeps of this one's query. On a page that is not the
     * shop's (a view of CBX inside a page of the application), the links lead to the shop's first page.
     *
     * @return array<array-key, mixed>
     */
    protected function getQueryOfSamePage(): array
    {
        $request = request();

        if (!$request->routeIs('cbx.storefront', 'cbx.storefront.*')) {
            return [];
        }

        // A readable address has its page in its words, not in its query
        $query = ShopPage::getParameters($request);
        unset($query['lang'], $query['option']);

        // A task is done once: the other language gets the page it led to, not the task again
        return isset($query['task']) ? \array_intersect_key($query, ['view' => true]) : $query;
    }

    /**
     * @param array<array-key, mixed> $query
     */
    protected function getAddress(string $languageTag, array $query): string
    {
        $written = $this->getWords($languageTag, $query);

        if ($written !== null) {
            return request()->getBaseUrl() . ShopPage::getAddress($languageTag, $written->path, $written->query);
        }

        // The plain address: the shop sends it on to the page's words in that language
        return request()->getBaseUrl() . ShopPage::getAddress($languageTag, '', $query);
    }

    /**
     * The page's address in words in that language (/de/shop/haendlersuche), as CBX writes its own links.
     *
     * @param array<array-key, mixed> $query
     * @return WrittenAddress|null null: the plain address (CBX is not started, readable addresses are off, a page
     *                             without words)
     */
    protected function getWords(string $languageTag, array $query): ?WrittenAddress
    {
        if ($query === [] || !ShopPage::isReadable() || !app(Runner::class)->isInRequest()) {
            return null;
        }

        return Cbx::get(PageAddresses::class)->write('index.php?' . \http_build_query($query, '', '&', PHP_QUERY_RFC3986), $languageTag);
    }
}
