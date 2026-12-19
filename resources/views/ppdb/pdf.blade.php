<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan monitoring PPDB</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .muted { color: #64748b; font-size: 8.5px; }
        .header { border-bottom: 2px solid #4338ca; padding-bottom: 8px; margin-bottom: 12px; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin-bottom: 12px; }
        .cards td { width: 20%; border: 1px solid #e2e8f0; border-radius: 6px; padding: 7px; background: #f8fafc; }
        .cards .value { font-size: 14px; font-weight: bold; color: #0f172a; }
        .cards .label { font-size: 7.5px; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; }
        h2 { font-size: 10.5px; margin: 14px 0 5px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #eef2ff; color: #3730a3; font-size: 8px; text-align: left; padding: 4px 5px; border-bottom: 1px solid #c7d2fe; }
        table.data td { padding: 3.5px 5px; border-bottom: 1px solid #e2e8f0; }
        table.data td.num, table.data th.num { text-align: right; }
        .foot { margin-top: 14px; font-size: 7.5px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Monitoring PPDB · Sebaran & efektivitas kunjungan</h1>
        <p class="muted">
            File: {{ $import['original_name'] ?? 'Belum ada impor' }}
            @if ($import) · Periode {{ $import['period_label'] }} @endif
            · Dibuat {{ \Illuminate\Support\Carbon::parse($generatedAt)->format('d M Y H:i') }}
        </p>
    </div>

    <table class="cards">
        <tr>
            <td><div class="value">{{ number_format($summary['targets']) }}</div><div class="label">Sekolah target</div></td>
            <td><div class="value">{{ number_format($summary['visited']) }}</div><div class="label">Dikunjungi ({{ $summary['coverage'] }}%)</div></td>
            <td><div class="value">{{ number_format($summary['applicants']) }}</div><div class="label">Pendaftar di file</div></td>
            <td><div class="value">{{ number_format($summary['applicants_from_visited']) }}</div><div class="label">Dari sekolah dikunjungi</div></td>
            <td><div class="value">{{ $summary['effectiveness'] }}%</div><div class="label">Efektivitas kunjungan</div></td>
        </tr>
        <tr>
            <td><div class="value">{{ number_format($summary['brochures']) }}</div><div class="label">Brosur dibagikan</div></td>
            <td><div class="value">{{ number_format($summary['audience']) }}</div><div class="label">Siswa dijangkau</div></td>
            <td><div class="value">{{ $summary['conversion'] !== null ? $summary['conversion'].'%' : '—' }}</div><div class="label">Konversi brosur</div></td>
            <td><div class="value">{{ number_format($summary['pending']) }}</div><div class="label">Sekolah tertunda</div></td>
            <td><div class="value">{{ number_format($summary['applicants_unmatched']) }}</div><div class="label">Pendaftar belum cocok</div></td>
        </tr>
    </table>

    <h2>Sekolah target</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Sekolah</th>
                <th>Kecamatan</th>
                <th>Status kunjungan</th>
                <th>Petugas</th>
                <th>Kunjungan terakhir</th>
                <th class="num">Brosur</th>
                <th class="num">Pendaftar</th>
                <th class="num">Konversi</th>
                <th class="num">Cakupan</th>
                <th class="num">Porsi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schools as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td>{{ $row['district'] ?: '—' }}</td>
                    <td>{{ str_replace('_', ' ', $row['state']) }}</td>
                    <td>{{ implode(', ', (array) $row['officers']) ?: $row['pic'] ?: '—' }}</td>
                    <td>{{ $row['last_visit'] ? \Illuminate\Support\Carbon::parse($row['last_visit'])->format('d M Y') : '—' }}</td>
                    <td class="num">{{ number_format($row['brochures']) }}</td>
                    <td class="num">{{ number_format($row['applicants']) }}</td>
                    <td class="num">{{ $row['conversion'] !== null ? $row['conversion'].'%' : '—' }}</td>
                    <td class="num">{{ $row['penetration'] !== null ? $row['penetration'].'%' : '—' }}</td>
                    <td class="num">{{ $row['share'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="10" class="muted">Belum ada sekolah target tercatat.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Kinerja petugas</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Petugas</th>
                <th class="num">Kunjungan</th>
                <th class="num">Terverifikasi</th>
                <th class="num">Di luar radius</th>
                <th class="num">Sekolah dikunjungi</th>
                <th class="num">Brosur</th>
                <th class="num">Pendaftar</th>
                <th class="num">Konversi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($petugas as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ $row['visits'] }}</td>
                    <td class="num">{{ $row['verified'] }}</td>
                    <td class="num">{{ $row['out_of_range'] }}</td>
                    <td class="num">{{ $row['schools'] }}</td>
                    <td class="num">{{ number_format($row['brochures']) }}</td>
                    <td class="num">{{ number_format($row['applicants']) }}</td>
                    <td class="num">{{ $row['conversion'] !== null ? $row['conversion'].'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">Belum ada kunjungan tercatat.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if (count($unmatchedNames) > 0)
        <h2>Baris asal yang perlu dipetakan ({{ number_format($summary['applicants_unmatched']) }} pendaftar)</h2>
        <table class="data">
            <tbody>
                @foreach ($unmatchedNames as $name)
                    <tr><td>{{ $name }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="foot">
        Kunjungan: {{ number_format($summary['visits']) }} ({{ number_format($summary['verified_visits']) }} terverifikasi) ·
        Sekolah tertunda: {{ number_format($summary['pending']) }} ·
        Sekolah di luar radius: {{ number_format($summary['out_of_range']) }} ·
        Baris pendaftar belum cocok: {{ number_format($summary['applicants_unmatched']) }}
    </div>
</body>
</html>
