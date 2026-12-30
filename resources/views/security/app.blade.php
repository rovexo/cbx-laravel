{{--
    The authenticator app: the apps that are set up, the button that begins a set-up, and, in the answer to it
    ($setup), the key as a QR code and as text with the field for the first code. Fields of the second form: code,
    title, Laravel's token, and setup_secret and setup_uri, which only bring the same QR code back after a wrong code.
--}}
<section class="cbx-host-security-card" id="cbx-host-security-app">
    <h2 class="cbx-host-security-heading">{{ KText::_('ACCOUNT_SECURITY_APP_TITLE', 'Authenticator app') }}</h2>
    <p class="cbx-host-security-text cbx-host-security-muted">{{ KText::_('ACCOUNT_SECURITY_APP_TEXT', 'An app on your phone - for example Google Authenticator, Microsoft Authenticator or 1Password - shows a new six-digit code every 30 seconds. You enter it after your password.') }}</p>

    @if ($apps !== [])
    <ul class="cbx-host-security-list">
        @foreach ($apps as $factor)
        @include('cbx::security.factor', ['rename' => false])
        @endforeach
    </ul>
    @endif

    @if ($setup !== null)
    <form class="cbx-host-security-form cbx-host-security-setup" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'app-confirm']) }}#cbx-host-security-app">
        @csrf
        <input type="hidden" name="setup_secret" value="{{ $setup['secret'] }}">
        <input type="hidden" name="setup_uri" value="{{ $setup['uri'] }}">
        <ol class="cbx-host-security-steps">
            <li>
                <p class="cbx-host-security-text">{{ KText::_('ACCOUNT_SECURITY_APP_STEP_SCAN', 'Open your authenticator app, add an account and scan this code with it.') }}</p>
                @if ($setup['qr'] !== '')
                {{-- The SVG is made by the controller with CBX's own library --}}
                <div class="cbx-host-security-qr" role="img" aria-label="{{ KText::_('ACCOUNT_SECURITY_APP_QR_LABEL', 'QR code for your authenticator app') }}">{!! $setup['qr'] !!}</div>
                @endif
                <p class="cbx-host-security-text cbx-host-security-muted">{{ KText::_('ACCOUNT_SECURITY_APP_STEP_TYPE', 'Cannot scan? Type in this key instead:') }} <code class="cbx-host-security-secret">{{ $setup['secret'] }}</code></p>
            </li>
            <li>
                <div class="cbx-host-field">
                    <label class="cbx-host-label" for="cbx-host-security-code">{{ KText::_('ACCOUNT_SECURITY_APP_STEP_CODE', 'Enter the six-digit code the app shows now') }}</label>
                    <input class="cbx-host-input cbx-host-security-code-input" id="cbx-host-security-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" required autofocus>
                </div>
                <div class="cbx-host-field">
                    <label class="cbx-host-label" for="cbx-host-security-app-name">{{ KText::_('Name') }}</label>
                    <input class="cbx-host-input" id="cbx-host-security-app-name" name="title" type="text" maxlength="100" placeholder="{{ KText::_('ACCOUNT_SECURITY_APP_NAME_HINT', 'e.g. My phone') }}" value="{{ $title }}">
                </div>
            </li>
        </ol>
        <div class="cbx-host-security-actions">
            <button class="cbx-host-button cbx-host-button-primary" type="submit" data-text-busy="{{ KText::_('LOGIN_SECOND_STEP_CHECKING', 'Checking...') }}">{{ KText::_('ACCOUNT_SECURITY_APP_CONFIRM', 'Turn on') }}</button>
            <a class="cbx-host-button" href="{{ route('cbx.staff.security') }}">{{ KText::_('ACCOUNT_SECURITY_CANCEL', 'Cancel') }}</a>
        </div>
        @include('cbx::security.answer', ['at' => 'app'])
    </form>
    @else
    <form class="cbx-host-security-form" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'app']) }}#cbx-host-security-app">
        @csrf
        <div class="cbx-host-security-actions">
            <button class="cbx-host-button {{ ($apps !== []) ? '' : 'cbx-host-button-primary' }}" type="submit" data-text-busy="{{ KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...') }}">{{ ($apps !== []) ? KText::_('ACCOUNT_SECURITY_APP_ADD_ANOTHER', 'Add another app') : KText::_('ACCOUNT_SECURITY_APP_SET_UP', 'Set up an authenticator app') }}</button>
        </div>
        @include('cbx::security.answer', ['at' => 'app'])
    </form>
    @endif
</section>
