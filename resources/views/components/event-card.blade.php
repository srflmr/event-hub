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
        <div class="eh-event-labels">
            <span class="eh-label-category">{{ $event->category_label }}</span>
            @if ($event->hasStarted())
                <x-status-label :tone="$event->status_tone">{{ $event->status_label }}</x-status-label>
            @endif
        </div>
        <h2 class="eh-event-title"><a class="stretched-link" href="{{ route('events.show', $event) }}">{{ $event->title }}</a></h2>
        <ul class="eh-event-facts">
            <li>
                <i class="bi bi-calendar3" aria-hidden="true"></i><time datetime="{{ $event->starts_at->toAtomString() }}">{{ \App\Support\IndonesianDate::short($event->starts_at) }}</time><span class="eh-event-time-compact"> {{ \App\Support\IndonesianDate::timeRange($event->starts_at, $event->ends_at) }}</span>
            </li>
            <li class="eh-event-fact-time"><i class="bi bi-clock" aria-hidden="true"></i>{{ \App\Support\IndonesianDate::timeRange($event->starts_at, $event->ends_at) }}</li>
            <li><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $event->format === 'online' ? 'Online' : $event->location }}</li>
        </ul>
        <div class="eh-event-foot">
            <span class="eh-event-organizer">{{ $event->organizer->name }}</span>
            @if ($seats)
                <span @class(['eh-seats', 'eh-seats-'.$seats['tone'] => $seats['tone'] !== 'closed', 'text-body-secondary' => $seats['tone'] === 'closed'])>{{ $seats['text'] }}</span>
            @endif
        </div>
    </div>
</article>
