<div class="eh-review-form mt-3" id="{{ $anchor }}">
    <div class="alert alert-success d-flex gap-2 mb-3" role="status">
        <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
        <div>Terima kasih, ulasan Anda sudah tersimpan.</div>
    </div>
    <span class="eh-rating-stars" role="img" aria-label="{{ $review->rating }} dari 5 bintang">
        @for ($i = 1; $i <= 5; $i++)
            <i class="bi {{ $i <= $review->rating ? 'bi-star-fill' : 'bi-star' }}" aria-hidden="true"></i>
        @endfor
    </span>
    @if ($review->comment !== null)
        <x-long-text type="comment" class="mt-2">{!! nl2br(e($review->comment)) !!}</x-long-text>
    @endif
    @if ($review->is_anonymous)
        <p class="small text-body-secondary mt-2 mb-0">Dikirim sebagai anonim.</p>
    @endif
    @unless ($event->reviewPeriodEnded())
        <div class="d-flex flex-wrap gap-2 mt-3">
            <a class="btn btn-outline-primary btn-sm" href="{{ route('events.show', [$event, 'review' => 'edit']) }}#{{ $anchor }}">Ubah ulasan</a>
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#delete-review-modal">Hapus ulasan</button>
        </div>
    @endunless
</div>
