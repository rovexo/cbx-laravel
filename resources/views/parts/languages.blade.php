{{--
    The same page in the store's other languages. $language is the tag of the page that is shown. A store with
    one language gets nothing. An application's own layout includes this part, or asks
    app(\Rovexo\CbxLaravel\Http\LanguageSwitch::class)->getLinks($language) and writes its own.
--}}
@php($cbxLanguageLinks = app(\Rovexo\CbxLaravel\Http\LanguageSwitch::class)->getLinks($language))
@if ($cbxLanguageLinks !== [])
<nav class="cbx-languages" aria-label="{{ KText::_('HOST_LANGUAGES', 'Language') }}">
<ul class="cbx-languages__list">
@foreach ($cbxLanguageLinks as $link)
<li class="cbx-languages__item"><a class="cbx-languages__link" href="{{ $link['url'] }}" lang="{{ $link['tag'] }}" hreflang="{{ $link['tag'] }}" @if ($link['current'])aria-current="true" @endif>{{ $link['name'] }}</a></li>
@endforeach
</ul>
</nav>
@endif
