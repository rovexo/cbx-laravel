{{--
    The side bar of the back office: the store's name, the switch that folds the bar, and CBX's menu.

    What the menu holds is CBX's alone ($frame['menu'] is CBX's own menu view, with the catalogue's tree): a store
    adds or changes an entry with the event onConfigboxGetAdminMenu or a template of the view `adminmainmenu` in its
    customization folder, never here. This part draws what is around it. An application puts entries of its own
    above the heading with the CBX logo in a published copy; the logo is a part of its own (parts/frame-sidebar-logo).

    back-office.js needs the classes cbx-host-sidebar and cbx-host-sidebar-toggle.
--}}
<nav class="cbx-host-sidebar" id="cbx-host-sidebar" aria-label="CBX">
    <a class="cbx-host-sidebar-brand" href="{{ route('cbx.back-office') }}">
        @include('cbx::parts.icon', ['name' => 'box', 'size' => 24])
        <span class="cbx-host-sidebar-label">{{ $siteName }}</span>
    </a>
    <button class="cbx-host-sidebar-toggle" type="button" aria-expanded="true" aria-controls="cbx-host-sidebar-menu">
        @include('cbx::parts.icon', ['name' => 'toggle'])
        <span class="cbx-host-sidebar-label">{{ KText::_('HOST_FRAME_TOGGLE_MENU', 'Toggle Menu') }}</span>
    </button>
    <div class="cbx-host-sidebar-menu" id="cbx-host-sidebar-menu">
        <div class="cbx-host-sidebar-heading">@include('cbx::parts.frame-sidebar-logo')</div>
        {!! $frame['menu'] !!}
    </div>
</nav>
