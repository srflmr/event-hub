@extends('layout.default')

@section('title', $event->title.' - Ulasan - Kelola kegiatan - Event Hub')

@section('content')
    @include('manage.events.partials.header')
    @include('manage.events.partials.tabs', ['active' => 'ulasan'])

    @if ($reviews->total() === 0)
        <div class="card">
            <div class="card-body text-center py-5 px-4">
                <i class="bi bi-star fs-2 text-body-secondary" aria-hidden="true"></i>
                <h2 class="h5 mt-3 mb-2">Belum ada ulasan</h2>
                <p class="text-body-secondary mb-0">
                    @if ($event->cancelled_at !== null)
                        Kegiatan dibatalkan, jadi tidak ada ulasan.
                    @elseif ($event->reviewPeriodEnded())
                        Masa ulasan berakhir pada <time datetime="{{ $event->review_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}</time>.
                    @else
                        Peserta yang tercatat hadir bisa memberi ulasan mulai <time datetime="{{ $event->review_opens_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_opens_at) }}</time> sampai <time datetime="{{ $event->review_closes_at->toAtomString() }}">{{ \App\Support\IndonesianDate::longWithTime($event->review_closes_at) }}</time>.
                    @endif
                </p>
            </div>
        </div>
    @else
        @php
            $stars = (int) round($event->reviews_avg_rating);
        @endphp
        <div class="row g-4 align-items-start">
            <div class="col-lg-4">
                <section class="card" aria-labelledby="rating-summary-title">
                    <div class="card-body p-4">
                        <h2 id="rating-summary-title" class="h5 mb-3">Ringkasan rating</h2>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <p class="eh-rating-value mb-0">{{ \App\Models\Event::formatRating($event->reviews_avg_rating) }} / 5</p>
                            <span class="eh-rating-stars eh-rating-stars-lg" aria-hidden="true">
                                @for ($i = 1; $i <= 5; $i++)
                                    <i class="bi {{ $i <= $stars ? 'bi-star-fill' : 'bi-star' }}"></i>
                                @endfor
                            </span>
                        </div>
                        <p class="small text-body-secondary mt-1 mb-3">dari {{ $event->reviews_count }} ulasan</p>
                        <ul class="list-unstyled mb-0 eh-rating-distribution">
                            @foreach ($distribution as $rating => $count)
                                <li>
                                    <span class="eh-rating-label">{{ $rating }}<i class="bi bi-star-fill" aria-hidden="true"></i><span class="visually-hidden"> bintang</span></span>
                                    <span class="eh-rating-bar" aria-hidden="true"><span style="width: {{ (int) round($count / $event->reviews_count * 100) }}%"></span></span>
                                    <span class="eh-rating-count fw-semibold">{{ $count }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>
            <div class="col-lg-8">
                <section class="card" aria-labelledby="review-list-title">
                    <h2 id="review-list-title" class="visually-hidden">Daftar ulasan</h2>
                    <ul class="list-unstyled mb-0 eh-review-list">
                        @foreach ($reviews as $review)
                            <li>
                                <div class="eh-review-head">
                                    <span class="eh-rating-stars" role="img" aria-label="{{ $review->rating }} dari 5 bintang">
                                        @for ($i = 1; $i <= 5; $i++)
                                            <i class="bi {{ $i <= $review->rating ? 'bi-star-fill' : 'bi-star' }}" aria-hidden="true"></i>
                                        @endfor
                                    </span>
                                    <span class="small text-body-secondary">{{ $review->is_anonymous ? 'Anonim' : $review->reviewer_name }}, <time datetime="{{ $review->created_at->toAtomString() }}">{{ \App\Support\IndonesianDate::short($review->created_at) }}</time></span>
                                    @can('delete', [$review, $event])
                                        <button type="button" class="btn btn-sm btn-outline-danger ms-auto" data-bs-toggle="modal"
                                            data-bs-target="#delete-review-{{ $review->id }}">Hapus</button>
                                    @endcan
                                </div>
                                @if ($review->comment !== null)
                                    <x-long-text type="comment" class="mt-2">{!! nl2br(e($review->comment)) !!}</x-long-text>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
                <div class="mt-4">{{ $reviews->onEachSide(1)->links() }}</div>
                @foreach ($reviews as $review)
                    @can('delete', [$review, $event])
                        @include('manage.reviews.partials.delete-modal', ['event' => $event, 'review' => $review])
                    @endcan
                @endforeach
            </div>
        </div>
    @endif
@endsection

@section('scripts')
    <script src="{{ asset('js/tabs.js') }}" defer></script>
    <script src="{{ asset('js/long-text.js') }}" defer></script>
@endsection
