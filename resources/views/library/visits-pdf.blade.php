<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Kunjungan perpustakaan</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .muted { color: #64748b; font-size: 9px; }
        .header { border-bottom: 2px solid #4338ca; padding-bottom: 8px; margin-bottom: 14px; }
        .cards { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin-bottom: 14px; }
        .cards td { width: 50%; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; background: #f8fafc; }
        .cards .value { font-size: 15px; font-weight: bold; color: #0f172a; }
        .cards .label { font-size: 8px; color: #64748b; text-transform: uppercase; letter-spacing: 0.04em; }
        h2 { font-size: 11px; margin: 16px 0 6px; color: #0f172a; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #eef2ff; color: #3730a3; font-size: 9px; text-align: left; padding: 5px 6px; border-bottom: 1px solid #c7d2fe; }
        table.data td { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; }
        .foot { margin-top: 16px; font-size: 8px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Kunjungan perpustakaan</h1>
        <p class="muted">
            Rekap kunjungan anggota perpustakaan · Periode {{ \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y') }}
        </p>
    </div>

    <table class="cards">
        <tr>
            <td><div class="value">{{ $counts['total'] }}</div><div class="label">Total kunjungan</div></td>
            <td><div class="value">{{ $counts['unique_members'] }}</div><div class="label">Anggota unik</div></td>
        </tr>
    </table>

    <h2>Daftar kunjungan</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Waktu</th>
                <th>Kode</th>
                <th>Nama</th>
                <th>Tipe</th>
                <th>Kelas</th>
                <th>Tujuan</th>
                <th>Catatan</th>
                <th>Dicatat oleh</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($visits as $visit)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($visit['visited_at'])->format('d M Y H:i') }}</td>
                    <td>{{ $visit['member_code'] }}</td>
                    <td>{{ $visit['name'] }}</td>
                    <td>{{ $visit['member_type'] === 'student' ? 'Siswa' : 'Pegawai' }}</td>
                    <td>{{ $visit['classroom'] ?? '—' }}</td>
                    <td>{{ $visit['purpose'] }}</td>
                    <td>{{ $visit['notes'] ?? '—' }}</td>
                    <td>{{ $visit['recorded_by'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">Tidak ada kunjungan pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="foot">
        Dibuat {{ now()->format('d M Y H:i') }}
    </div>
</body>
</html>