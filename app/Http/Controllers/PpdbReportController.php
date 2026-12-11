<?php

namespace App\Http\Controllers;

use App\Support\OptionLists;
use App\Support\PpdbReportData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PpdbReportController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Ppdb/Reports', [
            ...PpdbReportData::build($user, $request->input('school_id'), $request->input('import_id')),
            'ppdbSchools' => OptionLists::schools($user),
            'filters' => $request->only(['school_id', 'import_id']),
        ]);
    }

    public function export(Request $request): HttpResponse|StreamedResponse
    {
        $validated = $request->validate([
            'format' => ['nullable', 'in:csv,pdf'],
            'school_id' => ['nullable', 'uuid'],
            'import_id' => ['nullable', 'uuid'],
        ]);

        $data = PpdbReportData::build(
            $request->user(),
            $validated['school_id'] ?? null,
            $validated['import_id'] ?? null,
        );

        $stamp = now()->format('Ymd-His');
        $format = $validated['format'] ?? 'csv';

        if ($format === 'pdf') {
            return Pdf::loadView('ppdb.pdf', $data)
                ->setPaper('a4')
                ->download("ppdb-monitoring-{$stamp}.pdf");
        }

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly.

            fputcsv($out, ['PPDB monitoring report']);
            fputcsv($out, ['Generated', $data['generatedAt']]);
            fputcsv($out, ['Imported file', $data['import']['original_name'] ?? 'No import yet']);
            fputcsv($out, ['Period', $data['import']['period_label'] ?? '—']);
            fputcsv($out, []);
            fputcsv($out, ['Summary metric', 'Value']);
            foreach ($data['summary'] as $key => $value) {
                fputcsv($out, [ucwords(str_replace('_', ' ', $key)), $value]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Target school', 'District', 'Visit state', 'Officers', 'Last visit', 'Brochures distributed', 'Applicants', 'Brochure conversion %', 'Coverage of estimate %', 'Share of applicants %']);
            foreach ($data['schools'] as $row) {
                fputcsv($out, [
                    $row['name'],
                    $row['district'],
                    $row['state'],
                    implode(', ', (array) $row['officers']),
                    $row['last_visit'],
                    $row['brochures'],
                    $row['applicants'],
                    $row['conversion'] ?? '—',
                    $row['penetration'] ?? '—',
                    $row['share'],
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Officer', 'Visits', 'Verified', 'Out of radius', 'Schools visited', 'Brochures distributed', 'Applicants from visited schools', 'Brochure conversion %']);
            foreach ($data['petugas'] as $row) {
                fputcsv($out, [$row['name'], $row['visits'], $row['verified'], $row['out_of_range'], $row['schools'], $row['brochures'], $row['applicants'], $row['conversion'] ?? '—']);
            }
            fputcsv($out, []);
            fputcsv($out, ['Unmatched origin rows (applicants)', $data['summary']['applicants_unmatched']]);
            foreach ($data['unmatchedNames'] as $name) {
                fputcsv($out, ['Needs mapping', $name]);
            }

            fclose($out);
        }, "ppdb-monitoring-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
