<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\MyEventResource;
use App\Models\Event;
use App\Models\Registration;
use App\Services\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class RegistrationController extends ApiController
{
    public function __construct(private readonly RegistrationService $service) {}

    /**
     * List every event the participant registered for, waits for or attended, latest event first.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Registration::class);

        return MyEventResource::collection(Event::ofParticipant($request->user())
            ->with(Event::AUDIENCE_RELATIONS)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request))
            ->withQueryString());
    }

    /**
     * Register the participant for the event.
     */
    public function store(Request $request, Event $event): JsonResponse
    {
        Gate::authorize('create', Registration::class);

        $request->validate(['confirm_conflict' => ['boolean']]);
        $this->service->register($request->user(), $event, $request->boolean('confirm_conflict'));

        return $this->created($request, $event);
    }

    /**
     * Cancel the registration of the participant.
     */
    public function destroy(Request $request, Event $event): Response
    {
        $this->service->cancel($request->user(), $event);

        return response()->noContent();
    }
}
