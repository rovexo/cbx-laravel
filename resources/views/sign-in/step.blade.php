{{--
    The second step of a sign-in whose password was right: $way is the way shown (authenticator, backup_code or
    passkey), $ways the ones the account has. The other ways and "I have none of these any more" are links to the
    same page. Fields: way and code; a passkey's answer is posted by sign-in.js (field response).
--}}
<div class="cbx-host-signin-card">
    <h1 class="cbx-host-signin-title">{{ KText::_('LOGIN_SECOND_STEP_TITLE', 'Confirm it is you') }}</h1>

    @if ($way === 'passkey')
    <p class="cbx-host-signin-text">{{ KText::_('LOGIN_SECOND_STEP_LEAD_PASSKEY', 'Use your passkey to confirm it is you.') }}</p>

    <button class="cbx-host-button cbx-host-button-primary cbx-host-signin-passkey cbx-host-signin-submit" type="button"
        data-options-url="{{ route('cbx.staff.sign-in.passkey-options') }}"
        data-submit-url="{{ route('cbx.staff.sign-in.confirm') }}"
        data-way="passkey"
        data-text-busy="{{ KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...') }}"
        data-text-cancelled="{{ KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.') }}"
        data-text-unsupported="{{ KText::_('LOGIN_PASSKEY_UNSUPPORTED', 'This browser cannot use passkeys. Please sign in with your password.') }}">
        @include('cbx::parts.icon', ['name' => 'key'])
        <span>{{ KText::_('LOGIN_SECOND_STEP_USE_PASSKEY_NOW', 'Use my passkey') }}</span>
    </button>
    @else
    <form class="cbx-host-signin-form" method="post" action="{{ route('cbx.staff.sign-in.confirm') }}">
        <p class="cbx-host-signin-text">
            {{ ($way === 'backup_code')
                ? KText::_('LOGIN_SECOND_STEP_LEAD_BACKUP', 'Enter one of your backup codes. Each code works once.')
                : KText::_('LOGIN_SECOND_STEP_LEAD_APP', 'Open your authenticator app and enter the six-digit code it shows for this shop.') }}
        </p>

        <div class="cbx-host-field">
            <label class="cbx-host-label" for="cbx-host-signin-code">{{ ($way === 'backup_code') ? KText::_('LOGIN_SECOND_STEP_CODE_BACKUP', 'Backup code') : KText::_('LOGIN_SECOND_STEP_CODE_APP', 'Code from your app') }}</label>
            @if ($way === 'backup_code')
            <input class="cbx-host-input cbx-host-signin-code" id="cbx-host-signin-code" name="code" type="text" autocomplete="off" autocapitalize="none" spellcheck="false" required autofocus>
            @else
            <input class="cbx-host-input cbx-host-signin-code" id="cbx-host-signin-code" name="code" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus>
            @endif
        </div>

        @csrf
        <input type="hidden" name="way" value="{{ $way }}">
        <input type="hidden" name="return" value="{{ $return }}">

        <button class="cbx-host-button cbx-host-button-primary cbx-host-signin-submit" type="submit" data-text-busy="{{ KText::_('LOGIN_SECOND_STEP_CHECKING', 'Checking...') }}">{{ KText::_('LOGIN_SECOND_STEP_SUBMIT', 'Confirm and sign in') }}</button>
    </form>
    @endif

    <div class="cbx-host-signin-answer" aria-live="polite">
        @if ($message !== '')
        <div class="cbx-host-message cbx-host-message-error" role="alert">{{ $message }}</div>
        @endif
    </div>

    <ul class="cbx-host-signin-ways">
        @foreach ($ways as $other)
        @if ($other !== $way)
        <li><a class="cbx-host-signin-way" href="{{ route('cbx.staff.sign-in', ['way' => $other, 'return' => $return]) }}">{{ match ($other) {
            'passkey' => KText::_('LOGIN_SECOND_STEP_USE_PASSKEY', 'Use a passkey instead'),
            'backup_code' => KText::_('LOGIN_SECOND_STEP_USE_BACKUP', 'Use a backup code instead'),
            default => KText::_('LOGIN_SECOND_STEP_USE_APP', 'Use the authenticator app instead'),
        } }}</a></li>
        @endif
        @endforeach
        <li><a class="cbx-host-signin-way" href="{{ route('cbx.staff.sign-in.help') }}">{{ KText::_('LOGIN_HELP_OPEN', 'I have none of these any more') }}</a></li>
    </ul>

    <form class="cbx-host-signin-back" method="post" action="{{ route('cbx.staff.sign-in.cancel') }}">
        @csrf
        <button class="cbx-host-signin-way cbx-host-button-link" type="submit">{{ KText::_('LOGIN_BACK_TO_SIGN_IN', 'Back to sign in') }}</button>
    </form>
</div>
@if ($way === 'passkey')
<script type="module" src="{{ asset(trim(config('cbx.public_dir'), '/') . '/host/sign-in.js') }}" data-passkeys="{{ $passkeysUrl }}"></script>
@endif
