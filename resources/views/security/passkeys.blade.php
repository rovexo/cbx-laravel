{{--
    Passkeys: the ones that are there, and the form that adds one. staff-security.js asks the browser on its submit:
    it needs data-options-url on the form, puts what the browser answered into the field response and sends the form
    (fields: title, response, Laravel's token).
--}}
<section class="cbx-host-security-card" id="cbx-host-security-passkeys">
    <h2 class="cbx-host-security-heading">{{ KText::_('ACCOUNT_SECURITY_PASSKEYS_TITLE', 'Passkeys') }}</h2>
    <p class="cbx-host-security-text cbx-host-security-muted">{{ KText::_('ACCOUNT_SECURITY_PASSKEYS_TEXT', 'A passkey lets you sign in with your fingerprint, your face or your device PIN instead of your password. It is kept on your device or in your password manager and works only on this shop.') }}</p>

    @if ($passkeys !== [])
    <ul class="cbx-host-security-list">
        @foreach ($passkeys as $factor)
        @include('cbx::security.factor', ['rename' => true])
        @endforeach
    </ul>
    @endif

    <form class="cbx-host-security-form cbx-host-security-passkey-form" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'passkey']) }}"
        data-options-url="{{ route('cbx.staff.security.act', ['action' => 'passkey-options']) }}"
        data-text-unsupported="{{ KText::_('ACCOUNT_SECURITY_PASSKEY_UNSUPPORTED', 'This browser cannot make passkeys. Try another browser or your phone.') }}"
        data-text-cancelled="{{ KText::_('LOGIN_PASSKEY_CANCELLED', 'The passkey was not used. You can try again.') }}">
        @csrf
        <input type="hidden" name="response" value="">
        <div class="cbx-host-field">
            <label class="cbx-host-label" for="cbx-host-security-passkey-name">{{ KText::_('Name') }}</label>
            <input class="cbx-host-input" id="cbx-host-security-passkey-name" name="title" type="text" maxlength="100" placeholder="{{ KText::_('ACCOUNT_SECURITY_PASSKEY_NAME_HINT', 'e.g. Laptop, iPhone') }}">
        </div>
        <div class="cbx-host-security-actions">
            <button class="cbx-host-button {{ ($passkeys !== []) ? '' : 'cbx-host-button-primary' }}" type="submit" data-text-busy="{{ KText::_('LOGIN_PASSKEY_WAITING', 'Waiting for your passkey...') }}">
                @include('cbx::parts.icon', ['name' => 'key'])
                <span>{{ KText::_('ACCOUNT_SECURITY_PASSKEY_ADD', 'Add a passkey') }}</span>
            </button>
        </div>
        @include('cbx::security.answer', ['at' => 'passkeys'])
    </form>
</section>
