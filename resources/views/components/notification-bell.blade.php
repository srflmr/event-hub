@php
    $unread = auth()->user()->unreadNotificationsCount();
    $notifications = auth()->user()->notifications()->limit(10)->get();
@endphp

<li class="nav-item dropdown eh-bell">
    {{-- A link, so without JavaScript it opens the page with all notifications --}}
    <a class="nav-link eh-bell-toggle" href="{{ route('notifications.index') }}" role="button" data-bs-toggle="dropdown"
        aria-expanded="false" aria-label="Notifikasi{{ $unread > 0 ? ', '.$unread.' belum dibaca' : '' }}">
        <i class="bi bi-bell" aria-hidden="true"></i>
        @if ($unread > 0)
            <span class="eh-bell-count" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>
        @endif
    </a>
    <div class="dropdown-menu dropdown-menu-end eh-notification-menu">
        <h2 class="eh-notification-menu-title">Notifikasi</h2>
        @if ($notifications->isEmpty())
            <p class="small text-body-secondary px-3 py-3 mb-0">Belum ada notifikasi.</p>
        @else
            <ul class="list-unstyled mb-0 eh-notification-list">
                @foreach ($notifications as $notification)
                    <li><x-notification-item :notification="$notification" compact /></li>
                @endforeach
            </ul>
        @endif
        <a class="dropdown-item eh-notification-menu-all" href="{{ route('notifications.index') }}">Lihat semua notifikasi</a>
    </div>
</li>
