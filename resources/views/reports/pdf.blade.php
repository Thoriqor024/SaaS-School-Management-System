<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan SiswaHub</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .muted { color: #64748b; font-size: 9px; }
        .header { border-bottom: 2px solid #4338ca; padding-bottom: 8px; margin-bottom: 14px; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-bottom: 14px; }
        .cards td { width: 20%; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; background: #f8fafc; }
        .cards .value { font-size: 15px; font-weight: bold; color: #0f172a; }
        .cards .label { font-size: 8px; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; }
        h2 { font-size: 11px; margin: 16px 0 6px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #eef2ff; color: #3730a3; font-size: 9px; text-align: left; padding: 5px 6px; border-bottom: 1px solid #c7d2fe; }
        table.data td { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
        table.data td.num, table.data th.num { text-align: right; }
        .two { width: 100%; border-collapse: collapse; }
        .two td { width: 50%; vertical-align: top; padding: 0 8px 0 0; }
        .foot { margin-top: 16px; font-size: 8px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>SiswaHub · Laporan lintas modul</h1>
        <p class="muted">
            Cakupan: {{ $context['school'] ?? 'Semua sekolah' }} · Dibuat {{ \Illuminate\Support\Carbon::parse($generatedAt)->format('d M Y H:i') }}
            · Data keuangan dan asrama tetap di sistem lama.
        </p>
    </div>

    <table class="cards">
        <tr>
            <td><div class="value">{{ number_format($summary['students']) }}</div><div class="label">Siswa aktif</div></td>
            <td><div class="value">{{ number_format($summary['employees']) }}</div><div class="label">Pegawai aktif</div></td>
            <td><div class="value">{{ number_format($summary['asset_units']) }}</div><div class="label">Unit aset</div></td>
            <td><div class="value">{{ number_format($summary['book_copies']) }}</div><div class="label">Eksemplar buku</div></td>
        </tr>
    </table>

    <h2>Ikhtisar sekolah</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Sekolah</th>
                <th class="num">Siswa</th>
                <th class="num">Pegawai</th>
                <th class="num">Unit aset</th>
                <th class="num">Eksemplar buku</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($schoolRows as $row)
                <tr>
                    <td>{{ $row['name'] }} <span class="muted">({{ $row['code'] }})</span></td>
                    <td class="num">{{ number_format($row['students']) }}</td>
                    <td class="num">{{ number_format($row['employees']) }}</td>
                    <td class="num">{{ number_format($row['assets']) }}</td>
                    <td class="num">{{ number_format($row['books']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="two">
        <tr>
            <td>
                <h2>Siswa per tingkat</h2>
                <table class="data">
                    <tbody>
                        @foreach ($byGrade as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['value']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
            <td>
                <h2>Pegawai per jenis</h2>
                <table class="data">
                    <tbody>
                        @foreach ($employeesByType as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['value']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
        </tr>
    </table>


    <table class="two">
        <tr>
            <td>
                <h2>Presensi · 7 hari terakhir</h2>
                <table class="data">
                    <thead>
                        <tr><th>Tanggal</th><th class="num">Hadir</th><th class="num">Terlambat</th><th class="num">Sakit / izin</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($attendanceTrend as $row)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d M') }}</td>
                                <td class="num">{{ number_format($row['present']) }}</td>
                                <td class="num">{{ number_format($row['late']) }}</td>
                                <td class="num">{{ number_format($row['leave']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
            <td>
                <h2>Presensi per status · 30 hari</h2>
                <table class="data">
                    <tbody>
                        @foreach ($attendanceByStatus as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['value']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <table class="two">
        <tr>
            <td>
                <h2>Disposisi klinik</h2>
                <table class="data">
                    <tbody>
                        @foreach ($clinicByDisposition as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['value']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
            <td>
                <h2>Keluhan klinik terbanyak</h2>
                <table class="data">
                    <tbody>
                        @foreach ($topComplaints as $row)
                            <tr><td>{{ $row['label'] }}</td><td class="num">{{ number_format($row['value']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

    <h2>Mutasi stok dapur</h2>
    <table class="data">
        <thead>
            <tr>
                <th class="num">Stok masuk</th>
                <th class="num">Stok keluar</th>
                <th class="num">Selisih opname</th>
                <th class="num">Jumlah opname</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="num">{{ number_format($cafeteriaStock['stock_in'], 2) }}</td>
                <td class="num">{{ number_format($cafeteriaStock['stock_out'], 2) }}</td>
                <td class="num">{{ $cafeteriaStock['opname_variance'] > 0 ? '+' : '' }}{{ number_format($cafeteriaStock['opname_variance'], 2) }}</td>
                <td class="num">{{ number_format($cafeteriaStock['opname_count']) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="foot">
        Pinjaman aktif: {{ number_format($summary['active_loans']) }} ·
        Anggota perpustakaan: {{ number_format($context['library_members']) }} ·
        Item dapur stok menipis: {{ number_format($context['low_stock_items']) }} ·
        Kunjungan klinik (30 hari): {{ number_format($summary['clinic_visits_30d']) }} ·
        Porsi disajikan (30 hari): {{ number_format($summary['meals_served_30d']) }}
    </div>
</body>
</html>
