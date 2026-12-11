<?php

namespace App\Http\Controllers;

use App\Models\PpdbSchoolRef;
use App\Models\PpdbTargetSchool;
use App\Models\User;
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
                'source' => $target->source,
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

        return back()->with('success', $data['name'].' ditambahkan ke daftar sasaran PPDB.');
    }

    /**
     * Add the schools an admin picked from the Kemendikdasmen master data.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'npsn' => ['required', 'array', 'min:1', 'max:200'],
            'npsn.*' => ['string', 'max:16'],
            'pic_user_id' => ['nullable', 'uuid', 'exists:users,id'],
        ]);

        $this->ensureRecordScope($request, $data['school_id']);
        $this->ensureOfficerBelongsToSchool($request, $data['pic_user_id'] ?? null, $data['school_id']);

        $refs = PpdbSchoolRef::query()
            ->whereIn('npsn', collect($data['npsn'])->filter()->unique()->values()->all())
            ->whereIn('level', ['smp', 'mts'])
            ->get();

        $existing = PpdbTargetSchool::query()
            ->where('school_id', $data['school_id'])
            ->whereIn('npsn', $refs->pluck('npsn'))
            ->pluck('npsn')
            ->all();

        $created = 0;

        foreach ($refs as $ref) {
            if (in_array($ref->npsn, $existing, true)) {
                continue;
            }

            PpdbTargetSchool::create([
                'school_id' => $data['school_id'],
                'name' => $ref->name,
                'npsn' => $ref->npsn,
                'level' => $ref->level,
                'status' => $ref->status,
                'district' => $ref->district,
                'city' => $ref->city,
                'address' => $ref->address,
                'latitude' => $ref->latitude,
                'longitude' => $ref->longitude,
                'pic_user_id' => $data['pic_user_id'] ?? null,
                'source' => 'kemendikdasmen',
            ]);

            $created++;
        }

        $skipped = $refs->count() - $created;

        // Kembali ke halaman asal pengguna. Hanya path-nya yang dipakai, jadi host
        // dari reverse proxy tidak terbawa dan tautan dari situs lain tidak bisa
        // dipakai sebagai open redirect.
        $back = $this->backPath($request);

        if ($created === 0) {
            return redirect()->to($back)->with(
                'error',
                $skipped > 0
                    ? 'Semua sekolah yang dipilih sudah ada di daftar sasaran.'
                    : 'Tidak ada sekolah yang bisa ditambahkan.',
            );
        }

        return redirect()->to($back)->with(
            'success',
            $created.' sekolah sasaran ditambahkan dari data Kemendikdasmen'.($skipped > 0 ? ', '.$skipped.' sudah ada di daftar.' : '.'),
        );
    }

    public function update(Request $request, PpdbTargetSchool $target): RedirectResponse
    {
        abort_unless($this->canAccess($request, $target->school_id), 403);

        $data = $this->validated($request, $target);
        $this->ensureRecordScope($request, $data['school_id']);

        $target->update($data);

        return back()->with('success', 'Data '.$target->name.' sudah diperbarui.');
    }

    public function destroy(Request $request, PpdbTargetSchool $target): RedirectResponse
    {
        abort_unless($this->canAccess($request, $target->school_id), 403);

        $target->delete();

        return back()->with('success', 'Sekolah sasaran beserta laporan kunjungannya dihapus.');
    }

    /**
     * Path halaman asal yang aman untuk redirect balik.
     *
     * Nilai Referer datang dari browser, jadi hanya dipakai bila host-nya sama
     * dengan host aplikasi. Hanya path dan query yang diambil, sehingga host dari
     * reverse proxy tidak terbawa dan situs lain tidak bisa mengarahkan redirect.
     */
    protected function backPath(Request $request): string
    {
        $fallback = route('ppdb.targets.index', absolute: false);
        $parts = parse_url((string) $request->headers->get('referer'));

        if (! is_array($parts)) {
            return $fallback;
        }

        // Referer relatif (mis. dari klien non-browser) tidak punya host, jadi aman.
        if (isset($parts['host']) && strcasecmp($parts['host'], $request->getHost()) !== 0) {
            return $fallback;
        }

        $path = $parts['path'] ?? '';

        if (! is_string($path) || $path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return $fallback;
        }

        return isset($parts['query']) && $parts['query'] !== '' ? $path.'?'.$parts['query'] : $path;
    }

    /**
     * A non group-wide account may only assign officers of its own school.
     */
    protected function ensureOfficerBelongsToSchool(Request $request, ?string $officerId, string $schoolId): void
    {
        if ($officerId === null || $request->user()->hasGroupScope()) {
            return;
        }

        abort_unless(
            User::whereKey($officerId)->where('school_id', $schoolId)->exists(),
            403,
            'Petugas dari sekolah lain tidak bisa ditugaskan di sini.',
        );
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

        // `nullable` fields are absent from validated() when the client omits them.
        $data['npsn'] = isset($data['npsn']) && trim((string) $data['npsn']) !== ''
            ? trim((string) $data['npsn'])
            : null;

        return $data;
    }
}
