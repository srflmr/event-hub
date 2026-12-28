<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\WalkInRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Attendance;
use App\Models\Event;
use App\Models\Registration;
use App\Services\AttendanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends ApiController
{
    public function __construct(private readonly AttendanceService $service) {}

    /**
     * Create the attendance code of the event, or replace it.
     */
    public function replaceCode(Request $request, Event $event): JsonResponse
    {
        $this->service->replaceCode($request->user(), $event);

        return response()->json(['data' => ['attendance_code' => $event->attendance_code_display]], 201);
    }

    /**
     * Record a registered participant as present.
     */
    public function store(Request $request, Event $event, Registration $registration): JsonResponse
    {
        return $this->recorded($this->service->recordRegistered($request->user(), $event, $registration));
    }

    /**
     * Add someone who came without registering.
     */
    public function storeWalkIn(WalkInRequest $request, Event $event): JsonResponse
    {
        return $this->recorded($this->service->addWalkIn($request->user(), $event, $request->walkIn()));
    }

    private function recorded(Attendance $attendance): JsonResponse
    {
        return (new AttendanceResource($attendance->load('user:id,name,participant_type')))->response()->setStatusCode(201);
    }
}
