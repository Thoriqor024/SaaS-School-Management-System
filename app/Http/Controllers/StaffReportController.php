<?php

namespace App\Http\Controllers;

use App\Models\StaffReport;
use App\Models\StaffReportAttachment;
use App\Models\User;
use App\Notifications\ReportResponded;
use App\Notifications\ReportSubmitted;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffReportController extends Controller
{
    private const MAX_ATTACHMENTS = 3;

    private const ATTACHMENT_MIMES = 'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,txt';

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user->canSubmitReports()) {
            return redirect()->route('laporan.manage');
        }

        $reports = StaffReport::with(['attachments', 'responder', 'reporter.roles', 'reporter.school'])
            ->where('reporter_id', $user->id)
            ->latest()
            ->get()
            ->map(fn (StaffReport $report) => $report->toListItem())
            ->values();

        return Inertia::render('Lapor/Index', [
            'reports' => $reports,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->canSubmitReports(), 403, 'Akun ini tidak dapat mengirim laporan.');

        $data = $this->validateReport($request);

        $report = StaffReport::create([
            'reporter_id' => $user->id,
            'school_id' => $user->school_id,
            'addressee' => $data['addressee'],
            'content' => $data['content'],
            'urgency' => $data['urgency'],
            'status' => 'baru',
        ]);

        $this->saveAttachments($request, $report);

        $recipients = User::whereHas('roles', fn ($query) => $query->where('slug', 'super_admin'))
            ->where('is_active', true)
            ->get();

        if ($report->school_id) {
            $schoolAdmins = User::where('school_id', $report->school_id)
                ->whereHas('roles', fn ($query) => $query->where('slug', 'school_admin'))
                ->where('is_active', true)
                ->get();

            $recipients = $recipients->merge($schoolAdmins)->unique('id');
        }

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new ReportSubmitted($report));
        }

        return back()->with('success', 'Laporan berhasil dikirim.');
    }

    public function update(Request $request, StaffReport $report): RedirectResponse
    {
        $user = $request->user();

        abort_unless($report->reporter_id === $user->id, 403, 'Hanya pembuat laporan yang dapat mengubah laporan ini.');

        $data = $this->validateReport($request);

        $removeIds = collect($request->input('remove_attachments', []))
            ->filter(fn ($id) => is_string($id))
            ->values();

        $existing = $report->attachments;
        $kept = $existing->reject(fn (StaffReportAttachment $attachment) => $removeIds->contains($attachment->id));
        $newFiles = $request->file('attachments', []);

        if ($kept->count() + count($newFiles) > self::MAX_ATTACHMENTS) {
            throw ValidationException::withMessages([
                'attachments' => 'Total lampiran maksimal '.self::MAX_ATTACHMENTS.' file.',
            ]);
        }

        $report->update([
            'addressee' => $data['addressee'],
            'content' => $data['content'],
            'urgency' => $data['urgency'],
        ]);

        foreach ($existing as $attachment) {
            if ($removeIds->contains($attachment->id)) {
                Media::deletePhoto($attachment->path);
                $attachment->delete();
            }
        }

        $this->saveAttachments($request, $report);

        return back()->with('success', 'Laporan berhasil diperbarui.');
    }

    public function manage(Request $request): Response
    {
        $user = $request->user();

        abort_unless($user->canManageReports(), 403, 'Halaman ini hanya untuk super admin dan admin sekolah.');

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => (string) $request->query('status', ''),
            'urgency' => (string) $request->query('urgency', ''),
            'from' => trim((string) $request->query('from', '')),
            'to' => trim((string) $request->query('to', '')),
        ];

        $applyDate = function ($query) use ($filters) {
            if ($filters['from'] !== '') {
                $query->whereDate('created_at', '>=', $filters['from']);
            }
            if ($filters['to'] !== '') {
                $query->whereDate('created_at', '<=', $filters['to']);
            }

            return $query;
        };

        $base = $applyDate(StaffReport::query()->visibleTo($user));

        $counts = [
            'total' => (clone $base)->count(),
            'baru' => (clone $base)->where('status', 'baru')->count(),
            'approval' => (clone $base)->where('status', 'approval')->count(),
            'ditindaklanjuti' => (clone $base)->where('status', 'ditindaklanjuti')->count(),
        ];

        $query = $applyDate(StaffReport::query()
            ->visibleTo($user)
            ->with(['attachments', 'responder', 'reporter.roles', 'reporter.school'])
            ->latest());

        if (in_array($filters['status'], StaffReport::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }

        if (in_array($filters['urgency'], StaffReport::URGENCIES, true)) {
            $query->where('urgency', $filters['urgency']);
        }

        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $query->where(function ($inner) use ($term) {
                $inner->where('content', 'like', $term)
                    ->orWhere('addressee', 'like', $term)
                    ->orWhereHas('reporter', fn ($reporter) => $reporter->where('name', 'like', $term))
                    ->orWhereHas('reporter.school', fn ($school) => $school->where('name', 'like', $term));
            });
        }

        $reports = $query
            ->paginate(15)
            ->withQueryString()
            ->through(fn (StaffReport $report) => $report->toListItem());

        $openReport = null;
        if ($request->filled('open')) {
            $found = StaffReport::query()
                ->visibleTo($user)
                ->with(['attachments', 'responder', 'reporter.roles', 'reporter.school'])
                ->find($request->query('open'));

            $openReport = $found?->toListItem();
        }

        return Inertia::render('Lapor/Manage', [
            'reports' => $reports,
            'counts' => $counts,
            'filters' => $filters,
            'openReport' => $openReport,
            'canRespond' => $user->isSuperAdmin(),
        ]);
    }

    public function respond(Request $request, StaffReport $report): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->isSuperAdmin(), 403, 'Hanya super admin yang dapat memberi tanggapan.');

        $data = $request->validate([
            'status' => ['required', Rule::in(['approval', 'ditindaklanjuti'])],
            'response' => ['nullable', 'string', 'max:2000'],
        ], [
            'status.required' => 'Pilih status tanggapan.',
            'status.in' => 'Status tanggapan harus approval atau ditindaklanjuti.',
            'response.max' => 'Catatan tanggapan maksimal 2000 karakter.',
        ]);

        $newResponse = $data['response'] ?? null;
        $changed = $report->status !== $data['status'] || $report->response !== $newResponse;

        $report->update([
            'status' => $data['status'],
            'response' => $newResponse,
            'responded_at' => now(),
            'responded_by' => $user->id,
        ]);

        if ($changed && $report->reporter && $report->reporter_id !== $user->id) {
            $report->reporter->notify(new ReportResponded($report));
        }

        return back()->with('success', 'Tanggapan laporan disimpan.');
    }

    public function attachment(Request $request, StaffReport $report, StaffReportAttachment $attachment): StreamedResponse
    {
        abort_unless($attachment->staff_report_id === $report->id, 404);
        abort_unless($report->canBeViewedBy($request->user()), 403, 'Anda tidak dapat membuka lampiran laporan ini.');

        $disk = Storage::disk('public');
        abort_unless($disk->exists($attachment->path), 404);

        if ($request->boolean('download')) {
            return $disk->download($attachment->path, $attachment->original_name);
        }

        return $disk->response($attachment->path, $attachment->original_name);
    }

    private function validateReport(Request $request): array
    {
        return $request->validate([
            'addressee' => ['required', 'string', 'max:150'],
            'urgency' => ['required', Rule::in(StaffReport::URGENCIES)],
            'content' => ['required', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:'.self::MAX_ATTACHMENTS],
            'attachments.*' => ['file', 'mimes:'.self::ATTACHMENT_MIMES, 'max:5120'],
        ], [
            'addressee.required' => 'Isi nama atau bidang yang dituju.',
            'addressee.max' => 'Tujuan maksimal 150 karakter.',
            'urgency.required' => 'Pilih tingkat urgensi.',
            'urgency.in' => 'Urgensi harus darurat, segera, atau biasa.',
            'content.required' => 'Isi laporan wajib diisi.',
            'content.max' => 'Isi laporan maksimal 5000 karakter.',
            'attachments.max' => 'Lampiran maksimal '.self::MAX_ATTACHMENTS.' file.',
            'attachments.*.uploaded' => 'Lampiran gagal diunggah. Ukuran file melebihi batas server.',
            'attachments.*.mimes' => 'Lampiran harus berupa gambar (JPG, PNG, WEBP) atau dokumen (PDF, DOC, DOCX, XLS, XLSX, TXT).',
            'attachments.*.max' => 'Ukuran tiap lampiran maksimal 5 MB.',
        ]);
    }

    private function saveAttachments(Request $request, StaffReport $report): void
    {
        $files = $request->file('attachments', []);

        foreach ($files as $file) {
            if (! $file) {
                continue;
            }

            $path = Media::storePhoto($file, 'reports/'.$report->id);

            $report->attachments()->create([
                'path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
                'mime' => $file->getMimeType(),
                'size' => $file->getSize() ?: 0,
            ]);
        }
    }
}
