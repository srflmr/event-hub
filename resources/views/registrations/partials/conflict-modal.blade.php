<div class="modal fade eh-modal" id="conflict-modal" tabindex="-1" aria-labelledby="conflict-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="conflict-modal-title" class="modal-title h5">Jadwal bentrok</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @if ($conflicts->count() === 1)
                    Waktunya bentrok dengan {{ $conflicts->first()->title }} ({{ $conflicts->first()->schedule_label }}).
                    Anda tetap bisa terdaftar di keduanya.
                @else
                    <p class="mb-2">Waktunya bentrok dengan:</p>
                    <ul class="mb-2">
                        @foreach ($conflicts as $conflict)
                            <li>{{ $conflict->title }} ({{ $conflict->schedule_label }})</li>
                        @endforeach
                    </ul>
                    Anda tetap bisa terdaftar di semuanya.
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route($waitlist ? 'events.waitlist.store' : 'events.registration.store', $event) }}">
                    @csrf
                    <input type="hidden" name="confirm_conflict" value="1">
                    <button type="submit" class="btn btn-primary">{{ $waitlist ? 'Tetap ikut antrean' : 'Tetap daftar' }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
