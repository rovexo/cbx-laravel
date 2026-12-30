{{--
    What a visitor or a member of staff reads when CBX refused a page (LaravelDelivery::refuse()): $status is 404 or
    410 (not part of this shop: an add-on it has not, a record that is gone, an address that is no page) or 403
    (not allowed); $reason is what CBX said about it, or ''. It is the content of a page; the application's layout, and in the back office the frame, are
    around it.

    To change it, publish the views and change this one, or name your own in config/cbx.php (unavailable_view). The
    texts are CBX's (KText): a store changes one in its customization folder. Look: resources/assets/pages.css
    (.cbx-host-unavailable*), which takes the page's own font and colours.
--}}
<link rel="stylesheet" href="{{ asset(trim(config('cbx.public_dir'), '/') . '/host/pages.css') }}?version={{ app(\Rovexo\CbxLaravel\Support\Release::class)->getHostFileVersion('pages.css') }}">
<section class="cbx-host-unavailable" data-status="{{ $status }}">
    <p class="cbx-host-unavailable-status" aria-hidden="true">{{ $status }}</p>
    <h1 class="cbx-host-unavailable-title">{{ $title }}</h1>
    @if ($status === 403)
    <p class="cbx-host-unavailable-text">{{ $isSignedIn ? KText::_('HOST_FORBIDDEN_TEXT', 'Your account does not have access to it.') : KText::_('HOST_FORBIDDEN_SIGN_IN_TEXT', 'Please sign in to open it.') }}</p>
    @else
    <p class="cbx-host-unavailable-text">{{ KText::_('HOST_UNAVAILABLE_TEXT', 'What you are looking for is not available here, or it has moved.') }}</p>
    @endif
    {{-- What CBX itself said about it, e.g. "This record was not found among your sales partners." --}}
    @if (($reason ?? '') !== '')
    <p class="cbx-host-unavailable-reason">{{ $reason }}</p>
    @endif
    <div class="cbx-host-unavailable-actions">
        @if ($isBackOffice)
        <a class="cbx-host-unavailable-button cbx-host-unavailable-button-main" href="{{ route('cbx.back-office') }}">{{ KText::_('Dashboard') }}</a>
        @else
        <a class="cbx-host-unavailable-button cbx-host-unavailable-button-main" href="{{ $shopUrl }}">{{ KText::_('HOST_UNAVAILABLE_BACK', 'Back to the shop') }}</a>
        @if ($status === 403 && !$isSignedIn && $signInUrl !== '')
        <a class="cbx-host-unavailable-button" href="{{ $signInUrl }}">{{ KText::_('LOGIN_TITLE', 'Sign in') }}</a>
        @endif
        @endif
    </div>
</section>
