<?php

namespace App\Http\Controllers;

use App\Models\PpdbTargetSchool;
use App\Models\PpdbVisit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class PpdbTaskController extends Controller
{
    /**
     * Short task list for a field officer: the schools they may visit today.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $today = now()->toDateString();

        $targets = PpdbTargetSchool::query()
            ->visibleTo($user)
            ->where(fn ($query) => $query
                ->where('pic_user_id', $user->id)
                ->orWhereNull('pic_user_id'))
            ->with('pic:id,name')
            ->withCount(['visits as verified_visits_count' => fn ($query) => $query->where('is_verified', true)])
            ->withMax('visits as last_visit_date', 'visit_date')
            ->withMax(['visits as my_last_visit_date' => fn ($query) => $query->where('user_id', $user->id)], 'visit_date')
            ->orderBy('name')
            ->get()
            ->map(fn (PpdbTargetSchool $target) => [
                'id' => $target->id,
                'name' => $target->name,
                'district' => $target->district,
                'city' => $target->city,
                'address' => $target->address,
                'pic' => $target->pic?->name,
                'assigned_to_me' => $target->pic_user_id === $user->id,
                'has_coordinates' => $target->hasCoordinates(),
                'verified_visits_count' => $target->verified_visits_count,
                'last_visit_date' => $target->last_visit_date,
                // withMax() returns the raw date-time, so compare only the day part.
                'done_today' => $target->my_last_visit_date !== null
                    && Carbon::parse($target->my_last_visit_date)->toDateString() === $today,
            ])
            ->sortBy([['done_today', 'asc'], ['assigned_to_me', 'desc'], ['name', 'asc']])
            ->values();

        return Inertia::render('Ppdb/Tasks', [
            'targets' => $targets,
            'methods' => PpdbVisit::METHODS,
            'radius' => PpdbTargetSchool::VISIT_RADIUS_METERS,
            'today' => $today,
            'stats' => [
                'total' => $targets->count(),
                'done_today' => $targets->where('done_today', true)->count(),
                'remaining' => $targets->where('done_today', false)->count(),
            ],
        ]);
    }
}
