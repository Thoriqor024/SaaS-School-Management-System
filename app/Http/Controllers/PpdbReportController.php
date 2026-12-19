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

            fputcsv($out, ['Laporan monitoring PPDB']);
            fputcsv($out, ['Dibuat', $data['generatedAt']]);
            fputcsv($out, ['File diimpor', $data['import']['original_name'] ?? 'Belum ada impor']);
            fputcsv($out, ['Periode', $data['import']['period_label'] ?? '—']);
            fputcsv($out, []);
            fputcsv($out, ['Metrik ringkasan', 'Nilai']);
            foreach ($data['summary'] as $key => $value) {
                fputcsv($out, [ucwords(str_replace('_', ' ', $key)), $value]);
            }
            fputcsv($out, []);
            fputcsv($out, ['Sekolah target', 'Kecamatan', 'Status kunjungan', 'Petugas', 'Kunjungan terakhir', 'Brosur dibagikan', 'Pendaftar', 'Konversi brosur %', 'Cakupan estimasi %', 'Porsi pendaftar %']);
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
            fputcsv($out, ['Petugas', 'Kunjungan', 'Terverifikasi', 'Di luar radius', 'Sekolah dikunjungi', 'Brosur dibagikan', 'Pendaftar dari sekolah dikunjungi', 'Konversi brosur %']);
            foreach ($data['petugas'] as $row) {
                fputcsv($out, [$row['name'], $row['visits'], $row['verified'], $row['out_of_range'], $row['schools'], $row['brochures'], $row['applicants'], $row['conversion'] ?? '—']);
            }
            fputcsv($out, []);
            fputcsv($out, ['Baris asal belum cocok (pendaftar)', $data['summary']['applicants_unmatched']]);
            foreach ($data['unmatchedNames'] as $name) {
                fputcsv($out, ['Perlu pemetaan', $name]);
            }

            fclose($out);
        }, "ppdb-monitoring-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
