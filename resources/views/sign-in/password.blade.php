{{--
    "Sign in with a passkey" (the e-mail address is typed first, then the passkey alone signs in), and the
    password's form.
    Fields: username, password, return. The passkey's button needs data-options-url, data-submit-url and the texts;
    sign-in.js asks the browser and posts what it answered (field response).
--}}
<form class="cbx-host-signin-card cbx-host-signin-form" method="post" action="{{ route('cbx.staff.sign-in') }}">
    <h1 class="cbx-host-signin-title">{{ KText::_('LOGIN_TITLE', 'Sign in') }}</h1>

    <button class="cbx-host-button cbx-host-signin-passkey" type="button"
        data-options-url="{{ route('cbx.staff.sign-in.passkey-options') }}"
        data-submit-url="{{ route('cbx.staff.sign-in.passkey') }}"
        data-username-field="cbx-host-signin-username"
        data-text-busy="{{ KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...') }}"
        data-text-cancelled="{{ KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.') }}"
        data-text-unsupported="{{ KText::_('LOGIN_PASSKEY_UNSUPPORTED', 'This browser cannot use passkeys. Please sign in with your password.') }}">
        @include('cbx::parts.icon', ['name' => 'key'])
        <span>{{ KText::_('LOGIN_WITH_PASSKEY', 'Sign in with a passkey') }}</span>
    </button>

    <div class="cbx-host-signin-or"><span>{{ KText::_('LOGIN_OR', 'or') }}</span></div>

    <div class="cbx-host-field">
        <label class="cbx-host-label" for="cbx-host-signin-username">{{ KText::_('Email address') }}</label>
        <input class="cbx-host-input" id="cbx-host-signin-username" name="username" type="email" value="{{ $username }}" autocomplete="username webauthn" autocapitalize="none" spellcheck="false" required autofocus>
    </div>

    <div class="cbx-host-field">
        <div class="cbx-host-label-row">
            <label class="cbx-host-label" for="cbx-host-signin-password">{{ KText::_('Password') }}</label>
            <a class="cbx-host-signin-forgot" href="{{ $forgotUrl }}">{{ KText::_('LOGIN_FORGOT', 'Forgot your password?') }}</a>
        </div>
        <div class="cbx-host-input-row">
            <input class="cbx-host-input" id="cbx-host-signin-password" name="password" type="password" autocomplete="current-password" required>
            <button class="cbx-host-button cbx-host-signin-show" type="button" aria-pressed="false" aria-controls="cbx-host-signin-password" aria-label="{{ KText::_('LOGIN_SHOW_PASSWORD', 'Show password') }}" data-text-show="{{ KText::_('HOST_SIGNIN_SHOW', 'Show') }}" data-text-hide="{{ KText::_('HOST_SIGNIN_HIDE', 'Hide') }}">{{ KText::_('HOST_SIGNIN_SHOW', 'Show') }}</button>
        </div>
    </div>

    @csrf
    <input type="hidden" name="return" value="{{ $return }}">

    <button class="cbx-host-button cbx-host-button-primary cbx-host-signin-submit" type="submit" data-text-busy="{{ KText::_('LOGIN_SIGNING_IN', 'Signing in...') }}">{{ KText::_('LOGIN_SUBMIT', 'Sign in') }}</button>

    <div class="cbx-host-signin-answer" aria-live="polite">
        @if ($message !== '')
        <div class="cbx-host-message cbx-host-message-{{ $messageKind }}" role="alert">{{ $message }}</div>
        @endif
    </div>
</form>
<script type="module" src="{{ asset(trim(config('cbx.public_dir'), '/') . '/host/sign-in.js') }}" data-passkeys="{{ $passkeysUrl }}"></script>
