<div class="modal fade eh-modal" id="reject-submission-{{ $submission->id }}" tabindex="-1"
    aria-labelledby="reject-submission-{{ $submission->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.event-submissions.reject', [$event, $submission]) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h2 id="reject-submission-{{ $submission->id }}-title" class="modal-title h5">Tolak pengajuan {{ $submission->submitter?->name ?? 'ini' }}?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="admin-note-{{ $submission->id }}">Catatan untuk penyelenggara</label>
                <textarea id="admin-note-{{ $submission->id }}" name="admin_note" class="form-control" rows="3" maxlength="1000" required
                    placeholder="Contoh: Aula Gedung B sudah dipakai pada tanggal ini"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <button type="submit" class="btn btn-danger">Tolak pengajuan</button>
            </div>
        </form>
    </div>
</div>
