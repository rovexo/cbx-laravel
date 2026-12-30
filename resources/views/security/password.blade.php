{{-- The password. Fields: current_password, new_password, Laravel's token. --}}
<section class="cbx-host-security-card" id="cbx-host-security-password">
    <h2 class="cbx-host-security-heading">{{ KText::_('ACCOUNT_SECURITY_PASSWORD_TITLE', 'Password') }}</h2>
    <form class="cbx-host-security-form" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'password']) }}">
        @csrf
        {{-- For the browser's password manager: whose password this is --}}
        <input type="email" name="username" value="{{ $email }}" autocomplete="username" hidden>
        <div class="cbx-host-field">
            <label class="cbx-host-label" for="cbx-host-security-current">{{ KText::_('ACCOUNT_SECURITY_PASSWORD_CURRENT', 'Current password') }}</label>
            <input class="cbx-host-input" id="cbx-host-security-current" name="current_password" type="password" autocomplete="current-password" required @if ($problem['at'] === 'password') autofocus @endif>
        </div>
        <div class="cbx-host-field">
            <label class="cbx-host-label" for="cbx-host-security-new">{{ KText::_('LOGIN_NEW_PASSWORD', 'New password') }}</label>
            <input class="cbx-host-input" id="cbx-host-security-new" name="new_password" type="password" autocomplete="new-password" required>
        </div>
        <div class="cbx-host-security-actions">
            <button class="cbx-host-button" type="submit" data-text-busy="{{ KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...') }}">{{ KText::_('ACCOUNT_SECURITY_PASSWORD_CHANGE', 'Change password') }}</button>
        </div>
        @include('cbx::security.answer', ['at' => 'password'])
    </form>
</section>
