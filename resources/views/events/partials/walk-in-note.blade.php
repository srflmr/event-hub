{{-- Someone who came without registering did not enter a code, so say where the attendance comes from. --}}
@if ($action['walkIn'])
    <p class="text-body-secondary small mt-2 mb-0">Kehadiran Anda dicatat panitia.</p>
@endif
