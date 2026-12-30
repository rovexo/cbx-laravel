{{-- What a form of the section $at answered: a problem or what was done. Empty otherwise. --}}
<div class="cbx-host-security-answer" aria-live="polite">
    @if ($problem['at'] === $at && $problem['text'] !== '')
    <div class="cbx-host-message cbx-host-message-error" role="alert">{{ $problem['text'] }}</div>
    @elseif ($done['at'] === $at && $done['text'] !== '')
    <div class="cbx-host-message cbx-host-message-success" role="status">{{ $done['text'] }}</div>
    @endif
</div>
