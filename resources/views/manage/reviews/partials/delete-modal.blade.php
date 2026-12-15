<div class="modal fade eh-modal" id="delete-review-{{ $review->id }}" tabindex="-1"
    aria-labelledby="delete-review-{{ $review->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="delete-review-{{ $review->id }}-title" class="modal-title h5">Hapus ulasan?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                Ulasan ini akan dihapus permanen dan tidak dihitung lagi dalam rata-rata rating.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('manage.events.reviews.destroy', [$event, $review]) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Hapus ulasan</button>
                </form>
            </div>
        </div>
    </div>
</div>
