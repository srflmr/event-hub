@php($type = Str::lower($submission->type_label))

<div class="modal fade eh-modal" id="approve-submission-{{ $submission->id }}" tabindex="-1"
    aria-labelledby="approve-submission-{{ $submission->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="approve-submission-{{ $submission->id }}-title" class="modal-title h5">Setujui {{ $type }} {{ $event->title }}?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                {{ $submission->type === 'cancel' ? 'Pendaftar dan antrean diberi tahu.' : 'Kegiatan dan posternya dihapus permanen.' }}
                @if ($submission->type === 'delete' && $event->attendances_count > 0)
                    Data kehadiran {{ $event->attendances_count }} orang ikut dihapus.
                @endif
                @if ($updates->isNotEmpty())
                    Pengajuan perubahan untuk kegiatan ini tidak diproses.
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('admin.event-submissions.approve', $event) }}">
                    @csrf
                    <input type="hidden" name="submissions[{{ $submission->id }}]" value="{{ $submission->version() }}">
                    <button type="submit" class="btn btn-danger">Setujui {{ $type }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
