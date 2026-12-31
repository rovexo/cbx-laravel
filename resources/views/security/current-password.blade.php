{{--
    The field for the present password in a small form (security/factor, security/backup-codes). $fieldId: the field's id;
    $focus: whether the cursor is in it when the page opens. The field's name current_password is what the server reads.
--}}
{{-- For the browser's password manager: whose password this is --}}
<input type="email" name="username" value="{{ $email }}" autocomplete="username" hidden>
<div class="cbx-host-field">
    <label class="cbx-host-label" for="{{ $fieldId }}">{{ KText::_('ACCOUNT_SECURITY_PASSWORD_CURRENT', 'Current password') }}</label>
    <input class="cbx-host-input" id="{{ $fieldId }}" name="current_password" type="password" autocomplete="current-password" required @if ($focus) autofocus @endif>
</div>
