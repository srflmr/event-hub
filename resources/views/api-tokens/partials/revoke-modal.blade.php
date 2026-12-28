<div class="modal fade eh-modal" id="revoke-token-{{ $token->id }}" tabindex="-1"
    aria-labelledby="revoke-token-{{ $token->id }}-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="revoke-token-{{ $token->id }}-title" class="modal-title h5">Cabut token {{ $token->name }}?</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">Aplikasi yang memakai token ini tidak bisa mengakses API lagi.</div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-dismiss="modal">Kembali</button>
                <form method="POST" action="{{ route('api-tokens.destroy', $token) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger">Cabut token</button>
                </form>
            </div>
        </div>
    </div>
</div>
