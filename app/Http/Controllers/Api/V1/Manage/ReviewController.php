<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\ApiController;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReviewController extends ApiController
{
    /**
     * List the reviews of the event, newest first, with the number of reviews per rating.
     */
    public function index(Request $request, Event $event): AnonymousResourceCollection
    {
        return $this->reviews($request, $event);
    }
}
