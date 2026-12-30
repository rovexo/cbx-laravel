{{--
    "I have none of these any more": the password was right, so whoever may reset the account is told. Field what:
    lost | stolen. A stolen device signs the account out everywhere at once.
--}}
<form class="cbx-host-signin-card cbx-host-signin-form" method="post" action="{{ route('cbx.staff.sign-in.help') }}">
    <h1 class="cbx-host-signin-title">{{ KText::_('LOGIN_HELP_SUBMIT', 'Ask for help') }}</h1>
    <p class="cbx-host-signin-text">{{ sprintf(KText::_('LOGIN_HELP_TEXT', 'Ask %s for help. Somebody makes sure that it is you and sends you a link to set up your sign-in again.'), $storeName) }}</p>

    <fieldset class="cbx-host-field cbx-host-choices">
        <legend class="cbx-host-label">{{ KText::_('LOGIN_HELP_WHAT', 'What happened?') }}</legend>
        <label class="cbx-host-choice">
            <input type="radio" name="what" value="lost" checked>
            <span>{{ KText::_('LOGIN_HELP_LOST', 'My device is lost, broken or replaced') }}</span>
        </label>
        <label class="cbx-host-choice">
            <input type="radio" name="what" value="stolen">
            <span>{{ KText::_('LOGIN_HELP_STOLEN', 'My device was stolen') }}
                <span class="cbx-host-choice-hint">{{ KText::_('LOGIN_HELP_STOLEN_TEXT', 'You are signed out everywhere at once and your keys are paused.') }}</span>
            </span>
        </label>
    </fieldset>

    @csrf

    <button class="cbx-host-button cbx-host-button-primary cbx-host-signin-submit" type="submit" data-text-busy="{{ KText::_('LOGIN_HELP_SENDING', 'Sending...') }}">{{ KText::_('LOGIN_HELP_SUBMIT', 'Ask for help') }}</button>

    <ul class="cbx-host-signin-ways">
        <li><a class="cbx-host-signin-way" href="{{ route('cbx.staff.sign-in') }}">{{ KText::_('LOGIN_SECOND_STEP_TITLE', 'Confirm it is you') }}</a></li>
    </ul>
</form>
