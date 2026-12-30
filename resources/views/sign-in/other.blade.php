{{-- Signed in with an account that does not work in the back office (a customer): who they are, and the ways on --}}
<div class="cbx-host-signin-card cbx-host-signin-card-wide">
    <h1 class="cbx-host-signin-title">{{ KText::_('HOST_NO_ACCESS_TITLE', 'This account cannot open the back office') }}</h1>
    <p class="cbx-host-signin-text">{{ sprintf(KText::_('HOST_NO_ACCESS_TEXT', "You are signed in as %s. The back office is for the store's staff."), $otherAccount) }}</p>
    <form class="cbx-host-signin-actions" method="post" action="{{ route('cbx.staff.sign-out') }}">
        @csrf
        <a class="cbx-host-button cbx-host-button-primary" href="{{ $shopUrl }}">{{ KText::_('HOST_BACK_TO_SHOP', 'Back to the shop') }}</a>
        <button class="cbx-host-button" type="submit">{{ KText::_('HOST_OTHER_ACCOUNT', 'Sign in with another account') }}</button>
    </form>
</div>
