@php
    $active = $teamMember->accepted_at !== null;
    $name = $teamMember->member->name;
@endphp

<div class="modal fade eh-modal" id="remove-member-{{ $teamMember->id }}" tabindex="-1"
    aria-labelledby="remove-member-{{ $teamMember->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="remove-member-{{ $teamMember->id }}-title" class="modal-title h5">{{ $active ? "Keluarkan {$name}?" : "Batalkan undangan {$name}?" }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                {{ $active ? 'Ia tidak bisa lagi mengelola kegiatan '.auth()->user()->name.'. Pengajuan yang sudah ia buat tetap diproses.' : "{$name} tidak bisa lagi menerima undangan ini." }}
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('team.destroy', $teamMember) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">{{ $active ? 'Keluarkan' : 'Batalkan undangan' }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
