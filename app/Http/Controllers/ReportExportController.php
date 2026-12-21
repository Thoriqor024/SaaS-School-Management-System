<?php

namespace App\Http\Controllers;

use App\Support\Csv;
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

            Csv::write($out, ['Laporan lintas modul SiswaHub']);
            Csv::write($out, ['Dibuat', $data['generatedAt']]);
            Csv::write($out, ['Cakupan', $data['context']['school'] ?? 'Semua sekolah']);
            Csv::write($out, []);

            Csv::write($out, ['Metrik ringkasan', 'Nilai']);
            foreach ($data['summary'] as $key => $value) {
                Csv::write($out, [ucwords(str_replace('_', ' ', $key)), $value]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Sekolah', 'Kode', 'Siswa aktif', 'Pegawai aktif', 'Unit aset', 'Eksemplar buku']);
            foreach ($data['schoolRows'] as $row) {
                Csv::write($out, [$row['name'], $row['code'], $row['students'], $row['employees'], $row['assets'], $row['books']]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Siswa per tingkat', 'Total']);
            foreach ($data['byGrade'] as $row) {
                Csv::write($out, [$row['label'], $row['value']]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Pegawai per jenis', 'Total']);
            foreach ($data['employeesByType'] as $row) {
                Csv::write($out, [$row['label'], $row['value']]);
            }
            Csv::write($out, []);


            Csv::write($out, ['Presensi 7 hari terakhir', 'Hadir', 'Terlambat', 'Sakit / izin']);
            foreach ($data['attendanceTrend'] as $row) {
                Csv::write($out, [$row['date'], $row['present'], $row['late'], $row['leave']]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Presensi per status (30 hari)', 'Total']);
            foreach ($data['attendanceByStatus'] as $row) {
                Csv::write($out, [$row['label'], $row['value']]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Disposisi klinik', 'Kunjungan']);
            foreach ($data['clinicByDisposition'] as $row) {
                Csv::write($out, [$row['label'], $row['value']]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Keluhan klinik terbanyak', 'Kunjungan']);
            foreach ($data['topComplaints'] as $row) {
                Csv::write($out, [$row['label'], $row['value']]);
            }
            Csv::write($out, []);

            Csv::write($out, ['Mutasi stok dapur', 'Nilai']);
            Csv::write($out, ['Stok masuk', $data['cafeteriaStock']['stock_in']]);
            Csv::write($out, ['Stok keluar', $data['cafeteriaStock']['stock_out']]);
            Csv::write($out, ['Selisih opname', $data['cafeteriaStock']['opname_variance']]);
            Csv::write($out, ['Jumlah opname', $data['cafeteriaStock']['opname_count']]);

            fclose($out);
        }, "siswahub-report-{$stamp}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
