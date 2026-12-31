{{--
    One app or passkey in its list: name, dates, "Remove", and for a passkey "Rename" (rename: true). The forms'
    fields: factor_id and Laravel's token, title for the new name, current_password for "Remove". $asked is the
    factor's id when its "Remove" was answered.
--}}
<li class="cbx-host-security-item">
    <div class="cbx-host-security-item-text">
        <strong class="cbx-host-security-item-name">{{ $factor['title'] }}</strong>
        <span class="cbx-host-security-muted">
            @if ($factor['added'] !== '')
            {{ sprintf(KText::_('ACCOUNT_SECURITY_ADDED_ON', 'Added %s'), $factor['added']) }} &middot;
            @endif
            {{ sprintf(KText::_('ACCOUNT_SECURITY_LAST_USED', 'Last used: %s'), ($factor['used'] !== '') ? $factor['used'] : KText::_('ACCOUNT_SECURITY_NEVER_USED', 'Not used yet')) }}
        </span>
    </div>
    <div class="cbx-host-security-item-actions">
        @if ($rename ?? false)
        <details class="cbx-host-security-rename">
            <summary class="cbx-host-button cbx-host-button-small">{{ KText::_('ACCOUNT_SECURITY_RENAME', 'Rename') }}</summary>
            <form class="cbx-host-security-rename-form" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'passkey-rename']) }}">
                @csrf
                <input type="hidden" name="factor_id" value="{{ $factor['id'] }}">
                <input class="cbx-host-input" name="title" type="text" value="{{ $factor['title'] }}" maxlength="100" required aria-label="{{ KText::_('ACCOUNT_SECURITY_RENAME_PROMPT', 'New name for this passkey') }}">
                <button class="cbx-host-button cbx-host-button-primary cbx-host-button-small" type="submit" data-text-busy="{{ KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...') }}">{{ KText::_('Save') }}</button>
            </form>
        </details>
        @endif
        <details class="cbx-host-security-ask" @if ($asked === $factor['id']) open @endif>
            <summary class="cbx-host-button cbx-host-button-small cbx-host-button-danger">{{ KText::_('ACCOUNT_SECURITY_REMOVE', 'Remove') }}</summary>
            <form class="cbx-host-security-ask-form" method="post" action="{{ route('cbx.staff.security.act', ['action' => 'remove']) }}">
                @csrf
                <input type="hidden" name="factor_id" value="{{ $factor['id'] }}">
                <p class="cbx-host-security-text">{{ KText::_('ACCOUNT_SECURITY_CONFIRM_REMOVE', 'Remove this? You can no longer use it to sign in.') }}</p>
                @include('cbx::security.current-password', ['fieldId' => 'cbx-host-security-remove-' . substr(hash('sha256', $factor['id']), 0, 12), 'focus' => $asked === $factor['id']])
                <div class="cbx-host-security-actions">
                    <button class="cbx-host-button cbx-host-button-danger" type="submit" data-text-busy="{{ KText::_('ACCOUNT_SECURITY_WORKING', 'One moment...') }}">{{ KText::_('ACCOUNT_SECURITY_REMOVE', 'Remove') }}</button>
                    <a class="cbx-host-button" href="{{ route('cbx.staff.security') }}">{{ KText::_('ACCOUNT_SECURITY_CANCEL', 'Cancel') }}</a>
                </div>
            </form>
        </details>
    </div>
</li>
