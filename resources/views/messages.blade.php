{{--
    CBX's messages for the visitor ("Saved.", why a sign-in was refused). $messages comes with the layout's data;
    the texts are filtered HTML. An application's own layout includes this part: @include('cbx::messages')
    The look is CBX's own alert (its Bootstrap, inside .cb-content); the cbx-host-* classes are for your styles.
    The place itself is on every page, empty when there is nothing to say: a script that shows a message later,
    and whoever looks for one, finds it there.
--}}
<div class="cb-content cbx-host-messages">
@foreach (($messages ?? []) as $message)
<div class="alert alert-{{ ['message' => 'success', 'notice' => 'info', 'warning' => 'warning', 'error' => 'danger'][$message['type']] ?? 'info' }} cbx-host-message cbx-host-message-{{ $message['type'] }}" role="{{ in_array($message['type'], ['warning', 'error'], true) ? 'alert' : 'status' }}">{!! $message['text'] !!}</div>
@endforeach
</div>
