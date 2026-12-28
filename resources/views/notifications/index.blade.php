@extends('layout.default')

@section('title', 'Notifikasi - Event Hub')

@section('content')
    <x-page-header title="Notifikasi" subtitle="Pemberitahuan juga dikirim ke email Anda.">
        @if (auth()->user()->unreadNotificationsCount() > 0)
            <x-slot:actions>
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    @method('PUT')
                    <button type="submit" class="btn btn-outline-primary">Tandai semua sudah dibaca</button>
                </form>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($notifications->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-bell fs-2 text-body-secondary" aria-hidden="true"></i>
                <h2 class="h5 mt-3 mb-0">Belum ada notifikasi</h2>
            </div>
        </div>
    @else
        <div class="card overflow-hidden">
            <ul class="list-unstyled mb-0 eh-notification-list">
                @foreach ($notifications as $notification)
                    <li><x-notification-item :notification="$notification" /></li>
                @endforeach
            </ul>
        </div>

        <div class="mt-4">{{ $notifications->onEachSide(1)->links() }}</div>
    @endif
@endsection
