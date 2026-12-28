<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Event;
use App\Models\Review;
use App\Services\ReviewService;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ReviewController extends ApiController
{
    public function __construct(private readonly ReviewService $service) {}

    /**
     * List the reviews of the event, newest first, with the number of reviews per rating.
     */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        return $this->reviews($request, $event);
    }

    /**
     * Delete a review after the review period ended.
     */
    public function destroy(Request $request, Event $event, Review $review): Response|JsonResponse
    {
        if ($request->user()->cannot('delete', [$review, $event])) {
            return ApiError::notPossibleNow();
        }

        $this->service->moderate($request->user(), $event, $review);

        return response()->noContent();
    }
}
