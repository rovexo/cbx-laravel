<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\EndpointAddresses;
use Rovexo\CbxCore\Framework\Http\PageAddresses;
use Rovexo\CbxCore\Framework\Http\WrittenAddress;
use Rovexo\CbxCore\Framework\Platform\Languages;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneUrls;
use Rovexo\CbxLaravel\Http\AddressLanguage;
use Rovexo\CbxLaravel\Http\Area;
use Rovexo\CbxLaravel\Http\ShopPage;
use Rovexo\CbxLaravel\LaravelHost;

/**
 * The addresses of CBX in a Laravel application: pages below the shop's route, by their words
 * (/shop/belt-conveyor/dimensions; the component's PageAddresses) or with the view in the query,
 * endpoints below the route of the API with controller and task in the path, and everything of the back office
 * below its one route (/cbx-admin?controller=adminproducts), the requests of its scripts included.
 */
class LaravelUrls extends StandaloneUrls
{
    /**
     * A store that answers on several host names (cbx.further_hosts) is one installation: the licence is for the
     * store's main address, under whichever name a request arrives.
     */
    public function getInstallationUrl(): string
    {
        return LaravelHost::getMainUrl();
    }

    public function getRoute(string $url, bool $encode = true, ?int $secure = null): string
    {
        if ($this->isAdminArea()) {
            return parent::getRoute($this->getBackOfficeUrl($url), $encode, $secure);
        }

        return $this->getShopRoute($url, $encode, $secure, true);
    }

    /**
     * A page of the shop, from wherever it is asked: a mail written in the back office links to the shop too.
     */
    public function getStorefrontRoute(string $link, string $languageTag = ''): string
    {
        if ($languageTag !== '') {
            $link .= (\str_contains($link, '?') ? '&' : '?') . 'lang=' . \rawurlencode((string) Cbx::get(Languages::class)->getLanguageUrlCode($languageTag));
        }

        // In the back office the request's language is the staff's, not the reader's: only a named one is written
        return $this->getShopRoute($link, false, null, !$this->isAdminArea());
    }

    /**
     * The address of a ConfigBox link in the shop. Its language is the one the link names with `lang`, else the
     * one of this request: so a visitor who reads German stays in German from page to page. The address names
     * it in its path (/de/shop?view=cart), or in its query where the path names no language (Http\AddressLanguage).
     */
    protected function getShopRoute(string $url, bool $encode, ?int $secure, bool $withRequestLanguage): string
    {
        if (\preg_match('#^/?index\.php(?:\?(.*))?$#s', $url, $parts) !== 1) {
            return parent::getRoute($url, $encode, $secure);
        }

        $query = $parts[1] ?? '';

        // What stands after a # is not the page's: it goes back on at the end
        $mark = \strpos($query, '#');
        $fragment = ($mark === false) ? '' : \substr($query, $mark);
        $query = ($mark === false) ? $query : \substr($query, 0, $mark);

        // The shop's route is CBX's alone: the name of the component says nothing in its addresses
        $separator = \str_contains($query, '&amp;') ? '&amp;' : '&';
        $pairs = [];
        $named = null;

        foreach (\explode($separator, $query) as $pair) {
            if (\str_starts_with($pair, 'lang=')) {
                $named = \rawurldecode(\substr($pair, 5));
            } elseif ($pair !== '' && $pair !== 'option=com_configbox') {
                $pairs[] = $pair;
            }
        }

        $languageTag = ($named !== null) ? AddressLanguage::getTagOf($named) : ($withRequestLanguage ? $this->getRequestLanguageTag() : '');
        $prefix = '';

        if (AddressLanguage::isInPath()) {
            $prefix = AddressLanguage::getPathPrefix($languageTag);
        } elseif ($named !== null) {
            // Named in the query, the main language is named too: the address is asked for exactly that one
            $pairs[] = 'lang=' . \rawurlencode(AddressLanguage::getCodes()[$languageTag] ?? $named);
        } elseif ($languageTag !== '' && $languageTag !== AddressLanguage::getMainTag()) {
            $pairs[] = 'lang=' . AddressLanguage::getCodes()[$languageTag];
        }

        $path = '';
        $written = $this->getReadable($pairs, $languageTag);

        if ($written !== null) {
            $path = '/' . \implode('/', \array_map('rawurlencode', \explode('/', $written->path)));
            $pairs = [];

            foreach ($written->query as $name => $value) {
                $pairs[] = \rawurlencode($name) . '=' . \rawurlencode($value);
            }

            // The language's own pair was added above for the plain address: it stays the address's
            if (!AddressLanguage::isInPath() && ($named !== null || ($languageTag !== '' && $languageTag !== AddressLanguage::getMainTag()))) {
                $pairs[] = 'lang=' . \rawurlencode(AddressLanguage::getCodes()[$languageTag] ?? (string) $named);
            }
        }

        return parent::getRoute($this->getUrlBase() . $prefix . $this->settings->entryPath . $path . (($pairs === []) ? '' : '?' . \implode($separator, $pairs)) . $fragment, $encode, $secure);
    }

    /**
     * The words of a page's address, where the shop's addresses are made of words (config `routes.readable`).
     *
     * @param list<string> $pairs       The link's parameters as they were written, without its language
     * @param string       $languageTag The language of the address; '' for the store's main one
     * @return WrittenAddress|null null: the plain address (a task, a view without words, readable addresses off)
     */
    protected function getReadable(array $pairs, string $languageTag): ?WrittenAddress
    {
        if (!ShopPage::isReadable() || $pairs === []) {
            return null;
        }

        $pairs = \array_values(\array_filter($pairs, static fn (string $pair): bool => !\str_starts_with($pair, 'lang=')));

        return Cbx::get(PageAddresses::class)->write('index.php?' . \implode('&', $pairs), ($languageTag !== '') ? $languageTag : AddressLanguage::getMainTag());
    }

    /**
     * @return string The tag of the language of this request; '' when CBX's languages are not Laravel's here
     */
    protected function getRequestLanguageTag(): string
    {
        $languages = Cbx::get(Languages::class);

        return ($languages instanceof LaravelLanguages) ? (string) $languages->getLanguageTag() : '';
    }

    /**
     * The word an address of a task has to carry in its query, so that the task answers in the language of the
     * page that asks: the one of this request when it is not the store's main one.
     *
     * @return string Its code for the address (de); '' when the address needs none
     */
    protected function getLanguageToName(): string
    {
        $languageTag = $this->getRequestLanguageTag();

        return ($languageTag === '' || $languageTag === AddressLanguage::getMainTag()) ? '' : AddressLanguage::getCodes()[$languageTag];
    }

    public function getBackOfficeUrl(string $link): string
    {
        if (\preg_match('#^/?index\.php(?:\?(.*))?$#s', $link, $parts) !== 1) {
            return $link;
        }

        \parse_str(\html_entity_decode($parts[1] ?? '', ENT_QUOTES, 'UTF-8'), $values);

        if (($values['option'] ?? '') === 'com_configbox') {
            unset($values['option']);
        }

        $query = \http_build_query($values, '', '&', PHP_QUERY_RFC3986);

        return $this->getUrlBase() . Area::getBackOfficePath() . (($query === '') ? '' : '?' . $query);
    }

    public function getEndpointUrl(string $controllerName, string $taskName, bool $encode = false): string
    {
        if ($this->isAdminArea()) {
            // A task of the back office is asked where the staff's sign-in guards it
            return $this->getRoute('index.php?option=com_configbox&controller=' . \rawurlencode($controllerName) . '&task=' . \rawurlencode($taskName) . '&output_mode=view_only', $encode);
        }

        // What a task answers (a message, a part of the page) is in the language of the page that asks
        $language = $this->getLanguageToName();

        return $this->getUrlBase() . '/' . EndpointAddresses::FIRST_WORD . '/' . \rawurlencode($controllerName) . '/' . \rawurlencode($taskName)
            . (($language !== '') ? '?lang=' . $language : '');
    }

    /**
     * The short link to a configuration made on a page in another language than the main one carries that
     * language in its path, like the shop's pages (/de/cbx-api/c/k3v9...): whoever opens it reads the
     * configurator in the language of the person who passed it on. In the main language the endpoint's own
     * address is the one (the core's fallback).
     */
    public function getConfigurationShortLinkUrl(string $code): string
    {
        $languageTag = $this->getRequestLanguageTag();

        if ($this->isAdminArea() || $languageTag === '' || $languageTag === AddressLanguage::getMainTag()) {
            return '';
        }

        return $this->getUrlBase() . AddressLanguage::getPathPrefix($languageTag) . '/' . EndpointAddresses::FIRST_WORD . '/c/' . \rawurlencode($code);
    }

    public function isAdminArea(): bool
    {
        return Area::isBackOffice();
    }

    public function isSiteArea(): bool
    {
        return !$this->isAdminArea();
    }

    public function routesEndpointAddresses(): bool
    {
        return true;
    }
}
