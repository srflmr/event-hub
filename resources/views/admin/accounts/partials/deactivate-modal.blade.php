@php
    $withdrawn = array_keys(array_filter([
        "{$account->cancellable_registrations_count} pendaftaran" => $account->cancellable_registrations_count > 0,
        "{$account->waitlist_places_count} antrean" => $account->waitlist_places_count > 0,
    ]));
@endphp

<div class="modal fade eh-modal" id="deactivate-account-{{ $account->id }}" tabindex="-1"
    aria-labelledby="deactivate-account-{{ $account->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="deactivate-account-{{ $account->id }}-title" class="modal-title h5">Nonaktifkan akun {{ $account->name }}?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p @class(['mb-0' => $account->role === 'admin'])>Pemilik akun tidak bisa masuk sampai akun ini diaktifkan lagi.</p>
                @if ($withdrawn !== [])
                    <p>{{ \App\Support\IndonesianList::join($withdrawn) }} kegiatan mendatang akan dibatalkan dan tidak dipulihkan saat akun diaktifkan lagi.</p>
                @endif
                @if ($account->role === 'participant')
                    <p class="mb-0">Riwayat kegiatannya tetap tersimpan.</p>
                @elseif ($account->role === 'organizer')
                    <p class="mb-0">Kegiatannya tetap berjalan dan bisa dikelola Anggota tim atau admin.</p>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('admin.accounts.deactivate', $account) }}">
                    @csrf
                    <button type="submit" class="btn btn-danger">Nonaktifkan</button>
                </form>
            </div>
        </div>
    </div>
</div>
