{{--
    A page of the back office: the package's frame around a screen of CBX. $page is what CBX wants in the head and
    before </body>, $body the screen's HTML, $frame['menu'] CBX's menu for the side bar, $staff who is signed in.

    An application with a back-office layout of its own names it in config/cbx.php (`back_office_layout`) and may
    switch the frame off (`back_office_frame`): CBX then prints its menu in a column beside the screen.
--}}
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ ($page->title !== '') ? $page->title : $siteName }}</title>
@include('cbx::parts.head')
@include('cbx::parts.host-assets')
</head>
<body class="cbx-page cbx-page-back-office">
@if ($frame !== null && $staff !== null)
<div class="cbx-host-frame">
    {{-- Before the first paint: the side bar as the person left it (back-office.js keeps the choice) --}}
    <script>try{if(localStorage.getItem('cbx-host-sidebar')==='folded'&&!matchMedia('(max-width: 767px)').matches){document.currentScript.parentElement.classList.add('cbx-host-frame-folded')}}catch(e){}</script>
    @include('cbx::parts.frame-sidebar')
    <div class="cbx-host-frame-main">
        @include('cbx::parts.frame-topbar')
        <main class="cbx-host-frame-content">
            @include('cbx::messages')
            <div class="cbx-host-page cbx-host-back-office">
{!! $body !!}
            </div>
        </main>
    </div>
    <div class="cbx-host-frame-shade" hidden></div>
</div>
@else
@include('cbx::messages')
<div class="cbx-host-page cbx-host-back-office">
{!! $body !!}
</div>
@endif
@include('cbx::parts.body-end')
</body>
</html>
