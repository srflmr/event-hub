<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\MyEventResource;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    /**
     * Get the number of rows per page the client asked for, 15 by default and 50 at most.
     */
    protected function perPage(Request $request): int
    {
        $validated = $request->validate(['per_page' => ['integer', 'between:1,50']], [], ['per_page' => 'jumlah per halaman']);

        return (int) ($validated['per_page'] ?? 15);
    }

    /**
     * Answer with the event as the list of the participant now shows it.
     */
    protected function created(Request $request, Event $event): JsonResponse
    {
        return (new MyEventResource(Event::ofParticipant($request->user())->findOrFail($event->id)))
            ->response()
            ->setStatusCode(201);
    }
}
