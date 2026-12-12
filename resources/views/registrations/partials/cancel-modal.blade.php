<div class="modal fade eh-modal" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="{{ $id }}-title" class="modal-title h5">Batalkan pendaftaran?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                Kursi Anda di {{ $event->title }} akan dilepas. Anda bisa mendaftar lagi selama kuota masih ada dan
                pendaftaran belum ditutup.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('events.registration.destroy', $event) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Batalkan pendaftaran</button>
                </form>
            </div>
        </div>
    </div>
</div>
