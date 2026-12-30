<?php

declare(strict_types=1);

namespace Rovexo\CbxLaravel\Platform;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Rovexo\CbxCore\Framework\Platform\Standalone\StandaloneLanguages;
use Rovexo\CbxLaravel\Accounts\UserColumns;
use Rovexo\CbxLaravel\Http\AddressLanguage;
use Rovexo\CbxLaravel\Http\ApplicationLocale;
use Rovexo\CbxLaravel\Http\Area;

/**
 * The languages of the store (`languages` in config/cbx.php) and the one of this request: what the address
 * names in its path (/de/shop) or with `lang` in its query (de or de-DE), in the back office else the language of
 * the person's account, else the application's locale where the store has that language, else the store's main
 * language, the first of the list.
 *
 * So an application that sets its locale itself (the account's language) takes CBX along, and one that does not
 * gets the language in CBX's addresses: LaravelUrls writes it into every address of a page in another language
 * than the main one. Http\AddressLanguage says how an address names it. On CBX's own addresses the application
 * is told the language in turn (Http\ApplicationLocale), so that its layout speaks the page's language.
 */
class LaravelLanguages extends StandaloneLanguages
{
    public function getLanguageTag(): string
    {
        // The address's path first (/de/shop), then its query (lang=de), in the back office the language of the
        // person's account
        foreach ([AddressLanguage::getTagOfPath(), (string) $this->request->getString('lang', ''), $this->getStaffLanguageTag()] as $asked) {
            $tag = AddressLanguage::getTagOf($asked);

            if ($tag !== '') {
                return $tag;
            }
        }

        // Then the application's locale, by the name the application has for a language (Http\ApplicationLocale)
        $tag = app(ApplicationLocale::class)->getTagOf(app()->getLocale());

        if ($tag !== '') {
            return $tag;
        }

        return $this->getMainLanguageTag();
    }

    /**
     * The back office speaks the language of the person who works in it: what the application's column holds
     * (`language` of `user_columns`), which CBX writes when the person chooses a language. The shop does not: its
     * address says the language.
     *
     * @return string A tag like de-DE; '' in the shop, for nobody, and where there is no column or nothing in it
     */
    protected function getStaffLanguageTag(): string
    {
        if (!Area::isBackOffice()) {
            return '';
        }

        $guard = config('cbx.accounts.guard');
        $user = Auth::guard(\is_string($guard) ? $guard : null)->user();

        return ($user instanceof Model) ? app(UserColumns::class)->getLanguageTag($user) : '';
    }

    public function getLanguageUrlCode(?string $languageTag = null): string
    {
        $languageTag ??= $this->getLanguageTag();

        return AddressLanguage::getCodes()[$languageTag] ?? parent::getLanguageUrlCode($languageTag);
    }

    public function getMainLanguageTag(): string
    {
        return \array_key_first($this->settings->languages) ?? 'en-GB';
    }
}
