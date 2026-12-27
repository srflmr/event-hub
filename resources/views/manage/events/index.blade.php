@extends('layout.default')

@section('title', auth()->user()->eventListTitle().' - Event Hub')

@section('content')
    @php
        // Links keep the organizer a team member is looking at
        $listParameters = $teams->isEmpty() ? [] : ['organizer' => $owner->id];
    @endphp

    <x-page-header :title="auth()->user()->eventListTitle()"
        :subtitle="$all ? 'Rekap dan pengelolaan semua kegiatan di Event Hub.' : 'Akun penyelenggara: '.$owner->name">
        @can('create', \App\Models\Event::class)
            <x-slot:actions>
                <a class="btn btn-primary" href="{{ route('manage.events.create', $listParameters) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> Buat kegiatan</a>
            </x-slot:actions>
        @endcan
    </x-page-header>

    @if ($teams->count() > 1)
        {{-- tabs.js opens the picked organizer; without JavaScript the Buka button sends the form. --}}
        <form method="GET" action="{{ route('manage.events.index') }}" class="eh-organizer-picker mb-4">
            <label for="organizer-picker" class="form-label">Penyelenggara</label>
            <div class="eh-search-row">
                <select id="organizer-picker" name="organizer" class="form-select" autocomplete="off" data-section-picker>
                    @foreach ($teams as $team)
                        <option value="{{ $team->id }}" data-url="{{ route('manage.events.index', ['organizer' => $team->id]) }}" @selected($team->is($owner))>{{ $team->name }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" class="btn btn-primary">Buka</button></noscript>
            </div>
        </form>
    @endif

    <section class="eh-summary mb-4" aria-label="Rekap kegiatan">
        <div class="eh-summary-item">
            <div class="eh-summary-label">Total kegiatan</div>
            <div class="eh-summary-value">{{ $summary['events'] }}</div>
        </div>
        @if ($all)
            <div class="eh-summary-item">
                <div class="eh-summary-label">Akan datang</div>
                <div class="eh-summary-value">{{ $summary['upcoming'] }}</div>
            </div>
        @endif
        <div class="eh-summary-item">
            <div class="eh-summary-label">Total pendaftar</div>
            <div class="eh-summary-value">{{ $summary['registered'] }}</div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Total hadir</div>
            <div class="eh-summary-value">{{ $summary['attended'] }}</div>
        </div>
        <div class="eh-summary-item">
            <div class="eh-summary-label">Rata-rata rating</div>
            <div class="eh-summary-value">{{ $summary['rating'] ? $summary['rating'].' / 5' : '–' }}</div>
        </div>
    </section>

    <form method="GET" action="{{ route('manage.events.index') }}" class="card mb-4" role="search"
        aria-label="Cari kegiatan">
        @foreach ($listParameters as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <details class="eh-filter" @if ($activeFilterCount > 0) open @endif>
            <summary>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                <span>Cari dan filter</span>
                @if ($activeFilterCount > 0)
                    <span class="ms-auto small fw-normal text-body-secondary">{{ $activeFilterCount }} aktif</span>
                @endif
            </summary>

            <div class="eh-filter-body">
                <div class="eh-form-row eh-filter-wide">
                    <div class="eh-filter-search">
                        <x-form.label for="search">Cari</x-form.label>
                        <x-form.input name="search" type="search" :value="$filters['search'] ?? ''" maxlength="100"
                            placeholder="Judul kegiatan" />
                        <x-form.error name="search" />
                    </div>

                    @if ($all)
                        <div class="eh-filter-select">
                            <x-form.label for="organizer">Penyelenggara</x-form.label>
                            <select id="organizer" name="organizer" @class(['form-select', 'is-invalid' => $errors->has('organizer')])>
                                <option value="">Semua penyelenggara</option>
                                @foreach ($organizers as $organizer)
                                    <option value="{{ $organizer->id }}" @selected((string) ($filters['organizer'] ?? '') === (string) $organizer->id)>{{ $organizer->name }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="organizer" />
                        </div>

                        <div class="eh-filter-select">
                            <x-form.label for="category">Kategori</x-form.label>
                            <select id="category" name="category" @class(['form-select', 'is-invalid' => $errors->has('category')])>
                                <option value="">Semua kategori</option>
                                @foreach (['seminar' => 'Seminar', 'workshop' => 'Workshop', 'competition' => 'Kompetisi', 'other' => 'Kegiatan lainnya'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['category'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="category" />
                        </div>
                    @endif

                    <div class="eh-filter-select">
                        <x-form.label for="status">Status</x-form.label>
                        <select id="status" name="status" @class(['form-select', 'is-invalid' => $errors->has('status')])>
                            <option value="">Semua status</option>
                            @foreach (['pending' => 'Menunggu persetujuan', 'rejected' => 'Ditolak', 'upcoming' => 'Akan datang', 'ongoing' => 'Berlangsung', 'finished' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-form.error name="status" />
                    </div>

                    <div class="eh-filter-submit">
                        <div class="eh-filter-buttons">
                            <button type="submit" class="btn btn-primary">Terapkan</button>
                            <a class="btn btn-outline-primary d-sm-none" href="{{ route('manage.events.index', $listParameters) }}">Hapus filter</a>
                            @if ($activeFilterCount > 0)
                                <a class="btn btn-link d-none d-sm-inline-block" href="{{ route('manage.events.index', $listParameters) }}">Hapus filter</a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </details>
    </form>

    @if ($events->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                @if ($activeFilterCount > 0)
                    <i class="bi bi-search fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-2">Tidak ada kegiatan yang cocok</h2>
                    <p class="text-body-secondary mb-3">Coba kata kunci lain atau hapus sebagian filter.</p>
                    <a class="btn btn-outline-primary" href="{{ route('manage.events.index', $listParameters) }}">Hapus filter</a>
                @else
                    <i class="bi bi-calendar-event fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-2">Belum ada kegiatan</h2>
                    <p class="text-body-secondary mb-3">{{ $all ? 'Kegiatan yang dibuat penyelenggara akan tampil di sini.' : ($teams->isEmpty() ? 'Kegiatan yang Anda buat akan tampil di sini.' : 'Kegiatan '.$owner->name.' akan tampil di sini.') }}</p>
                    @can('create', \App\Models\Event::class)
                        <a class="btn btn-primary" href="{{ route('manage.events.create', $listParameters) }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> Buat kegiatan</a>
                    @endcan
                @endif
            </div>
        </div>
    @else
        <div class="eh-table-card">
            <table class="table eh-table eh-table-wide-labels">
                <caption class="visually-hidden">{{ $all ? 'Daftar semua kegiatan' : 'Daftar kegiatan yang dikelola' }}</caption>
                <thead>
                    <tr>
                        <th scope="col">Kegiatan</th>
                        @if ($all)
                            <th scope="col">Penyelenggara</th>
                        @endif
                        <th scope="col" class="eh-col-fit">Waktu</th>
                        <th scope="col" class="eh-col-fit">Status</th>
                        <th scope="col" class="eh-num eh-col-fit">Pendaftar</th>
                        <th scope="col" class="eh-num eh-col-fit">Antrean</th>
                        <th scope="col" class="eh-num eh-col-fit">Hadir</th>
                        @unless ($all)
                            <th scope="col" class="eh-num eh-col-fit">Tanpa pendaftaran</th>
                        @endunless
                        <th scope="col" class="eh-num eh-col-fit">Rating</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($events as $event)
                        @php
                            $attendanceOpened = $event->attendanceOpened();
                            $rating = $event->hasStarted() ? \App\Models\Event::formatRating($event->reviews_avg_rating) : null;
                        @endphp
                        <tr>
                            <td class="eh-table-title"><a href="{{ route('manage.events.show', $event) }}">{{ $event->title }}</a></td>
                            @if ($all)
                                <td data-label="Penyelenggara">{{ $event->organizer->name }}</td>
                            @endif
                            <td data-label="Waktu" class="eh-col-fit">
                                <time datetime="{{ $event->starts_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($event->starts_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($event->starts_at) }}</span></time>
                            </td>
                            <td data-label="Status" class="eh-col-fit">
                                <x-status-label :tone="$event->listStatus()['tone']">{{ $event->listStatus()['text'] }}</x-status-label>
                            </td>
                            <td data-label="Pendaftar" class="eh-num eh-col-fit">{{ $event->registered_count }} / {{ $event->quota }}</td>
                            <td data-label="Antrean" class="eh-num eh-col-fit">{{ $event->waitlisted_count }}</td>
                            @if ($all)
                                {{-- Admins see one attendance total: registered plus walk-in --}}
                                <td data-label="Hadir" class="eh-num eh-col-fit">{{ $attendanceOpened ? $event->attended_count + $event->walk_in_count : '–' }}</td>
                            @else
                                <td data-label="Hadir" class="eh-num eh-col-fit">{{ $attendanceOpened ? $event->attended_count : '–' }}</td>
                                <td data-label="Tanpa pendaftaran" class="eh-num eh-col-fit">{{ $attendanceOpened ? $event->walk_in_count : '–' }}</td>
                            @endif
                            <td data-label="Rating" class="eh-num eh-col-fit">{{ $rating ?? '–' }}</td>
                            <td class="eh-col-fit">
                                <div class="eh-table-actions">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('manage.events.show', $event) }}">Kelola</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $events->onEachSide(1)->links() }}</div>
    @endif
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
@endsection
