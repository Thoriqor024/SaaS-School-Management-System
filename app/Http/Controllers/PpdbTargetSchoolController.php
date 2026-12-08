<?php

namespace App\Http\Controllers;

use App\Models\PpdbTargetSchool;
use App\Support\OptionLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PpdbTargetSchoolController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->input('search'));

        $targets = PpdbTargetSchool::query()
            ->visibleTo($user)
            ->with(['school:id,name', 'pic:id,name'])
            ->withCount([
                'visits as visits_count',
                'visits as verified_visits_count' => fn ($q) => $q->where('is_verified', true),
            ])
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('npsn', 'like', "%{$search}%")
                ->orWhere('district', 'like', "%{$search}%")))
            ->when($request->input('school_id'), fn ($q, $value) => $q->where('school_id', $value))
            ->when($request->input('district'), fn ($q, $value) => $q->where('district', $value))
            ->when($request->input('level'), fn ($q, $value) => $q->where('level', $value))
            ->when($request->input('status'), fn ($q, $value) => $q->where('status', $value))
            ->when($request->input('pic_user_id'), fn ($q, $value) => $q->where('pic_user_id', $value))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        $base = PpdbTargetSchool::query()->visibleTo($user);

        return Inertia::render('Ppdb/Targets', [
            'targets' => $targets->through(fn (PpdbTargetSchool $target) => [
                'id' => $target->id,
                'school_id' => $target->school_id,
                'school' => $target->school?->name,
                'name' => $target->name,
                'npsn' => $target->npsn,
                'level' => $target->level,
                'status' => $target->status,
                'district' => $target->district,
                'city' => $target->city,
                'address' => $target->address,
                'latitude' => $target->latitude,
                'longitude' => $target->longitude,
                'estimated_students' => $target->estimated_students,
                'pic_user_id' => $target->pic_user_id,
                'pic' => $target->pic?->name,
                'notes' => $target->notes,
                'aliases' => $target->aliasList(),
                'visits_count' => $target->visits_count,
                'verified_visits_count' => $target->verified_visits_count,
            ]),
            'filters' => $request->only(['search', 'school_id', 'district', 'level', 'status', 'pic_user_id']),
            'districts' => PpdbTargetSchool::query()->visibleTo($user)
                ->whereNotNull('district')->distinct()->orderBy('district')->pluck('district'),
            'schools' => OptionLists::schools($user),
            'officers' => OptionLists::ppdbOfficers($user),
            'canManage' => $user->hasPermission('ppdb.manage'),
            'counts' => [
                'targets' => (clone $base)->count(),
                'visited' => (clone $base)->whereHas('visits', fn ($q) => $q->where('is_verified', true))->count(),
                'with_coordinates' => (clone $base)->whereNotNull('latitude')->whereNotNull('longitude')->count(),
                'estimated_students' => (int) (clone $base)->sum('estimated_students'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->ensureRecordScope($request, $data['school_id']);

        PpdbTargetSchool::create($data);

        return back()->with('success', $data['name'].' was added to the PPDB target list.');
    }

    public function update(Request $request, PpdbTargetSchool $target): RedirectResponse
    {
        abort_unless($this->canAccess($request, $target->school_id), 403);

        $data = $this->validated($request, $target);
        $this->ensureRecordScope($request, $data['school_id']);

        $target->update($data);

        return back()->with('success', $target->name.' was updated.');
    }

    public function destroy(Request $request, PpdbTargetSchool $target): RedirectResponse
    {
        abort_unless($this->canAccess($request, $target->school_id), 403);

        $target->delete();

        return back()->with('success', 'Target school and its visits were removed.');
    }

    protected function validated(Request $request, ?PpdbTargetSchool $target = null): array
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'name' => ['required', 'string', 'max:160'],
            'npsn' => [
                'nullable', 'string', 'max:16',
                Rule::unique('ppdb_target_schools', 'npsn')
                    ->where(fn ($query) => $query->where('school_id', $request->input('school_id')))
                    ->ignore($target?->id),
            ],
            'level' => ['required', Rule::in(['smp', 'mts'])],
            'status' => ['required', Rule::in(['negeri', 'swasta'])],
            'district' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'estimated_students' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'pic_user_id' => ['nullable', 'uuid', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['npsn'] = $data['npsn'] !== null && trim($data['npsn']) !== '' ? trim($data['npsn']) : null;

        return $data;
    }
}
