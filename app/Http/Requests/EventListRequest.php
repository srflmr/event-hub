<?php

namespace App\Http\Requests;

use App\Models\Event;
use App\Support\SearchTerm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The search, filters and sort order of the public event list, shared by the web and the API.
 */
class EventListRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(['seminar', 'workshop', 'competition', 'other'])],
            'format' => ['nullable', Rule::in(['offline', 'online', 'hybrid'])],
            'time' => ['nullable', Rule::in(['upcoming', 'ongoing', 'finished'])],
            'audience' => ['nullable', Rule::in(array_keys(Event::AUDIENCES))],
            'sort' => ['nullable', Rule::in(['nearest', 'farthest', 'newest'])],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'search' => 'kata kunci',
            'category' => 'kategori',
            'format' => 'bentuk kegiatan',
            'time' => 'waktu',
            'audience' => 'Terbuka untuk',
            'sort' => 'urutan',
        ];
    }

    /**
     * Get the filters with the default time and sort order filled in.
     *
     * @return array<string, ?string>
     */
    public function filters(): array
    {
        $filters = $this->safe()->only(['search', 'category', 'format', 'time', 'audience', 'sort']);

        return [...$filters, 'time' => $filters['time'] ?? 'upcoming', 'sort' => $filters['sort'] ?? 'nearest'];
    }

    /**
     * Get the approved events that match, with their organizer and the seat counts, in the chosen order.
     *
     * @return Builder<Event>
     */
    public function events(): Builder
    {
        $filters = $this->filters();
        // "Nearest to today" means the soonest start for coming events and
        // the latest start for finished ones.
        $nearestDirection = $filters['time'] === 'finished' ? 'desc' : 'asc';

        $query = Event::query()
            ->select([
                'id', 'organizer_id', 'title', 'category', 'poster', 'format', 'location', ...Event::AUDIENCE_FIELDS,
                'starts_at', 'ends_at', 'registration_closes_at', 'quota', 'waitlist_status', 'approved_at', 'cancelled_at',
            ])
            ->with('organizer:id,name')
            ->withCount(Event::seatCounts())
            ->status($filters['time'])
            // One closure keeps the OR conditions from bypassing the other filters.
            ->when($filters['search'] ?? null, fn (Builder $query, string $search) => $query->where(
                fn (Builder $query) => $query
                    ->where('title', 'like', SearchTerm::contains($search))
                    ->orWhere('description', 'like', SearchTerm::contains($search))
                    ->orWhereHas('organizer', fn (Builder $query) => $query->where('name', 'like', SearchTerm::contains($search)))
            ))
            ->when($filters['category'] ?? null, fn (Builder $query, string $category) => $query->where('category', $category))
            ->when($filters['format'] ?? null, fn (Builder $query, string $format) => $query->where('format', $format))
            ->when($filters['audience'] ?? null, fn (Builder $query, string $audience) => $query->where('audience', $audience));

        match ($filters['sort']) {
            'newest' => $query->latest(),
            'nearest' => $query->orderBy('starts_at', $nearestDirection),
            'farthest' => $query->orderBy('starts_at', $nearestDirection === 'asc' ? 'desc' : 'asc'),
        };

        return $query->orderBy('id');
    }
}
