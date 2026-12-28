<?php

namespace App\Http\Controllers;

use App\Exceptions\ReviewRefused;
use App\Models\Event;
use App\Models\Registration;
use App\Services\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * Save the participant's review for an event they attended. The name is shown unless they choose to be anonymous.
     */
    public function store(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $data = $this->validated($request);

        try {
            $this->service->create($request->user(), $event, $data);
        } catch (ReviewRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    }

    /**
     * Change the participant's own review.
     */
    public function update(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        $data = $this->validated($request);

        try {
            $this->service->update($request->user(), $event, $data);
        } catch (ReviewRefused $e) {
            return redirect()->route('events.show', $event)->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Perubahan disimpan.');
    }

    /**
     * Delete the participant's own review.
     */
    public function destroy(Request $request, Event $event): RedirectResponse
    {
        Gate::authorize('create', Registration::class);

        try {
            $this->service->delete($request->user(), $event);
        } catch (ReviewRefused $e) {
            return redirect()->route('events.show', $event)->with('error', $e->getMessage());
        }

        return redirect()->route('events.show', $event)->with('success', 'Ulasan dihapus.');
    }

    /**
     * @return array{rating: int, comment: ?string, is_anonymous: bool}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate(
            [
                'rating' => ['required', 'integer', 'between:1,5'],
                'comment' => ['nullable', 'string', 'max:1000'],
                'is_anonymous' => ['boolean'],
            ],
            [],
            ['rating' => 'rating', 'comment' => 'komentar', 'is_anonymous' => 'pilihan anonim'],
        );

        return [
            'rating' => (int) $validated['rating'],
            'comment' => $validated['comment'] ?? null,
            'is_anonymous' => $request->boolean('is_anonymous'),
        ];
    }
}
