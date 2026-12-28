<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Event;
use App\Models\Registration;
use App\Services\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ReviewController extends ApiController
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * Save the review of the participant.
     */
    public function store(ReviewRequest $request, Event $event): JsonResponse
    {
        Gate::authorize('create', Registration::class);

        return (new ReviewResource($this->service->create($request->user(), $event, $request->review())))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Replace the review of the participant.
     */
    public function update(ReviewRequest $request, Event $event): ReviewResource
    {
        Gate::authorize('create', Registration::class);

        return new ReviewResource($this->service->update($request->user(), $event, $request->review()));
    }

    /**
     * Delete the review of the participant.
     */
    public function destroy(Request $request, Event $event): Response
    {
        Gate::authorize('create', Registration::class);

        $this->service->delete($request->user(), $event);

        return response()->noContent();
    }
}
