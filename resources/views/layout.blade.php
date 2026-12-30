{{--
    The page around a view of CBX. $page is what CBX wants in the head and at the end of the body, $body its HTML.
    An application's own layout keeps the parts below and puts its own header and footer around $body: cbx::parts.head
    prints everything CBX wants in the head, its code for the head included.
--}}
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ ($page->title !== '') ? $page->title : config('app.name') }}</title>
@include('cbx::parts.head')
{{-- This bare frame has no look of its own: one rule keeps texts outside CBX's views out of the browser's serif, the others lay out the language links and the currency choice --}}
<style>
.cbx-page { font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
.cbx-languages__list { display: flex; justify-content: flex-end; gap: 1rem; margin: 0; padding: .5rem 1rem; list-style: none; }
.cbx-languages__link { text-decoration: none; }
.cbx-languages__link[aria-current] { font-weight: 600; }
.cbx-currencies { display: flex; justify-content: flex-end; padding: 0 1rem .5rem; }
</style>
</head>
<body class="cbx-page">
@include('cbx::parts.languages')
@include('cbx::parts.currencies')
@include('cbx::messages')
{!! $body !!}
@include('cbx::parts.body-end')
</body>
</html>
