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
