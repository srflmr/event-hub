<div class="modal fade eh-modal" id="cancel-attendance-{{ $attendance->id }}" tabindex="-1"
    aria-labelledby="cancel-attendance-{{ $attendance->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="cancel-attendance-{{ $attendance->id }}-title" class="modal-title h5">{{ $attendance->is_registered ? 'Batalkan kehadiran?' : 'Hapus dari daftar hadir?' }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                {{ $attendance->attendee_name }} dihapus dari daftar hadir.
                @if ($attendance->review_exists)
                    Ulasannya ikut dihapus dan peserta diberi tahu.
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('manage.events.attendance.destroy', [$event, $attendance]) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">{{ $attendance->is_registered ? 'Batalkan kehadiran' : 'Hapus' }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
