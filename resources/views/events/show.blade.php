@extends('layout.default')

@section('title', $event->title.' - Event Hub')

@section('content')
    @php
        $quotaPercent = $event->quota > 0 ? min(100, (int) round($event->registered_count / $event->quota * 100)) : 0;
    @endphp

    <nav aria-label="Jejak halaman" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('home') }}">Beranda</a></li>
            <li class="breadcrumb-item active" aria-current="page">{{ $event->title }}</li>
        </ol>
    </nav>

    <div class="eh-event-detail">
        <div class="eh-detail-head">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="eh-label-category">{{ $event->category_label }}</span>
                <x-status-label :tone="$event->listStatus()['tone']">{{ $event->listStatus()['text'] }}</x-status-label>
            </div>
            <h1 class="mb-2">{{ $event->title }}</h1>
            <p class="text-body-secondary mb-0">Diselenggarakan oleh {{ $event->organizer->name }}</p>
        </div>

        <section class="card eh-detail-action d-md-none" aria-label="Pendaftaran">
            <div class="card-body">
                @include('events.partials.action', ['placement' => 'top'])
            </div>
        </section>

        <div class="eh-detail-poster eh-event-poster">
            <img src="{{ $event->poster_url }}" alt="{{ $event->poster ? 'Poster '.$event->title : '' }}" width="400" height="500">
            <div class="eh-date-block eh-date-block-lg" aria-hidden="true">
                <span class="eh-date-block-month">{{ \App\Support\IndonesianDate::shortMonth($event->starts_at) }}</span>
                <span class="eh-date-block-day">{{ $event->starts_at->day }}</span>
            </div>
        </div>

        <section class="card eh-detail-info" aria-labelledby="event-info-title">
            <div class="card-body p-4">
                <h2 id="event-info-title" class="h5 mb-3">Informasi kegiatan</h2>
                <dl class="eh-info mb-0">
                    <div class="eh-info-row">
                        <dt>Tanggal</dt>
                        <dd>
                            <time datetime="{{ $event->starts_at->toAtomString() }}">{{ \App\Support\IndonesianDate::long($event->starts_at) }}</time>
                        </dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Waktu</dt>
                        <dd>{{ \App\Support\IndonesianDate::timeRange($event->starts_at, $event->ends_at) }}</dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Bentuk kegiatan</dt>
                        <dd>{{ $event->format_label }}</dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Lokasi</dt>
                        <dd>
                            {{ $event->format === 'online' ? 'Online' : $event->location }}
                            @if ($event->format !== 'offline')
                                {{-- The link itself is only for registered participants --}}
                                @if ($action['registration']?->status === 'registered' && ! in_array($action['state'], ['not_approved', 'cancelled'], true))
                                    <div><a href="{{ $event->online_url }}" class="text-break" rel="noopener noreferrer">{{ $event->online_url }}</a></div>
                                @else
                                    <div class="small text-body-secondary">Tautan kegiatan dibagikan kepada peserta terdaftar.</div>
                                @endif
                            @endif
                        </dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Kuota</dt>
                        <dd>
                            Terisi {{ $event->registered_count }} dari {{ $event->quota }}{{ $event->waitlisted_count > 0 ? ', antrean '.$event->waitlisted_count : '' }}
                            <div class="eh-quota-bar" aria-hidden="true"><span style="width: {{ $quotaPercent }}%"></span></div>
                        </dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Batas pendaftaran</dt>
                        <dd>
                            <time datetime="{{ $event->registration_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->registration_closes_at) }}</time>
                        </dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Terbuka untuk</dt>
                        <dd>{{ $event->audience_label }}</dd>
                    </div>
                    <div class="eh-info-row">
                        <dt>Kontak panitia</dt>
                        <dd>
                            {{ $event->contact_name }}<br>
                            <a href="{{ $event->contact_phone_uri }}">{{ $event->contact_phone_display }}</a>
                        </dd>
                    </div>
                </dl>

                <div class="eh-event-action-inline d-none d-md-block">
                    @include('events.partials.action', ['placement' => 'inline'])
                </div>
            </div>
        </section>

        <section class="card eh-detail-desc" aria-labelledby="event-description-title">
            <div class="card-body p-4">
                <h2 id="event-description-title" class="h5 mb-3">Deskripsi</h2>
                <x-long-text>{!! nl2br(e($event->description)) !!}</x-long-text>
                @if ($event->requirements)
                    <h3 class="h6 fw-semibold mt-3 mb-2">Syarat peserta</h3>
                    <p class="eh-text-lines mb-0">{!! nl2br(e($event->requirements)) !!}</p>
                @endif
            </div>
        </section>
    </div>

    {{-- The action partial renders twice, so its buttons share this one modal --}}
    @if ($action['state'] === 'registered' && $event->registrationCancellable())
        @include('registrations.partials.cancel-modal', ['id' => 'cancel-registration-modal', 'event' => $event])
    @elseif ($action['state'] === 'reviewed' && ! $event->reviewPeriodEnded())
        @include('events.partials.delete-review-modal')
    @elseif ($action['state'] === 'waitlisted')
        @include('registrations.partials.leave-waitlist-modal')
    @elseif ($action['conflicts']->isNotEmpty())
        @include('registrations.partials.conflict-modal', ['conflicts' => $action['conflicts'], 'waitlist' => $action['state'] === 'waitlist'])
    @endif
@endsection

@section('scripts')
    <script src="{{ asset('js/long-text.js') }}" defer></script>
@endsection
