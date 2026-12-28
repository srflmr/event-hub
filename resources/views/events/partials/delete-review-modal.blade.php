<div class="modal fade eh-modal" id="delete-review-modal" tabindex="-1" aria-labelledby="delete-review-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="delete-review-modal-title" class="modal-title h5">Hapus ulasan?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">Ulasan Anda dihapus permanen. Anda bisa mengirim ulasan baru sampai {{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}.</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('events.review.destroy', $event) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Hapus ulasan</button>
                </form>
            </div>
        </div>
    </div>
</div>
