{{--
    The staff's sign-in page of the back office (Http\StaffSignInController). $state says what it shows, each a part
    of its own under sign-in/: password (the form), step (a code of the app, a backup code or a passkey), help
    ("I have none of these any more"), asked (the request was sent), other (signed in with an account that does not
    work here).

    To change it, publish the views (--tag=cbx-views) and change a part, or name a view of your own in config/cbx.php
    (`staff_sign_in_view`). The texts are CBX's (KText): a store changes one in its customization folder. The forms
    need their fields and Laravel's token as they are. What a step answers stands under its button, in a place kept
    free for it (cbx-host-signin-answer), so that nothing moves when it appears.
--}}
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ KText::_('LOGIN_TITLE', 'Sign in') }} - {{ $siteName }}</title>
@include('cbx::parts.host-assets')
</head>
<body class="cbx-page cbx-page-staff-sign-in">
<main class="cbx-host-signin" data-state="{{ $state }}">
    <div class="cbx-host-signin-store">
        <div class="cbx-host-signin-store-name">{{ $siteName }}</div>
        <div class="cbx-host-signin-store-area">{{ KText::_('HOST_BACK_OFFICE', 'Back office') }}</div>
    </div>

    @include('cbx::sign-in.' . $state)

    @if ($state === 'password' || $state === 'other')
    <a class="cbx-host-signin-shop" href="{{ $shopUrl }}">{{ KText::_('HOST_BACK_TO_SHOP', 'Back to the shop') }}</a>
    @endif
</main>
</body>
</html>
