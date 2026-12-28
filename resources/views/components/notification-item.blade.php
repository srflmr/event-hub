@props(['notification', 'compact' => false])

{{-- Opening a notification marks it as read, so the row is a button that sends a form --}}
<form method="POST" action="{{ route('notifications.open', $notification->id) }}">
    @csrf
    @method('PUT')
    <button type="submit" @class(['eh-notification', 'eh-notification-unread' => $notification->unread(), 'eh-notification-compact dropdown-item' => $compact])>
        <span class="eh-notification-dot" aria-hidden="true"></span>
        <span class="eh-notification-text">
            @if ($notification->unread())
                <span class="visually-hidden">Belum dibaca:</span>
            @endif
            {{ $notification->data['message'] }}
        </span>
        <time class="eh-notification-time" datetime="{{ $notification->created_at->toAtomString() }}">{{ \App\Support\IndonesianDate::ago($notification->created_at) }}</time>
    </button>
</form>
