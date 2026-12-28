<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\ManagedEventResource;
use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class EventController extends ApiController
{
    /**
     * List the events of every organizer with their recap.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            ...$this->eventFilters(),
            'organizer_id' => ['nullable', 'integer'],
            'category' => ['nullable', Rule::in(['seminar', 'workshop', 'competition', 'other'])],
        ], [], ['search' => 'cari', 'status' => 'status', 'organizer_id' => 'penyelenggara', 'category' => 'kategori']);

        return ManagedEventResource::collection(Event::query()
            ->when($filters['organizer_id'] ?? null, fn (Builder $query, string $organizer) => $query->where('organizer_id', $organizer))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->filterForManagers($filters)
            ->paginate($this->perPage($request))
            ->withQueryString());
    }

    /**
     * Show an event with its attendance code, recap and waiting submissions.
     */
    public function show(Event $event): JsonResponse
    {
        return $this->managedEvent($event);
    }
}
