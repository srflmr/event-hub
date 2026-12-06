@extends('layout.default')

@section('title', 'Beranda - Event Hub')

@section('content')
    @php
        $search = $filters['search'] ?? null;
    @endphp

    <x-page-header title="Kegiatan kampus"
        :subtitle="$search !== null ? 'Hasil pencarian untuk “'.$search.'”.' : 'Temukan seminar, workshop, kompetisi, dan kegiatan lain di Dummy University.'" />

    <form method="GET" action="{{ route('home') }}" class="mb-4" role="search" aria-label="Cari dan filter kegiatan">
        {{-- Below 992px the navbar has no search field, so the page shows one.
             It still submits while hidden, so applying filters keeps the keyword. --}}
        <div class="eh-search-row mb-3 d-lg-none">
            <div class="eh-search-field">
                <i class="bi bi-search" aria-hidden="true"></i>
                <label for="search" class="visually-hidden">Cari kegiatan</label>
                <x-form.input name="search" type="search" :value="$search ?? ''" maxlength="100" placeholder="Cari kegiatan" />
            </div>
            <button type="submit" class="btn btn-primary">Cari</button>
        </div>
        <x-form.error name="search" class="d-block mb-3" />

        <div class="card">
            <details class="eh-filter" @if ($activeFilterCount > 0) open @endif>
                <summary>
                    <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    <span>Filter dan urutan</span>
                    @if ($activeFilterCount > 0)
                        <span class="ms-auto small fw-normal text-body-secondary">{{ $activeFilterCount }} aktif</span>
                    @endif
                </summary>

                <div class="eh-filter-body">
                    <div class="eh-form-row eh-filter-fill">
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

                        <div class="eh-filter-select">
                            <x-form.label for="format">Bentuk kegiatan</x-form.label>
                            <select id="format" name="format" @class(['form-select', 'is-invalid' => $errors->has('format')])>
                                <option value="">Semua bentuk</option>
                                @foreach (['offline' => 'Onsite', 'online' => 'Online', 'hybrid' => 'Hybrid'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['format'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="format" />
                        </div>

                        <div class="eh-filter-select">
                            <x-form.label for="time">Waktu</x-form.label>
                            <select id="time" name="time" @class(['form-select', 'is-invalid' => $errors->has('time')])>
                                @foreach (['upcoming' => 'Akan datang', 'ongoing' => 'Berlangsung', 'finished' => 'Selesai'] as $value => $label)
                                    <option value="{{ $value }}" @selected($time === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="time" />
                        </div>

                        <div class="eh-filter-select">
                            <x-form.label for="audience">Terbuka untuk</x-form.label>
                            <select id="audience" name="audience" @class(['form-select', 'is-invalid' => $errors->has('audience')])>
                                <option value="">Semua pilihan</option>
                                @foreach (['public' => 'Umum', 'campus' => 'Warga kampus', 'students' => 'Mahasiswa saja'] as $value => $label)
                                    <option value="{{ $value }}" @selected(($filters['audience'] ?? '') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="audience" />
                        </div>

                        <div class="eh-filter-select">
                            <x-form.label for="sort">Urutkan</x-form.label>
                            <select id="sort" name="sort" @class(['form-select', 'is-invalid' => $errors->has('sort')])>
                                @foreach (['nearest' => 'Terdekat dari hari ini', 'farthest' => 'Terjauh dari hari ini', 'newest' => 'Baru ditambahkan'] as $value => $label)
                                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <x-form.error name="sort" />
                        </div>

                        <div class="eh-filter-submit">
                            <div class="eh-filter-buttons">
                                <button type="submit" class="btn btn-primary">Terapkan</button>
                                <a class="btn btn-outline-primary d-sm-none" href="{{ route('home') }}">Hapus filter</a>
                                @if ($search !== null || $activeFilterCount > 0)
                                    <a class="btn btn-link d-none d-sm-inline-block" href="{{ route('home') }}">Hapus filter</a>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </details>
        </div>
    </form>

    @if ($events->isEmpty())
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                @if ($search !== null || $activeFilterCount > 0)
                    <i class="bi bi-search fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-2">Tidak ada kegiatan yang cocok</h2>
                    <p class="text-body-secondary mb-3">Coba kata kunci lain atau hapus sebagian filter.</p>
                    <a class="btn btn-outline-primary" href="{{ route('home') }}">Hapus filter</a>
                @else
                    <i class="bi bi-calendar-event fs-2 text-body-secondary" aria-hidden="true"></i>
                    <h2 class="h5 mt-3 mb-2">Belum ada kegiatan yang akan datang</h2>
                    <p class="text-body-secondary mb-0">Kegiatan baru akan tampil di sini.</p>
                @endif
            </div>
        </div>
    @else
        <p class="small text-body-secondary mb-3">Menampilkan {{ $events->firstItem() }}–{{ $events->lastItem() }} dari {{ $events->total() }} kegiatan</p>

        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 eh-event-grid">
            @foreach ($events as $event)
                <div class="col">
                    <x-event-card :event="$event" />
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $events->links() }}</div>
    @endif
@endsection
