{{-- Backup codes: how many are left, and the form that makes new ones (Laravel's token only). --}}
<section class="cbx-host-security-card" id="cbx-host-security-backup">
    <h2 class="cbx-host-security-heading">{{ KText::_('ACCOUNT_SECURITY_BACKUP_TITLE', 'Backup codes') }}</h2>
    <p class="cbx-host-security-text cbx-host-security-muted">{{ KText::_('ACCOUNT_SECURITY_BACKUP_USE', 'For when your phone or your passkey is not at hand: each backup code works once, after your password. Keep them somewhere safe - printed, or in your password manager.') }}</p>

    @if ($backupCodes !== null)
    <p class="cbx-host-security-text">
        <strong>{{ sprintf(KText::_('ACCOUNT_SECURITY_BACKUP_LEFT', '%d of 10 codes left'), $backupCodes['remaining']) }}</strong>
        @if ($backupCodes['used'] !== '')
        <span class="cbx-host-security-muted"> &middot; {{ sprintf(KText::_('ACCOUNT_SECURITY_LAST_USED', 'Last used: %s'), $backupCodes['used']) }}</span>
        @endif
    </p>
    @if ($backupCodes['remaining'] <= 3)
    <div class="cbx-host-message cbx-host-message-warning" role="status">{{ KText::_('ACCOUNT_SECURITY_BACKUP_FEW', 'Few backup codes are left. Make new ones now, before you need them.') }}</div>
    @endif
    @endif

    @if ($isProtected)
    <form class="cbx-host-security-form" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'backup-codes']) }}" @if ($backupCodes !== null) data-confirm="{{ KText::_('ACCOUNT_SECURITY_CONFIRM_NEW_CODES', 'Make new backup codes? Your current backup codes stop working.') }}" @endif>
        @csrf
        <div class="cbx-host-security-actions">
            <button class="cbx-host-button" type="submit" data-text-busy="{{ KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...') }}">{{ KText::_('ACCOUNT_SECURITY_BACKUP_NEW', 'Make new backup codes') }}</button>
        </div>
        @include('cbx::security.answer', ['at' => 'codes'])
    </form>
    @else
    <p class="cbx-host-security-text cbx-host-security-muted">{{ KText::_('ACCOUNT_SECURITY_BACKUP_NEEDS_ONE', 'Backup codes come with an authenticator app or a passkey. Please set one up first.') }}</p>
    @endif
</section>
