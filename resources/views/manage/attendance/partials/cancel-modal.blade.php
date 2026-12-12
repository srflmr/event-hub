<div class="modal fade eh-modal" id="cancel-attendance-{{ $registration->id }}" tabindex="-1"
    aria-labelledby="cancel-attendance-{{ $registration->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="cancel-attendance-{{ $registration->id }}-title" class="modal-title h5">Batalkan tanda hadir?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                Tanda hadir {{ $registration->user->name }} akan dihapus. Peserta bisa memasukkan kode hadir lagi selama kegiatan masih berlangsung.
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('manage.events.attendance.destroy', [$event, $registration]) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Batalkan tanda hadir</button>
                </form>
            </div>
        </div>
    </div>
</div>
