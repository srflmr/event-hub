<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Event;
use App\Services\EventSubmissionService;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SubmissionController extends ApiController
{
    public function __construct(private readonly EventSubmissionService $service) {}

    /**
     * Ask an admin to cancel or delete a published event.
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(['cancel', 'delete'])]], [], ['type' => 'jenis pengajuan'])['type'];

        if ($request->user()->cannot($type === 'cancel' ? 'requestCancellation' : 'requestDeletion', $event)) {
            return ApiError::notPossibleNow();
        }

        $this->service->request($request->user(), $event, $type);

        return $this->managedEvent($event, 202);
    }
}
