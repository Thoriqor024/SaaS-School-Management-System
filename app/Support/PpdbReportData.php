<?php

namespace App\Support;

use App\Models\PpdbOriginImport;
use App\Models\PpdbOriginRow;
use App\Models\PpdbTargetSchool;
use App\Models\PpdbVisit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Builds the monitoring payload shared by the dashboard, the report page and the exports.
 */
class PpdbReportData
{
    public static function build(User $user, ?string $schoolId = null, ?string $importId = null): array
    {
        $targets = PpdbTargetSchool::query()
            ->visibleTo($user)
            ->when($schoolId, fn ($q, $value) => $q->where('school_id', $value))
            ->with(['school:id,name', 'pic:id,name'])
            ->withCount([
                'visits as visits_count',
                'visits as verified_visits_count' => fn ($q) => $q->where('is_verified', true),
                'visits as out_of_range_count' => fn ($q) => $q->where('is_verified', false),
            ])
            ->withMax('visits as last_visit_date', 'visit_date')
            ->orderBy('name')
            ->get();

        $visits = PpdbVisit::query()
            ->whereIn('target_school_id', $targets->pluck('id'))
            ->with(['user:id,name', 'targetSchool:id,name'])
            ->orderByDesc('visit_date')
            ->get();

        $visitsByTarget = $visits->groupBy('target_school_id');

        $imports = PpdbOriginImport::query()
            ->visibleTo($user)
            ->when($schoolId, fn ($q, $value) => $q->where('school_id', $value))
            ->orderByDesc('parsed_at')
            ->get(['id', 'school_id', 'period_label', 'original_name', 'format', 'total_rows', 'matched_rows', 'parsed_at']);

        $import = $importId ? $imports->firstWhere('id', $importId) : $imports->first();

        $originBySchool = collect();
        $applicantsTotal = 0;
        $applicantsUnmatched = 0;
        $unmatchedNames = collect();

        if ($import) {
            $rows = PpdbOriginRow::query()
                ->where('import_id', $import->id)
                ->get(['id', 'raw_name', 'target_school_id', 'applicant_count']);

            $applicantsTotal = (int) $rows->sum('applicant_count');
            $originBySchool = $rows
                ->filter(fn (PpdbOriginRow $row) => $row->target_school_id !== null)
                ->groupBy('target_school_id')
                ->map(fn (Collection $group) => (int) $group->sum('applicant_count'));

            $unmatched = $rows->filter(fn (PpdbOriginRow $row) => $row->target_school_id === null);
            $applicantsUnmatched = (int) $unmatched->sum('applicant_count');
            $unmatchedNames = $unmatched->sortByDesc('applicant_count')->take(8)->pluck('raw_name')->values();
        }

        $visitedTargetIds = $targets
            ->filter(fn (PpdbTargetSchool $target) => $target->verified_visits_count > 0)
            ->pluck('id');

        $applicantsFromVisited = (int) $visitedTargetIds->sum(fn ($id) => (int) ($originBySchool[$id] ?? 0));

        $verifiedVisits = $visits->where('is_verified', true);
        $brochuresTotal = (int) $verifiedVisits->sum('brochure_count');
        $audienceTotal = (int) $verifiedVisits->sum('audience_count');

        $schoolRows = $targets->map(function (PpdbTargetSchool $target) use ($visitsByTarget, $originBySchool, $applicantsTotal) {
            $targetVisits = $visitsByTarget->get($target->id, collect());
            $verified = $targetVisits->where('is_verified', true);
            $applicants = (int) ($originBySchool[$target->id] ?? 0);
            $brochures = (int) $verified->sum('brochure_count');
            $audience = (int) $verified->sum('audience_count');
            $lastVisit = $targetVisits->first();

            return [
                'id' => $target->id,
                'name' => $target->name,
                'npsn' => $target->npsn,
                'level' => $target->level,
                'status' => $target->status,
                'district' => $target->district,
                'city' => $target->city,
                'latitude' => $target->latitude,
                'longitude' => $target->longitude,
                'estimated_students' => $target->estimated_students,
                'pic' => $target->pic?->name,
                'state' => $verified->isNotEmpty() ? 'visited' : ($targetVisits->isNotEmpty() ? 'out_of_range' : 'pending'),
                'visits' => $targetVisits->count(),
                'verified_visits' => $verified->count(),
                'out_of_range' => $targetVisits->where('is_verified', false)->count(),
                'last_visit' => $lastVisit?->visit_date?->toDateString(),
                'officers' => $verified->pluck('user.name')->filter()->unique()->values(),
                'applicants' => $applicants,
                'brochures' => $brochures,
                'audience' => $audience,
                'conversion' => $brochures > 0 ? round($applicants / $brochures * 100, 1) : null,
                'share' => $applicantsTotal > 0 ? round($applicants / $applicantsTotal * 100, 1) : 0.0,
                'penetration' => $target->estimated_students
                    ? round($applicants / $target->estimated_students * 100, 1)
                    : null,
            ];
        });

        $petugasRows = $visits->groupBy('user_id')->map(function (Collection $group) use ($originBySchool) {
            $verified = $group->where('is_verified', true);
            $visitedIds = $verified->pluck('target_school_id')->unique();
            $applicants = (int) $visitedIds->sum(fn ($id) => (int) ($originBySchool[$id] ?? 0));
            $brochures = (int) $verified->sum('brochure_count');

            return [
                'id' => $group->first()->user_id,
                'name' => $group->first()->user?->name ?? 'Unknown officer',
                'visits' => $group->count(),
                'verified' => $verified->count(),
                'out_of_range' => $group->where('is_verified', false)->count(),
                'schools' => $visitedIds->count(),
                'applicants' => $applicants,
                'brochures' => $brochures,
                'conversion' => $brochures > 0 ? round($applicants / $brochures * 100, 1) : null,
            ];
        })->sortByDesc('applicants')->values();

        $summary = [
            'targets' => $targets->count(),
            'visited' => $visitedTargetIds->count(),
            'pending' => $targets->count() - $visitedTargetIds->count(),
            'out_of_range' => $targets->filter(fn (PpdbTargetSchool $target) => $target->verified_visits_count === 0 && $target->out_of_range_count > 0)->count(),
            'coverage' => $targets->count() > 0 ? round($visitedTargetIds->count() / $targets->count() * 100, 1) : 0.0,
            'applicants' => $applicantsTotal,
            'applicants_from_visited' => $applicantsFromVisited,
            'applicants_from_unvisited' => max(0, $applicantsTotal - $applicantsFromVisited - $applicantsUnmatched),
            'applicants_unmatched' => $applicantsUnmatched,
            'effectiveness' => $applicantsTotal > 0 ? round($applicantsFromVisited / $applicantsTotal * 100, 1) : 0.0,
            'brochures' => $brochuresTotal,
            'audience' => $audienceTotal,
            'conversion' => $brochuresTotal > 0 ? round($applicantsFromVisited / $brochuresTotal * 100, 1) : null,
            'visits' => $visits->count(),
            'verified_visits' => $visits->where('is_verified', true)->count(),
        ];

        $topSchools = $schoolRows->sortByDesc('applicants')->take(10)->values();

        $recentVisits = $visits->take(10)->map(fn (PpdbVisit $visit) => [
            'id' => $visit->id,
            'school' => $visit->targetSchool?->name,
            'officer' => $visit->user?->name,
            'visit_date' => $visit->visit_date?->toDateString(),
            'outcome' => $visit->outcome,
            'is_verified' => $visit->is_verified,
            'distance_meters' => $visit->distance_meters,
            'notes' => $visit->notes,
        ])->values();

        return [
            'summary' => $summary,
            'schools' => $schoolRows->values(),
            'petugas' => $petugasRows,
            'topSchools' => $topSchools,
            'recentVisits' => $recentVisits,
            'unmatchedNames' => $unmatchedNames,
            'radius' => PpdbTargetSchool::VISIT_RADIUS_METERS,
            'imports' => $imports->map(fn (PpdbOriginImport $row) => [
                'id' => $row->id,
                'period_label' => $row->period_label,
                'original_name' => $row->original_name,
                'format' => $row->format,
                'total_rows' => $row->total_rows,
                'matched_rows' => $row->matched_rows,
                'match_rate' => $row->matchRate(),
                'parsed_at' => $row->parsed_at?->toIso8601String(),
            ])->values(),
            'import' => $import ? [
                'id' => $import->id,
                'period_label' => $import->period_label,
                'original_name' => $import->original_name,
                'format' => $import->format,
                'total_rows' => $import->total_rows,
                'matched_rows' => $import->matched_rows,
                'match_rate' => $import->matchRate(),
                'parsed_at' => $import->parsed_at?->toIso8601String(),
            ] : null,
            'generatedAt' => now()->toIso8601String(),
        ];
    }
}
