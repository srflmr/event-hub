{{-- Follows Laravel's notification email, so this email looks like the other emails. Keep the lines flush left: Markdown turns indented lines into code. --}}
@use('App\Support\IndonesianDate')
@use('App\Support\MarkdownText')
<x-mail::message>
# @lang('Hello!')

Anda terdaftar di kegiatan berikut.

**{{ MarkdownText::escape($event->title) }}**

{{ IndonesianDate::range($event->starts_at, $event->ends_at) }}

{{ $event->format === 'online' ? 'Online' : MarkdownText::escape($event->location) }}

@if ($event->format !== 'offline')
{{-- The link itself stays on the detail page, where only registered participants see it --}}
Tautan kegiatan ada di halaman detail kegiatan.

@endif
<x-mail::button :url="route('events.show', $event)">
Lihat kegiatan
</x-mail::button>

@if ($event->registrationCancellable())
Pendaftaran bisa dibatalkan di halaman detail kegiatan sampai {{ IndonesianDate::longWithTime($event->registration_cancel_until) }}.
@endif

@lang('Regards,')<br>
{{ config('app.name') }}

<x-slot:subcopy>
@lang(
    "If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\n".
    'into your web browser:',
    [
        'actionText' => 'Lihat kegiatan',
    ]
) <span class="break-all">[{{ route('events.show', $event) }}]({{ route('events.show', $event) }})</span>
</x-slot:subcopy>
</x-mail::message>
