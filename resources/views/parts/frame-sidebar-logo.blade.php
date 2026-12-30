{{--
    The CBX logo above CBX's menu in the side bar: the component's picture, white with a light blue dot, the same in
    light and dark (the side bar is dark in both). The dashboard's logo is the component's own part
    (templates/admindashboard/logo.php in the customization folder).

    To show another picture or none: publish the views (--tag=cbx-views) and change this part.
    Hook: .cbx-host-sidebar-logo. Look: resources/assets/back-office.css.
--}}
<img class="cbx-host-sidebar-logo" src="{{ KenedoPlatform::p()->getUrlAssets() }}/images/cbx-logo-on-dark.svg" alt="CBX" height="16">
