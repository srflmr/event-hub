<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pendaftaran berhasil</title>
</head>
<body>
    <p>Halo {{ $recipient->name }},</p>
    <p>Pendaftaran Anda berhasil untuk kegiatan berikut:</p>
    <p>
        <strong>{{ $event->title }}</strong><br>
        {{ \App\Support\IndonesianDate::range($event->starts_at, $event->ends_at) }}<br>
        {{ $event->format === 'online' ? 'Online' : $event->location }}
    </p>
    @if ($event->format !== 'offline')
        {{-- The link itself stays on the detail page, where only registered participants see it --}}
        <p>Tautan kegiatan ada di halaman detail kegiatan.</p>
    @endif
    <p><a href="{{ route('events.show', $event) }}">Lihat kegiatan</a></p>
    <p>Pendaftaran bisa dibatalkan sampai kegiatan dimulai lewat halaman Kegiatan saya.</p>
    <p>Salam,<br>Event Hub</p>
</body>
</html>
