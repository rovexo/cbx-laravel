{{-- What CBX wants before the end of the body --}}
@foreach ($page->bodyCode as $code)
<script>{!! $code !!}</script>
@endforeach
