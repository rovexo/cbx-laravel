{{--
    CBX's links, styles and scripts for the head, without the page's title, description and canonical address. The order is
    CBX's own; keep it. The links are what CBX names beside the canonical address: the catalogue for customers' assistants
    (rel="ai-catalog") is one.
--}}
@foreach ($page->headLinks as $link)
<link rel="{{ $link['relation'] }}" href="{{ $link['url'] }}"@if ($link['type'] !== '') type="{{ $link['type'] }}"@endif>
@endforeach
@foreach ($page->stylesheets as $url => $media)
<link rel="stylesheet" href="{{ $url }}" media="{{ $media }}">
@endforeach
@foreach ($page->styles as $css)
<style>{!! $css !!}</style>
@endforeach
@foreach ($page->scripts as $url => $script)
<script type="{{ $script['type'] }}" src="{{ $url }}" @if ($script['defer']) defer @endif @if ($script['async']) async @endif></script>
@endforeach
@foreach ($page->headCode as $code)
<script>{!! $code !!}</script>
@endforeach
