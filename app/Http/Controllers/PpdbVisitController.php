<?php

namespace App\Http\Controllers;

use App\Models\PpdbTargetSchool;
use App\Models\PpdbVisit;
use App\Models\User;
use App\Support\Media;
use App\Support\OptionLists;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PpdbVisitController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->hasPermission('ppdb.manage');
        $search = trim((string) $request->input('search'));

        $targets = PpdbTargetSchool::query()
            ->visibleTo($user)
            ->when(! $canManage, fn ($q) => $q->where(fn ($inner) => $inner
                ->where('pic_user_id', $user->id)
                ->orWhereNull('pic_user_id')))
            ->with(['school:id,name', 'pic:id,name'])
            ->withCount(['visits as verified_visits_count' => fn ($q) => $q->where('is_verified', true)])
            ->withMax('visits as last_visit_date', 'visit_date')
            ->when($search !== '', fn ($q) => $q->where(fn ($inner) => $inner
                ->where('name', 'like', "%{$search}%")
                ->orWhere('district', 'like', "%{$search}%")))
            ->orderBy('name')
            ->get()
            ->map(fn (PpdbTargetSchool $target) => [
                'id' => $target->id,
                'name' => $target->name,
                'district' => $target->district,
                'city' => $target->city,
                'school' => $target->school?->name,
                'pic' => $target->pic?->name,
                'has_coordinates' => $target->hasCoordinates(),
                'verified_visits_count' => $target->verified_visits_count,
                'last_visit_date' => $target->last_visit_date,
            ]);

        $visits = PpdbVisit::query()
            ->visibleTo($user)
            ->with(['targetSchool:id,name', 'user:id,name'])
            ->latest('visit_date')
            ->limit(40)
            ->get()
            ->map(fn (PpdbVisit $visit) => [
                'id' => $visit->id,
                'school' => $visit->targetSchool?->name,
                'officer' => $visit->user?->name,
                'visit_date' => $visit->visit_date?->toDateString(),
                'outcome' => $visit->outcome,
                'method' => $visit->method,
                'state' => $visit->state(),
                'is_verified' => $visit->is_verified,
                'distance_meters' => $visit->distance_meters,
                'accuracy_meters' => $visit->accuracy_meters,
                'brochure_count' => $visit->brochure_count,
                'audience_count' => $visit->audience_count,
                'photo_url' => Media::photoUrl($visit->photo_path),
                'notes' => $visit->notes,
                'verified_at' => $visit->verified_at?->toIso8601String(),
            ]);

        return Inertia::render('Ppdb/Visits', [
            'targets' => $targets,
            'visits' => $visits,
            'filters' => $request->only(['search']),
            'canVisit' => $user->hasPermission('ppdb.visit'),
            'canManage' => $canManage,
            'methods' => PpdbVisit::METHODS,
            'radius' => PpdbTargetSchool::VISIT_RADIUS_METERS,
            'today' => now()->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target_school_id' => ['required', 'uuid', 'exists:ppdb_target_schools,id'],
            'outcome' => ['required', Rule::in(PpdbVisit::OUTCOMES)],
            'visit_date' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['nullable', Rule::in(PpdbVisit::METHODS)],
            'brochure_count' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'audience_count' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'checkin_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_if:outcome,visited'],
            'checkin_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_if:outcome,visited'],
            'accuracy_meters' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $user = $request->user();
        $target = PpdbTargetSchool::query()->visibleTo($user)->findOrFail($data['target_school_id']);

        $this->ensureRecordScope($request, $target->school_id);
        $this->ensureOfficerMayVisit($user, $target);

        $distance = null;
        $verified = false;

        if ($data['outcome'] === 'visited' && $target->hasCoordinates()) {
            $distance = PpdbVisit::distanceMeters(
                (float) $data['checkin_latitude'],
                (float) $data['checkin_longitude'],
                (float) $target->latitude,
                (float) $target->longitude,
            );
            $verified = $distance <= PpdbTargetSchool::VISIT_RADIUS_METERS;
        }

        PpdbVisit::create([
            'school_id' => $target->school_id,
            'target_school_id' => $target->id,
            'user_id' => $user->id,
            'outcome' => $data['outcome'],
            'visit_date' => $data['visit_date'],
            'method' => $data['method'] ?? null,
            'brochure_count' => $data['brochure_count'] ?? 0,
            'audience_count' => $data['audience_count'] ?? 0,
            'checkin_latitude' => $data['checkin_latitude'] ?? null,
            'checkin_longitude' => $data['checkin_longitude'] ?? null,
            'accuracy_meters' => $data['accuracy_meters'] ?? null,
            'distance_meters' => $distance,
            'is_verified' => $verified,
            'photo_path' => $request->hasFile('photo')
                ? Media::storePhoto($request->file('photo'), 'ppdb-photos')
                : null,
            'notes' => $data['notes'] ?? null,
            'verified_by' => $verified ? $user->id : null,
            'verified_at' => $verified ? now() : null,
        ]);

        $message = match (true) {
            $data['outcome'] === 'not_reached' => 'Kunjungan dicatat sebagai tidak tercapai. Sekolah ini masih dihitung belum dikunjungi.',
            $verified => 'Kunjungan tersimpan dan terverifikasi karena check-in berada di dalam radius.',
            $target->hasCoordinates() => 'Kunjungan tersimpan, tetapi check-in berjarak '.number_format((int) $distance).' m dari sekolah. Admin bisa memverifikasinya secara manual.',
            default => 'Kunjungan tersimpan, tetapi sekolah ini belum punya koordinat sehingga belum bisa diverifikasi.',
        };

        return back()->with($verified ? 'success' : 'error', $message);
    }

    public function verify(Request $request, PpdbVisit $visit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_unless($user->hasPermission('ppdb.manage'), 403);

        if ($visit->outcome !== 'visited' && ! $visit->is_verified) {
            return back()->with('error', 'Laporan “tidak tercapai” tidak bisa diverifikasi sebagai kunjungan sekolah.');
        }

        $visit->update([
            'is_verified' => ! $visit->is_verified,
            'verified_by' => ! $visit->is_verified ? $user->id : null,
            'verified_at' => ! $visit->is_verified ? now() : null,
        ]);

        return back()->with('success', $visit->is_verified
            ? 'Kunjungan sudah diverifikasi secara manual.'
            : 'Verifikasi manual dibatalkan. Kunjungan kembali menunggu pemeriksaan.');
    }

    public function destroy(Request $request, PpdbVisit $visit): RedirectResponse
    {
        abort_unless($this->canAccess($request, $visit->school_id), 403);
        abort_unless(
            $request->user()->hasPermission('ppdb.manage') || $visit->user_id === $request->user()->id,
            403,
        );

        Media::deletePhoto($visit->photo_path);
        $visit->delete();

        return back()->with('success', 'Laporan kunjungan dihapus.');
    }

    protected function ensureOfficerMayVisit(User $user, PpdbTargetSchool $target): void
    {
        if ($user->hasPermission('ppdb.manage')) {
            return;
        }

        abort_unless($target->pic_user_id === null || $target->pic_user_id === $user->id, 403, 'Sekolah sasaran ini ditugaskan ke petugas lain.');
    }
}
