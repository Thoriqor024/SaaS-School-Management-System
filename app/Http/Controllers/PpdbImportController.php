<?php

namespace App\Http\Controllers;

use App\Models\PpdbOriginImport;
use App\Models\PpdbOriginRow;
use App\Models\PpdbTargetSchool;
use App\Support\OptionLists;
use App\Support\PpdbFileParser;
use App\Support\PpdbMatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PpdbImportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $imports = PpdbOriginImport::query()
            ->visibleTo($user)
            ->with('school:id,name')
            ->withCount(['rows as unmatched_rows_count' => fn ($q) => $q->whereNull('target_school_id')])
            ->orderByDesc('parsed_at')
            ->get()
            ->map(fn (PpdbOriginImport $import) => [
                'id' => $import->id,
                'school' => $import->school?->name,
                'period_label' => $import->period_label,
                'original_name' => $import->original_name,
                'format' => $import->format,
                'total_rows' => $import->total_rows,
                'matched_rows' => $import->matched_rows,
                'unmatched_rows' => $import->unmatched_rows_count,
                'match_rate' => $import->matchRate(),
                'parsed_at' => $import->parsed_at?->toIso8601String(),
            ]);

        return Inertia::render('Ppdb/Imports', [
            'imports' => $imports,
            'schools' => OptionLists::schools($user),
            'canManage' => $user->hasPermission('ppdb.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
            'period_label' => ['required', 'string', 'max:80'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,csv,txt'],
        ]);

        $this->ensureRecordScope($request, $data['school_id']);

        $file = $request->file('file');
        $format = in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true) ? 'csv' : 'pdf';
        $path = $file->store('ppdb-origin', 'local');

        try {
            $rows = (new PpdbFileParser())->parse(Storage::disk('local')->path($path), $format);
        } catch (\InvalidArgumentException $exception) {
            Storage::disk('local')->delete($path);

            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        try {
            $import = DB::transaction(function () use ($data, $file, $path, $format, $rows, $request) {
                $import = PpdbOriginImport::create([
                    'school_id' => $data['school_id'],
                    'period_label' => $data['period_label'],
                    'original_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'format' => $format,
                    'uploaded_by' => $request->user()->id,
                    'parsed_at' => now(),
                ]);

                $this->ingest($import, $rows);

                return $import;
            });
        } finally {
            // The raw file usually contains student NIK, names and addresses. Only the parsed
            // origin rows are kept, so the upload leaves the disk even when ingestion fails.
            Storage::disk('local')->delete($path);
        }

        $import->update(['file_path' => null]);

        return redirect()
            ->route('ppdb.imports.show', $import)
            ->with('success', $import->matched_rows.' dari '.$import->total_rows.' baris cocok dengan sekolah sasaran. Berkas asli sudah dihapus setelah dibaca.');
    }

    public function show(Request $request, PpdbOriginImport $import): Response
    {
        abort_unless($this->canAccess($request, $import->school_id), 403);

        $user = $request->user();
        $rows = $import->rows()
            ->with('targetSchool:id,name')
            ->orderByRaw('case when target_school_id is null then 0 else 1 end')
            ->orderByDesc('applicant_count')
            ->get()
            ->map(fn (PpdbOriginRow $row) => [
                'id' => $row->id,
                'raw_name' => $row->raw_name,
                'target_school_id' => $row->target_school_id,
                'target_school' => $row->targetSchool?->name,
                'applicant_count' => $row->applicant_count,
                'match_type' => $row->match_type,
                'confidence' => $row->confidence,
                'page' => $row->page,
            ]);

        return Inertia::render('Ppdb/ImportReview', [
            'import' => [
                'id' => $import->id,
                'period_label' => $import->period_label,
                'original_name' => $import->original_name,
                'format' => $import->format,
                'total_rows' => $import->total_rows,
                'matched_rows' => $import->matched_rows,
                'match_rate' => $import->matchRate(),
                'parsed_at' => $import->parsed_at?->toIso8601String(),
            ],
            'rows' => $rows,
            'schools' => PpdbTargetSchool::query()
                ->visibleTo($user)
                ->where('school_id', $import->school_id)
                ->orderBy('name')
                ->get(['id', 'name', 'district']),
            'canManage' => $user->hasPermission('ppdb.manage'),
        ]);
    }

    public function updateRow(Request $request, PpdbOriginImport $import, PpdbOriginRow $row): RedirectResponse
    {
        abort_unless($this->canAccess($request, $import->school_id), 403);
        abort_unless($row->import_id === $import->id, 404);

        $data = $request->validate([
            'target_school_id' => ['nullable', 'uuid', 'exists:ppdb_target_schools,id'],
            'applicant_count' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $target = null;

        if ($data['target_school_id']) {
            $target = PpdbTargetSchool::query()
                ->where('school_id', $import->school_id)
                ->findOrFail($data['target_school_id']);
        }

        $row->update([
            'target_school_id' => $target?->id,
            'applicant_count' => $data['applicant_count'],
            'match_type' => $target ? 'manual' : 'none',
            'confidence' => $target ? 100.0 : null,
        ]);

        if ($target) {
            $aliases = collect($target->aliasList())
                ->push($row->raw_name)
                ->map(fn ($alias) => trim((string) $alias))
                ->filter()
                ->unique()
                ->take(20)
                ->values()
                ->all();

            $target->update(['aliases' => $aliases]);
        }

        $this->refreshCounters($import);

        return back()->with('success', 'Pemetaan baris disimpan dan dipakai pada impor berikutnya.');
    }

    public function destroyRow(Request $request, PpdbOriginImport $import, PpdbOriginRow $row): RedirectResponse
    {
        abort_unless($this->canAccess($request, $import->school_id), 403);
        abort_unless($row->import_id === $import->id, 404);

        $row->delete();
        $this->refreshCounters($import);

        return back()->with('success', 'Baris dihapus dari impor.');
    }

    public function rematch(Request $request, PpdbOriginImport $import): RedirectResponse
    {
        abort_unless($this->canAccess($request, $import->school_id), 403);

        $schools = PpdbTargetSchool::query()->where('school_id', $import->school_id)->get();

        DB::transaction(function () use ($import, $schools) {
            $import->rows()->where('match_type', '!=', 'manual')->get()->each(function (PpdbOriginRow $row) use ($schools) {
                $match = (new PpdbMatcher())->match($row->raw_name, $schools);

                $row->update([
                    'target_school_id' => $match['target_school_id'],
                    'match_type' => $match['match_type'],
                    'confidence' => $match['confidence'],
                ]);
            });

            $this->refreshCounters($import);
        });

        return back()->with('success', 'Pencocokan ulang selesai: '.$import->fresh()->matched_rows.' dari '.$import->total_rows.' baris cocok.');
    }

    public function destroy(Request $request, PpdbOriginImport $import): RedirectResponse
    {
        abort_unless($this->canAccess($request, $import->school_id), 403);

        if ($import->file_path) {
            Storage::disk('local')->delete($import->file_path);
        }

        $import->delete();

        return redirect()->route('ppdb.imports.index')->with('success', 'Impor beserta seluruh barisnya dihapus.');
    }

    /**
     * @param  array<int, array{raw: string, count: int, page: ?int}>  $rows
     */
    protected function ingest(PpdbOriginImport $import, array $rows): void
    {
        $matcher = new PpdbMatcher();
        $schools = PpdbTargetSchool::query()->where('school_id', $import->school_id)->get();
        $matched = 0;

        foreach ($rows as $row) {
            $match = $matcher->match($row['raw'], $schools);
            $count = $row['count'];

            // "SMPN 1 Pekalongan 12" would also fuzzy-match the school name with the count attached,
            // so a trailing count is preferred whenever the remaining name matches on its own.
            $split = $matcher->splitTrailingCount($row['raw']);

            if ($split !== null) {
                $retry = $matcher->match($split['name'], $schools);

                if ($retry['target_school_id'] !== null) {
                    $match = $retry;
                    $count = $split['count'];
                } elseif ($match['target_school_id'] === null) {
                    // Still unmatched, but the trailing number is this row's applicant count.
                    $count = $split['count'];
                }
            }

            if ($match['target_school_id'] !== null) {
                $matched++;
            }

            $import->rows()->create([
                'raw_name' => mb_substr($row['raw'], 0, 250),
                'normalized_name' => $matcher->normalize($row['raw']),
                'target_school_id' => $match['target_school_id'],
                'applicant_count' => max(1, $count),
                'match_type' => $match['match_type'],
                'confidence' => $match['confidence'],
                'page' => $row['page'],
            ]);
        }

        $import->update([
            'total_rows' => count($rows),
            'matched_rows' => $matched,
        ]);
    }

    protected function refreshCounters(PpdbOriginImport $import): void
    {
        /** @var Collection<int, PpdbOriginRow> $rows */
        $rows = $import->rows()->get(['target_school_id']);

        $import->update([
            'total_rows' => $rows->count(),
            'matched_rows' => $rows->filter(fn (PpdbOriginRow $row) => $row->target_school_id !== null)->count(),
        ]);
    }
}
