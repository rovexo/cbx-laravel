{{-- What CBX wants in the head of the page: meta tags, styles, scripts. The order is CBX's own; keep it. --}}
@foreach ($page->metaTags as $name => $content)
<meta name="{{ $name }}" content="{{ $content }}">
@endforeach
@if ($page->canonicalUrl !== '')
<link rel="canonical" href="{{ $page->canonicalUrl }}">
@endif
@include('cbx::parts.assets')
