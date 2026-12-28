<form method="POST" action="{{ route('events.review.store', $event) }}" class="eh-review-form mt-3" id="{{ $placement === 'inline' ? 'ulasan' : 'ulasan-atas' }}">
    @csrf
    <h3 class="h6 fw-semibold mb-2">Beri ulasan</h3>
    <fieldset class="mb-3">
        <legend class="visually-hidden">Rating</legend>
        <div class="eh-rating-input">
            @for ($i = 1; $i <= 5; $i++)
                <input type="radio" class="visually-hidden" name="rating" value="{{ $i }}"
                    id="review-rating-{{ $placement }}-{{ $i }}" @checked((int) old('rating') === $i) required>
                <label for="review-rating-{{ $placement }}-{{ $i }}">
                    <i class="bi bi-star" aria-hidden="true"></i><i class="bi bi-star-fill" aria-hidden="true"></i>
                    <span class="visually-hidden">{{ $i }} bintang</span>
                </label>
            @endfor
        </div>
        <x-form.error name="rating" class="d-block" />
    </fieldset>
    <x-form.label for="review-comment-{{ $placement }}">Komentar (opsional)</x-form.label>
    <textarea id="review-comment-{{ $placement }}" name="comment" rows="3" maxlength="1000"
        placeholder="Tulis tanggapan Anda tentang kegiatan ini" aria-describedby="review-help-{{ $placement }}"
        @class(['form-control', 'is-invalid' => $errors->has('comment')])>{{ old('comment') }}</textarea>
    <x-form.error name="comment" />
    <div class="form-check mt-3">
        {{-- Without this hidden value, an unchecked box would be missing from the old input --}}
        <input type="hidden" name="is_anonymous" value="0">
        <input type="checkbox" class="form-check-input" name="is_anonymous" value="1"
            id="review-anonymous-{{ $placement }}" @checked((bool) old('is_anonymous', false)) aria-describedby="review-help-{{ $placement }}">
        <label class="form-check-label" for="review-anonymous-{{ $placement }}">Kirim sebagai anonim</label>
    </div>
    <button type="submit" class="btn btn-primary mt-3">Kirim ulasan</button>
    <p id="review-help-{{ $placement }}" class="text-body-secondary small mt-2 mb-0">Nama Anda tampil di ulasan, kecuali Anda memilih anonim.</p>
</form>
