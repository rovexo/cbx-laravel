{{--
    "Sign-in security" of the back office (Http\StaffSecurityController): the password, the authenticator app, the
    backup codes and the passkeys of the person who is signed in. It is the content of a back-office page; the frame
    around it is back-office.blade.php.

    To change it, publish this view or a part (security/). The texts are CBX's (KText): a store changes one in its
    customization folder. Every form needs its fields and Laravel's token as they are and posts to the route
    cbx.staff.security.act with its action. What a form answers stands in its own section (security/answer).
    Look: resources/assets/back-office.css (.cbx-host-security*). Script: staff-security.js (adding a passkey, the
    questions before something is removed, the busy buttons, copying the codes); it needs the classes named there.
--}}
<div class="cbx-host-security">
    <header class="cbx-host-security-head">
        <h1 class="cbx-host-security-title">{{ KText::_('HOST_FRAME_SECURITY', 'Sign-in security') }}</h1>
        <p class="cbx-host-security-who">{{ $email }}</p>
    </header>

    @if ($support['secondFactor'] || $support['passkeys'])
    <section class="cbx-host-security-card cbx-host-security-state">
        @if ($isProtected && !$asksSecondStep)
        <span class="cbx-host-security-badge cbx-host-security-badge-on">{{ KText::_('ACCOUNT_SECURITY_STATE_PASSKEY', 'Passkey on') }}</span>
        <p class="cbx-host-security-text">{{ KText::_('ACCOUNT_SECURITY_STATE_PASSKEY_TEXT', 'You can sign in with your passkey. Your password still works on its own too. With an authenticator app, it also asks for a code.') }}</p>
        @elseif ($isProtected)
        <span class="cbx-host-security-badge cbx-host-security-badge-on">{{ KText::_('ACCOUNT_SECURITY_STATE_ON', 'Second step on') }}</span>
        <p class="cbx-host-security-text">{{ KText::_('ACCOUNT_SECURITY_STATE_ON_TEXT', 'Signing in needs your password and a second step: a code from your authenticator app, a backup code or a passkey.') }}</p>
        @else
        <span class="cbx-host-security-badge">{{ KText::_('ACCOUNT_SECURITY_STATE_OFF', 'Password only') }}</span>
        <p class="cbx-host-security-text">{{ KText::_('ACCOUNT_SECURITY_STATE_OFF_TEXT', 'You sign in with your e-mail address and password. Add an authenticator app or a passkey to protect your account better.') }}</p>
        @endif
    </section>
    @endif

    @if ($codes !== [])
    @include('cbx::security.codes')
    @endif

    @include('cbx::security.password')

    @if ($support['secondFactor'])
    @include('cbx::security.app')
    @include('cbx::security.backup-codes')
    @endif

    @if ($support['passkeys'])
    @include('cbx::security.passkeys')
    @endif

    @if ($isProtected)
    <p class="cbx-host-security-text cbx-host-security-help">{{ KText::_('ACCOUNT_SECURITY_LOST_HELP', 'If you ever lose your device and your backup codes: sign in with your password and choose "I have none of these any more". The store then helps you.') }}</p>
    @endif
</div>
<script type="module" src="{{ $scriptUrl }}" data-passkeys="{{ $passkeysUrl }}"></script>
