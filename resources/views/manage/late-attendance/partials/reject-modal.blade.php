<div class="modal fade eh-modal" id="reject-late-{{ $submission->id }}" tabindex="-1"
    aria-labelledby="reject-late-{{ $submission->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('manage.events.late-attendance.reject', [$event, $submission]) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h2 id="reject-late-{{ $submission->id }}-title" class="modal-title h5">Tolak pengajuan {{ $submission->registration->user->name }}?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="decision-note-{{ $submission->id }}">Catatan untuk peserta (opsional)</label>
                <textarea id="decision-note-{{ $submission->id }}" name="decision_note" class="form-control" rows="3" maxlength="1000"
                    placeholder="Contoh: foto tidak menunjukkan lokasi kegiatan"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <button type="submit" class="btn btn-danger">Tolak pengajuan</button>
            </div>
        </form>
    </div>
</div>
