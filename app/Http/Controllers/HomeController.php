<?php

namespace App\Http\Controllers;

use App\Http\Requests\EventListRequest;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Show the event list (Beranda) with search, filters, sort and pagination.
     */
    public function index(EventListRequest $request): View
    {
        $filters = $request->filters();
        ['time' => $time, 'sort' => $sort] = $filters;

        $events = $request->events()->paginate(12)->withQueryString();

        $activeFilterCount = count(array_filter([
            $filters['category'] ?? null,
            $filters['format'] ?? null,
            $filters['audience'] ?? null,
            $time !== 'upcoming' ? $time : null,
            $sort !== 'nearest' ? $sort : null,
        ]));

        return view('home', [
            'events' => $events,
            'filters' => $filters,
            'time' => $time,
            'sort' => $sort,
            'activeFilterCount' => $activeFilterCount,
        ]);
    }
}
