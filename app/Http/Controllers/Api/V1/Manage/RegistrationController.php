<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\RegistrantResource;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RegistrationController extends ApiController
{
    /**
     * List the registered participants, then the waitlist.
     */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100']], [], ['search' => 'cari']);

        return RegistrantResource::collection($event->registrations()
            ->forManagers($filters['search'] ?? null)
            ->paginate($this->perPage($request))
            ->withQueryString());
    }
}
