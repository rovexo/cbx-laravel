{{--
    CBX's currency block: the choice a visitor changes the currency with, and the conversion table where the store
    shows one (Settings of CBX). $currencies is its HTML as CBX prints it (`.block-currencies`; the template is
    views/blockcurrencies/tmpl/default.php, which a store's customization folder can replace), '' for a store with
    one currency. An application's own layout includes this part where the choice should be.
--}}
@if (($currencies ?? '') !== '')
<div class="cbx-currencies">
{!! $currencies !!}
</div>
@endif
