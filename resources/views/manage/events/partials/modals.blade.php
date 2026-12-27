@can('cancel', $event)
    <div class="modal fade eh-modal" id="cancel-event-modal" tabindex="-1" aria-labelledby="cancel-event-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="cancel-event-modal-title" class="modal-title h5">Batalkan kegiatan?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    Pendaftaran {{ $event->title }} ditutup. Pendaftar dan antrean diberi tahu. Pembatalan tidak bisa ditarik.
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                    <form method="POST" action="{{ route('manage.events.cancel', $event) }}">
                        @csrf
                        <button type="submit" class="btn btn-danger">Batalkan kegiatan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endcan

@can('delete', $event)
    <div class="modal fade eh-modal" id="delete-event-modal" tabindex="-1" aria-labelledby="delete-event-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="delete-event-modal-title" class="modal-title h5">Hapus kegiatan?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    {{ $event->title }} dan posternya dihapus permanen.
                    @if ($event->attended_count + $event->walk_in_count > 0)
                        Data kehadiran {{ $event->attended_count + $event->walk_in_count }} orang ikut dihapus.
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                    <form method="POST" action="{{ route('manage.events.destroy', $event) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger">Hapus kegiatan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endcan

@can('requestCancellation', $event)
    <div class="modal fade eh-modal" id="request-cancel-modal" tabindex="-1" aria-labelledby="request-cancel-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="request-cancel-modal-title" class="modal-title h5">Ajukan pembatalan?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">Selama menunggu persetujuan admin, {{ $event->title }} tetap berjalan seperti biasa.</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                    <form method="POST" action="{{ route('manage.events.submissions.store', $event) }}">
                        @csrf
                        <input type="hidden" name="type" value="cancel">
                        <button type="submit" class="btn btn-danger">Ajukan pembatalan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endcan

@can('requestDeletion', $event)
    <div class="modal fade eh-modal" id="request-delete-modal" tabindex="-1" aria-labelledby="request-delete-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="request-delete-modal-title" class="modal-title h5">Ajukan penghapusan?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">Selama menunggu persetujuan admin, {{ $event->title }} tetap tampil untuk peserta.</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                    <form method="POST" action="{{ route('manage.events.submissions.store', $event) }}">
                        @csrf
                        <input type="hidden" name="type" value="delete">
                        <button type="submit" class="btn btn-danger">Ajukan penghapusan</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endcan

@if ($event->waitlist_status === 'open' && $event->waitlisted_count > 0 && auth()->user()->can('manageWaitlist', $event))
    <div class="modal fade eh-modal" id="stop-waitlist-modal" tabindex="-1" aria-labelledby="stop-waitlist-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('manage.events.waitlist.destroy', $event) }}" class="modal-content">
                @csrf
                @method('DELETE')
                <div class="modal-header">
                    <h2 id="stop-waitlist-modal-title" class="modal-title h5">Nonaktifkan antrean?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <fieldset>
                        <legend class="fs-6 mb-3">Antrean berisi {{ $event->waitlisted_count }} peserta.</legend>
                        <div class="form-check mb-2">
                            <input type="radio" id="people_keep" name="people" value="keep" class="form-check-input" required checked>
                            <label class="form-check-label" for="people_keep">Tutup antrean. Peserta yang sudah ada tetap di antrean.</label>
                        </div>
                        <div class="form-check mb-0">
                            <input type="radio" id="people_remove" name="people" value="remove" class="form-check-input" required>
                            <label class="form-check-label" for="people_remove">Kosongkan antrean. Semua peserta dikeluarkan dan diberi tahu.</label>
                        </div>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                    <button type="submit" class="btn btn-primary">Nonaktifkan antrean</button>
                </div>
            </form>
        </div>
    </div>
@endif
