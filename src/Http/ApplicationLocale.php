<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Http;

/**
 * The application's locale on a page of CBX. CBX knows its languages by their tag (de-DE), the application by
 * the name of its locale (de, de_DE, de_AT). On an address of CBX (the shop, the endpoint, the back office) the
 * application is told the language the page is in, so that what is the application's own around and after it
 * speaks the same one: the texts of its layout (`__()`), its dates, the mails its listeners send.
 *
 * `locale.follow` in config/cbx.php switches that off; `locale.names` says what the application calls a
 * language where the name cannot be told (de-DE => de_AT). A page of the application's own that shows a view
 * of CBX is not touched: there the application's locale leads, and CBX follows it (Platform\LaravelLanguages).
 */
class ApplicationLocale
{
    public function isFollowing(): bool
    {
        return (bool) config('cbx.locale.follow', true);
    }

    /**
     * Makes the application's locale the one of that language, unless it names the language already.
     *
     * @param string $languageTag The language of CBX's page: de-DE
     */
    public function follow(string $languageTag): void
    {
        if (!$this->isFollowing()) {
            return;
        }

        $name = $this->getNameOf($languageTag);

        if ($name !== '' && $name !== app()->getLocale()) {
            // Laravel's own way: the translator, Carbon and the listeners of LocaleUpdated hear of it
            app()->setLocale($name);
        }
    }

    /**
     * What the application calls a language of the store: the name `locale.names` gives it; else the
     * application's present or fallback locale where that means this language already (de_DE stays de_DE);
     * else the name the application has texts under (lang/de_DE, lang/de-DE, lang/de, as a folder or a JSON
     * file); else the word the language has in an address (de, and fr_CA for the later of two French).
     *
     * @return string '' for a language the store does not have
     */
    public function getNameOf(string $languageTag): string
    {
        if (!isset(AddressLanguage::getCodes()[$languageTag])) {
            return '';
        }

        $named = $this->getNames()[$languageTag] ?? '';

        if ($named !== '') {
            return $named;
        }

        foreach ([app()->getLocale(), config('app.fallback_locale')] as $known) {
            if (\is_string($known) && $known !== '' && $this->getTagOf($known) === $languageTag) {
                return $known;
            }
        }

        foreach ($this->getCandidates($languageTag) as $candidate) {
            if ($this->hasTextsUnder($candidate)) {
                return $candidate;
            }
        }

        return $this->getShortNameOf($languageTag);
    }

    /**
     * The language of the store a locale of the application means: by `locale.names` first, then as an address
     * would name it (de, de-DE, de_DE).
     *
     * @return string A tag like de-DE; '' when the store has no such language
     */
    public function getTagOf(string $locale): string
    {
        if ($locale === '') {
            return '';
        }

        $tag = \array_search(\strtolower($locale), \array_map(strtolower(...), $this->getNames()), true);

        return \is_string($tag) ? $tag : AddressLanguage::getTagOf($locale);
    }

    /**
     * @return array<string, string> `locale.names` of config/cbx.php, for the languages the store has: tag => locale
     */
    protected function getNames(): array
    {
        $names = [];
        $codes = AddressLanguage::getCodes();

        foreach ((array) config('cbx.locale.names', []) as $tag => $name) {
            if (\is_string($tag) && \is_string($name) && $name !== '' && isset($codes[$tag])) {
                $names[$tag] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<string> The names the application may have texts of that language under, the most exact first:
     *                      de_DE, de-DE, de
     */
    protected function getCandidates(string $languageTag): array
    {
        return \array_values(\array_unique([\str_replace('-', '_', $languageTag), $languageTag, $this->getShortNameOf($languageTag)]));
    }

    /**
     * @return string The word the language has in an address (de). The later of two languages with the same first
     *                part has its whole tag there (fr-ca): Laravel writes a language of one territory as fr_CA
     */
    protected function getShortNameOf(string $languageTag): string
    {
        $word = AddressLanguage::getCodes()[$languageTag] ?? \strtolower(\explode('-', $languageTag)[0]);

        return \str_contains($word, '-') ? \str_replace('-', '_', $languageTag) : $word;
    }

    protected function hasTextsUnder(string $name): bool
    {
        $folder = app()->langPath();

        return \is_dir($folder . '/' . $name) || \is_file($folder . '/' . $name . '.json');
    }
}
