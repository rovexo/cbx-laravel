{{-- Backup codes that were just made: shown this once, in the answer to the form that made them. --}}
<section class="cbx-host-security-card cbx-host-security-codes" id="cbx-host-security-codes">
    <h2 class="cbx-host-security-heading">{{ KText::_('ACCOUNT_SECURITY_BACKUP_TITLE', 'Backup codes') }}</h2>
    <div class="cbx-host-message cbx-host-message-warning" role="status">{{ KText::_('ACCOUNT_SECURITY_CODES_SHOWN_ONCE', 'Save these codes now - we show them only this once.') }}</div>
    <ul class="cbx-host-security-code-list">
        @foreach ($codes as $code)
        <li class="cbx-host-security-code">{{ $code }}</li>
        @endforeach
    </ul>
    <div class="cbx-host-security-actions">
        <button class="cbx-host-button cbx-host-security-copy" type="button" data-text-done="{{ KText::_('ACCOUNT_SECURITY_CODES_COPIED', 'Copied') }}">{{ KText::_('ACCOUNT_SECURITY_CODES_COPY', 'Copy codes') }}</button>
        <a class="cbx-host-button cbx-host-button-primary" href="{{ route('cbx.staff.security') }}">{{ KText::_('ACCOUNT_SECURITY_CODES_SAVED', 'I have saved them') }}</a>
    </div>
</section>
