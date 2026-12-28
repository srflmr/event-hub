@extends('layout.default')

@section('title', 'Kehadiran susulan '.$event->title.' - Event Hub')

@section('content')
    <nav aria-label="Jejak halaman" class="mb-3">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="{{ route('my-events.index', ['tab' => 'riwayat']) }}">Kegiatan saya</a></li>
            <li class="breadcrumb-item active" aria-current="page">Kehadiran susulan</li>
        </ol>
    </nav>

    <div class="row">
        <div class="col-lg-7">
            <section class="card">
                <div class="card-body p-4">
                    <h1 class="h4 mb-3">Kehadiran susulan</h1>
                    <dl class="eh-info mb-3">
                        <div class="eh-info-row">
                            <dt>Kegiatan</dt>
                            <dd><a href="{{ route('events.show', $event) }}">{{ $event->title }}</a></dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Selesai</dt>
                            <dd><time datetime="{{ $event->ends_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->ends_at) }}</time></dd>
                        </div>
                        <div class="eh-info-row">
                            <dt>Batas pengajuan</dt>
                            <dd><time datetime="{{ $event->late_attendance_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->late_attendance_closes_at) }}</time></dd>
                        </div>
                    </dl>

                    @switch($submission?->status)
                        @case('pending')
                            <x-status-box tone="info" heading="Menunggu keputusan">Penyelenggara akan memeriksa bukti Anda.</x-status-box>
                            @break

                        @case('approved')
                            @if ($attended)
                                <div class="alert alert-success d-flex gap-2 mb-0" role="status">
                                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                                    <div>
                                        <div class="fw-semibold">Disetujui</div>
                                        <div class="small">Kehadiran Anda tercatat.</div>
                                    </div>
                                </div>
                            @else
                                {{-- A manager cancelled the attendance after approving it --}}
                                <x-status-box tone="neutral" heading="Kehadiran dibatalkan">Kehadiran yang disetujui sudah dibatalkan penyelenggara.</x-status-box>
                            @endif
                            @break

                        @case('rejected')
                            <x-status-box tone="warning" heading="Ditolak">{{ $submission->decision_note !== null ? 'Catatan penyelenggara: '.$submission->decision_note : '' }}</x-status-box>
                            @break

                        @case('expired')
                            <x-status-box tone="neutral" heading="Tidak diproses">Masa ulasan berakhir sebelum pengajuan ini diputuskan.</x-status-box>
                            @break

                        @default
                            <form method="POST" action="{{ route('events.late-attendance.store', $event) }}" enctype="multipart/form-data">
                                @csrf
                                <x-form.group>
                                    <x-form.label for="proof">Bukti kehadiran</x-form.label>
                                    <div @class(['eh-upload', 'is-invalid' => $errors->has('proof')])>
                                        <input type="file" id="proof" name="proof" accept="image/jpeg,image/png,image/webp" class="eh-upload-input"
                                            required aria-describedby="proof-help">
                                        <i class="bi bi-upload" aria-hidden="true"></i>
                                        <span class="eh-upload-text" data-default="Pilih berkas atau seret ke sini">Pilih berkas atau seret ke sini</span>
                                    </div>
                                    <div id="proof-help" class="form-text">Screenshot (kegiatan online) atau foto (kegiatan onsite). JPG, PNG, atau WEBP, maksimal 2 MB.</div>
                                    <x-form.error name="proof" class="d-block" />
                                </x-form.group>
                                <button type="submit" class="btn btn-primary">Ajukan kehadiran susulan</button>
                                <p class="small text-body-secondary mt-3 mb-0">Formulir hanya bisa dikirim sekali per pendaftaran. Bukti disimpan privat dan hanya dilihat penyelenggara kegiatan ini serta admin.</p>
                            </form>
                    @endswitch
                </div>
            </section>
        </div>
    </div>
@endsection

@if ($submission === null)
    @section('scripts')
        <script src="{{ asset('js/upload.js') }}" defer></script>
    @endsection
@endif
