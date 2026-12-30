{{--
    The bar above the back office: the way to the shop, and the menu of the person who is signed in.

    The form that signs out posts to the route cbx.staff.sign-out with Laravel's token. back-office.js needs the
    classes cbx-host-topbar-menu-button, cbx-host-user-menu, cbx-host-user-menu-button and cbx-host-user-menu-panel.
    An application adds entries of its own to the person's menu in a published copy.
--}}
<header class="cbx-host-topbar">
    <button class="cbx-host-topbar-menu-button" type="button" aria-expanded="false" aria-controls="cbx-host-sidebar" aria-label="{{ KText::_('HOST_FRAME_MENU', 'Menu') }}">
        @include('cbx::parts.icon', ['name' => 'menu'])
    </button>
    <div class="cbx-host-topbar-title">
        @include('cbx::parts.icon', ['name' => 'box', 'size' => 20])
        CBX
    </div>
    <div class="cbx-host-topbar-tools">
        <a class="cbx-host-topbar-shop cbx-host-pill" href="{{ route('cbx.storefront') }}" target="_blank" rel="noopener">
            @include('cbx::parts.icon', ['name' => 'out'])
            <span>{{ $siteName }}</span>
        </a>
        <div class="cbx-host-user-menu">
            <button class="cbx-host-user-menu-button cbx-host-pill" type="button" aria-expanded="false" aria-haspopup="true" aria-controls="cbx-host-user-menu-panel">
                @include('cbx::parts.icon', ['name' => 'person'])
                <span class="cbx-host-user-menu-name">{{ $staff['name'] }}</span>
                @include('cbx::parts.icon', ['name' => 'chevron'])
            </button>
            <div class="cbx-host-user-menu-panel" id="cbx-host-user-menu-panel" hidden>
                <div class="cbx-host-user-menu-who">
                    {{ KText::_('HOST_FRAME_SIGNED_IN_AS', 'Signed in as') }}
                    <strong class="cbx-host-user-menu-who-name">{{ $staff['name'] }}</strong>
                </div>
                <a class="cbx-host-user-menu-item cbx-host-user-menu-shop" href="{{ route('cbx.storefront') }}" target="_blank" rel="noopener">{{ KText::_('HOST_FRAME_VIEW_SHOP', 'View shop') }}</a>
                @if (($staff['securityUrl'] ?? '') !== '')
                <a class="cbx-host-user-menu-item cbx-host-user-security" href="{{ $staff['securityUrl'] }}">
                    {{ KText::_('HOST_FRAME_SECURITY', 'Sign-in security') }}
                    <span class="cbx-host-user-menu-hint">{{ KText::_('HOST_FRAME_SECURITY_HINT', 'Password, passkeys, app, backup codes') }}</span>
                </a>
                @endif
                <form class="cbx-host-user-menu-form" method="post" action="{{ route('cbx.staff.sign-out') }}">
                    @csrf
                    <button class="cbx-host-user-menu-item" type="submit">{{ KText::_('STAFF_BAR_SIGN_OUT', 'Sign out') }}</button>
                </form>
            </div>
        </div>
    </div>
</header>
