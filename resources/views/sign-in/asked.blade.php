{{--
    The request for help was sent. Where nobody else may reset the account (the only administrator), the server's
    command is the way: it is named here for whoever runs the website.
--}}
<div class="cbx-host-signin-card cbx-host-signin-card-wide">
    <h1 class="cbx-host-signin-title">{{ KText::_('HOST_HELP_ASKED_TITLE', 'The administrators have been told') }}</h1>
    <p class="cbx-host-signin-text">{{ KText::_('LOGIN_HELP_ASKED', 'Your request was sent. Somebody will get in touch with you. After that you get an e-mail with a link that works for 24 hours.') }}</p>
    <p class="cbx-host-signin-hint">{{ KText::_('HOST_HELP_ASKED_ONLY_ADMIN', 'If you are the only administrator: whoever runs the website can reset your sign-in on the server.') }} <code>php artisan cbx:signin:reset</code></p>
    <div class="cbx-host-signin-actions">
        <a class="cbx-host-button cbx-host-button-primary" href="{{ route('cbx.staff.sign-in') }}">{{ KText::_('LOGIN_BACK_TO_SIGN_IN', 'Back to sign in') }}</a>
    </div>
</div>
