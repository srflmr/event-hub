<div class="modal fade eh-modal" id="withdraw-submission-{{ $submission->id }}" tabindex="-1"
    aria-labelledby="withdraw-submission-{{ $submission->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="withdraw-submission-{{ $submission->id }}-title" class="modal-title h5">Tarik pengajuan?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">Admin tidak akan memeriksa pengajuan ini lagi.</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('manage.events.submissions.destroy', [$event, $submission]) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Tarik pengajuan</button>
                </form>
            </div>
        </div>
    </div>
</div>
