<div class="row g-4 align-items-start">
    <div class="col-lg-8">
        <div class="d-flex flex-column gap-4">
            <section class="card" aria-labelledby="event-detail-title">
                <div class="card-body p-4">
                    <h2 id="event-detail-title" class="h5 mb-3">Detail kegiatan</h2>
                    <dl class="eh-info mb-0">
                        <div class="eh-info-row">
                            <dt>Kategori</dt>
                            <dd>{{ $event->category_label }}</dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Bentuk kegiatan</dt>
                            <dd>{{ $event->format_label }}</dd>
                        </div>
                        @if (in_array($event->format, ['online', 'hybrid'], true))
                            <div class="eh-info-row">
                                <dt>Tautan online</dt>
                                <dd>
                                    <a href="{{ $event->online_url }}" rel="noopener noreferrer" target="_blank" class="text-break">{{ $event->online_url }}</a>
                                </dd>
                            </div>
                        @endif
                        {{-- Ringkasan has the quota in its numbers --}}
                        @if ($showQuota ?? false)
                            <div class="eh-info-row">
                                <dt>Kuota</dt>
                                <dd>{{ $event->quota }}</dd>
                            </div>
                        @endif
                        <div class="eh-info-row">
                            <dt>Terbuka untuk</dt>
                            <dd>{{ $event->audience_label }}</dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Batas pendaftaran</dt>
                            <dd>
                                <time datetime="{{ $event->registration_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->registration_closes_at) }}</time>
                            </dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Kontak panitia</dt>
                            <dd>
                                {{ $event->contact_name }}<br>
                                <a href="{{ $event->contact_phone_uri }}">{{ $event->contact_phone_display }}</a>
                            </dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Masa ulasan</dt>
                            <dd>{{ $event->review_period_days }} hari</dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Ulasan dibuka</dt>
                            <dd>
                                <time datetime="{{ $event->review_opens_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_opens_at) }}</time>
                            </dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Ulasan ditutup</dt>
                            <dd>
                                <time datetime="{{ $event->review_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}</time>
                            </dd>
                        </div>
                    </dl>
                </div>
            </section>

            <section class="card" aria-labelledby="event-description-title">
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
    </div>

    <div class="col-lg-4 d-flex flex-column gap-4">
        @if ($event->approved_at === null || $event->status === 'upcoming')
            @include('manage.events.partials.waitlist')
        @endif

        <section class="card" aria-labelledby="event-poster-title">
            <div class="card-body p-4">
                <h2 id="event-poster-title" class="h5 mb-3">Poster</h2>
                @if ($event->poster)
                    <img src="{{ Storage::url($event->poster) }}" alt="Poster {{ $event->title }}" width="400" height="500"
                        class="eh-poster-full">
                @else
                    <p class="text-body-secondary mb-0">Kegiatan ini belum punya poster.</p>
                @endif
            </div>
        </section>
    </div>
</div>
