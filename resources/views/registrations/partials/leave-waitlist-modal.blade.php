<div class="modal fade eh-modal" id="leave-waitlist-modal" tabindex="-1" aria-labelledby="leave-waitlist-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="leave-waitlist-modal-title" class="modal-title h5">Tinggalkan antrean?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">Jika ikut antrean lagi, Anda berada di urutan terakhir.</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('events.waitlist.destroy', $event) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Tinggalkan antrean</button>
                </form>
            </div>
        </div>
    </div>
</div>
