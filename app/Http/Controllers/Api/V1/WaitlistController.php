<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Event;
use App\Models\Registration;
use App\Services\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class WaitlistController extends ApiController
{
    public function __construct(private readonly RegistrationService $service) {}

    /**
     * Put the participant in the waitlist, or register the participant when a seat became free.
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('create', Registration::class);

        $request->validate(['confirm_conflict' => ['boolean']]);
        $this->service->joinWaitlist($request->user(), $event, $request->boolean('confirm_conflict'));

        return $this->created($request, $event);
    }

    /**
     * Take the participant out of the waitlist.
     */
    public function destroy(Request $request, Event $event): Response
    {
        $this->service->leaveWaitlist($request->user(), $event);

        return response()->noContent();
    }
}
