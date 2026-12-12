@can('cancel', $event)
    <div class="modal fade eh-modal" id="cancel-event-modal" tabindex="-1" aria-labelledby="cancel-event-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 id="cancel-event-modal-title" class="modal-title h5">Batalkan kegiatan?</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    {{ $event->title }} akan ditandai dibatalkan dan pendaftarannya ditutup. Pendaftar dan antrean akan
                    diberi tahu lewat email. Pembatalan tidak bisa ditarik.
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
                    {{ $event->title }} dan posternya akan dihapus permanen.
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
