<div class="alert alert-warning d-flex gap-2" role="status">
    <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
    <div>Jadwal kegiatan ini bentrok dengan {!! \App\Support\IndonesianList::join($conflicts->map(
        fn ($conflict) => '<a href="'.e(route('events.show', $conflict)).'">'.e($conflict->title).'</a>',
    )) !!}.</div>
</div>
