@props(['event'])

@php
    $seats = $event->seatSummary();
@endphp

<article class="card h-100 eh-event-card">
    <div class="eh-event-poster">
        <img src="{{ $event->poster_url }}" alt="{{ $event->poster ? 'Poster '.$event->title : '' }}" width="400" height="500"
            loading="lazy">
        <div class="eh-date-block" aria-hidden="true">
            <span class="eh-date-block-month">{{ \App\Support\IndonesianDate::shortMonth($event->starts_at) }}</span>
            <span class="eh-date-block-day">{{ $event->starts_at->day }}</span>
        </div>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2">
            <span class="eh-label-category">{{ $event->category_label }}</span>
            @if ($event->hasStarted())
                <x-status-label :tone="$event->status_tone">{{ $event->status_label }}</x-status-label>
            @endif
        </div>
        <h2 class="eh-event-title"><a class="stretched-link" href="{{ route('events.show', $event) }}">{{ $event->title }}</a></h2>
        <ul class="eh-event-facts">
            <li>
                <i class="bi bi-calendar3" aria-hidden="true"></i><time datetime="{{ $event->starts_at->toAtomString() }}">{{ \App\Support\IndonesianDate::short($event->starts_at) }}</time>
            </li>
            <li><i class="bi bi-clock" aria-hidden="true"></i>{{ \App\Support\IndonesianDate::timeRange($event->starts_at, $event->ends_at) }}</li>
            <li><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $event->format === 'online' ? 'Online' : $event->location }}</li>
        </ul>
        <div class="eh-event-foot">
            <span>{{ $event->organizer->name }}</span>
            @if ($seats)
                <span @class(['eh-seats', 'eh-seats-'.$seats['tone'] => $seats['tone'] !== 'ditutup', 'text-body-secondary' => $seats['tone'] === 'ditutup'])>{{ $seats['text'] }}</span>
            @endif
        </div>
    </div>
</article>
