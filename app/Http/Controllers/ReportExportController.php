<?php

namespace App\Http\Controllers;

use App\Support\ReportData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __invoke(Request $request): Response|StreamedResponse
    {
        $validated = $request->validate([
            'format' => ['nullable', 'in:csv,pdf'],
            'school_id' => ['nullable', 'uuid'],
        ]);

        $data = ReportData::build($request->user(), $validated['school_id'] ?? null);
        $stamp = now()->format('Ymd-His');
        $format = $validated['format'] ?? 'csv';

        if ($format === 'pdf') {
            return Pdf::loadView('reports.pdf', $data)
                ->setPaper('a4')
                ->download("siswahub-report-{$stamp}.pdf");
        }

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it correctly.

            fputcsv($out, ['Laporan lintas modul SiswaHub']);
            fputcsv($out, ['Dibuat', $data['generatedAt']]);
            fputcsv($out, ['Cakupan', $data['context']['school'] ?? 'Semua sekolah']);
            fputcsv($out, []);

            fputcsv($out, ['Metrik ringkasan', 'Nilai']);
            foreach ($data['summary'] as $key => $value) {
                fputcsv($out, [ucwords(str_replace('_', ' ', $key)), $value]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Sekolah', 'Kode', 'Siswa aktif', 'Pegawai aktif', 'Unit aset', 'Eksemplar buku']);
            foreach ($data['schoolRows'] as $row) {
                fputcsv($out, [$row['name'], $row['code'], $row['students'], $row['employees'], $row['assets'], $row['books']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Siswa per tingkat', 'Total']);
            foreach ($data['byGrade'] as $row) {
                fputcsv($out, [$row['label'], $row['value']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Pegawai per jenis', 'Total']);
            foreach ($data['employeesByType'] as $row) {
                fputcsv($out, [$row['label'], $row['value']]);
            }
            fputcsv($out, []);


            fputcsv($out, ['Presensi 7 hari terakhir', 'Hadir', 'Terlambat', 'Sakit / izin']);
            foreach ($data['attendanceTrend'] as $row) {
                fputcsv($out, [$row['date'], $row['present'], $row['late'], $row['leave']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Presensi per status (30 hari)', 'Total']);
            foreach ($data['attendanceByStatus'] as $row) {
                fputcsv($out, [$row['label'], $row['value']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Disposisi klinik', 'Kunjungan']);
            foreach ($data['clinicByDisposition'] as $row) {
                fputcsv($out, [$row['label'], $row['value']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Keluhan klinik terbanyak', 'Kunjungan']);
            foreach ($data['topComplaints'] as $row) {
                fputcsv($out, [$row['label'], $row['value']]);
            }
            fputcsv($out, []);

            fputcsv($out, ['Mutasi stok dapur', 'Nilai']);
            fputcsv($out, ['Stok masuk', $data['cafeteriaStock']['stock_in']]);
            fputcsv($out, ['Stok keluar', $data['cafeteriaStock']['stock_out']]);
            fputcsv($out, ['Selisih opname', $data['cafeteriaStock']['opname_variance']]);
            fputcsv($out, ['Jumlah opname', $data['cafeteriaStock']['opname_count']]);

            fclose($out);
        }, "siswahub-report-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
