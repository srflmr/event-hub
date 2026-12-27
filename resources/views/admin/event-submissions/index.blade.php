@extends('layout.default')

@section('title', 'Pengajuan kegiatan - Event Hub')

@section('content')
    <x-page-header title="Pengajuan kegiatan" subtitle="Pengajuan dari penyelenggara, mulai dari kegiatan terdekat." />

    <form method="GET" action="{{ route('admin.event-submissions.index') }}" class="card mb-4" role="search" aria-label="Cari pengajuan">
        <details class="eh-filter" @if ($activeFilterCount > 0) open @endif>
            <summary>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                <span>Cari dan filter</span>
                @if ($activeFilterCount > 0)
                    <span class="ms-auto small fw-normal text-body-secondary">{{ $activeFilterCount }} aktif</span>
                @endif
            </summary>

            <div class="eh-filter-body">
                <div class="eh-form-row">
                    <div class="eh-filter-search">
                        <x-form.label for="search">Cari</x-form.label>
                        <x-form.input name="search" type="search" :value="$filters['search'] ?? ''" maxlength="100"
                            placeholder="Judul kegiatan" />
                        <x-form.error name="search" />
                    </div>

                    <div class="eh-filter-select">
                        <x-form.label for="type">Jenis</x-form.label>
                        <select id="type" name="type" @class(['form-select', 'is-invalid' => $errors->has('type')])>
                            <option value="">Semua jenis</option>
                            @foreach (['create' => 'Kegiatan baru', 'update' => 'Perubahan', 'cancel' => 'Pembatalan', 'delete' => 'Penghapusan'] as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['type'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-form.error name="type" />
                    </div>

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

                    <div class="eh-filter-submit">
                        <div class="eh-filter-buttons">
                            <button type="submit" class="btn btn-primary">Terapkan</button>
                            <a class="btn btn-outline-primary d-sm-none" href="{{ route('admin.event-submissions.index') }}">Hapus filter</a>
                            @if ($activeFilterCount > 0)
                                <a class="btn btn-link d-none d-sm-inline-block" href="{{ route('admin.event-submissions.index') }}">Hapus filter</a>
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
                    <h2 class="h5 mt-3 mb-2">Tidak ada pengajuan yang cocok</h2>
                    <p class="text-body-secondary mb-3">Coba kata kunci lain atau hapus sebagian filter.</p>
                    <a class="btn btn-outline-primary" href="{{ route('admin.event-submissions.index') }}">Hapus filter</a>
                @else
                    <i class="bi bi-inbox fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-0">Tidak ada pengajuan yang menunggu</h2>
                @endif
            </div>
        </div>
    @else
        <p class="small text-body-secondary mb-3">Menampilkan {{ $events->firstItem() }}–{{ $events->lastItem() }} dari {{ $events->total() }} kegiatan</p>

        <div class="eh-table-card">
            <table class="table eh-table eh-table-wide-labels">
                <caption class="visually-hidden">Daftar pengajuan kegiatan</caption>
                <thead>
                    <tr>
                        <th scope="col">Kegiatan</th>
                        <th scope="col">Pengajuan</th>
                        <th scope="col" class="eh-col-fit">Waktu kegiatan</th>
                        <th scope="col" class="eh-col-fit">Menunggu sejak</th>
                        <th scope="col" class="eh-col-fit">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($events as $event)
                        @php($since = $event->submissions->first()->created_at)
                        <tr>
                            <td class="eh-table-title">
                                <a href="{{ route('admin.event-submissions.show', $event) }}">{{ $event->title }}</a>
                                <div class="small fw-normal text-body-secondary">{{ $event->organizer->name }}</div>
                            </td>
                            <td data-label="Pengajuan">{{ $event->submissions->countBy('type_label')->map(fn (int $count, string $label) => $count > 1 ? "{$label} ({$count})" : $label)->implode(', ') }}</td>
                            <td data-label="Waktu kegiatan" class="eh-col-fit">
                                <time datetime="{{ $event->starts_at->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($event->starts_at) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($event->starts_at) }}</span></time>
                            </td>
                            <td data-label="Menunggu sejak" class="eh-col-fit">
                                <time datetime="{{ $since->toAtomString() }}"><span class="eh-date">{{ \App\Support\IndonesianDate::short($since) }}</span> <span class="eh-time">{{ \App\Support\IndonesianDate::time($since) }}</span></time>
                            </td>
                            <td data-label="Aksi" class="eh-col-fit">
                                <a class="btn btn-sm btn-primary" href="{{ route('admin.event-submissions.show', $event) }}">Periksa<span class="visually-hidden"> {{ $event->title }}</span></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $events->onEachSide(1)->links() }}</div>
    @endif
@endsection
