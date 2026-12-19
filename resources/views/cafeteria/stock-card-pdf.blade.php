<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Kartu stok · {{ $item['name'] }}</title>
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
        .foot { margin-top: 16px; font-size: 8px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Kartu stok · {{ $item['name'] }}</h1>
        <p class="muted">
            {{ ucfirst(str_replace('_', ' ', $item['category'])) }} · {{ $item['branch'] ?? 'Semua cabang' }}
            · Satuan {{ $item['unit'] }}
            · Periode {{ \Illuminate\Support\Carbon::parse($filters['from'])->format('d M Y') }} – {{ \Illuminate\Support\Carbon::parse($filters['to'])->format('d M Y') }}
        </p>
    </div>

    <table class="cards">
        <tr>
            <td><div class="value">{{ number_format($summary['opening'], 2) }}</div><div class="label">Stok Awal</div></td>
            <td><div class="value">{{ number_format($summary['stock_in'], 2) }}</div><div class="label">Stok Masuk</div></td>
            <td><div class="value">{{ number_format($summary['stock_out'], 2) }}</div><div class="label">Stok Keluar</div></td>
            <td><div class="value">{{ $summary['end_stock'] === null ? '—' : number_format($summary['end_stock'], 2) }}</div><div class="label">Stok Akhir (Opname)</div></td>
            <td><div class="value">{{ $summary['variance'] === null ? '—' : ($summary['variance'] > 0 ? '+' : '').number_format($summary['variance'], 2) }}</div><div class="label">Selisih (Varians)</div></td>
        </tr>
    </table>

    <h2>Mutasi stok</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Jenis</th>
                <th class="num">Masuk</th>
                <th class="num">Keluar</th>
                <th class="num">Saldo</th>
                <th class="num">Varians</th>
                <th>Detail</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movements as $movement)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($movement['movement_date'])->format('d M Y') }}</td>
                    <td>{{ ucfirst($movement['type']) }}</td>
                    <td class="num">{{ $movement['quantity_in'] > 0 ? number_format($movement['quantity_in'], 2) : '—' }}</td>
                    <td class="num">{{ $movement['quantity_out'] > 0 ? number_format($movement['quantity_out'], 2) : '—' }}</td>
                    <td class="num">{{ number_format($movement['balance_after'], 2) }}</td>
                    <td class="num">{{ $movement['variance'] === null ? '—' : ($movement['variance'] > 0 ? '+' : '').number_format($movement['variance'], 2) }}</td>
                    <td>
                        {{ collect([$movement['reference'], $movement['reason'], $movement['note'], $movement['recorded_by'] ? 'oleh '.$movement['recorded_by'] : null])->filter()->implode(' · ') ?: '—' }}
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Tidak ada mutasi pada periode ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="foot">
        Stok saat ini: {{ number_format($item['quantity'], 2) }} {{ $item['unit'] }}
        · Stok minimum: {{ number_format($item['min_quantity'], 2) }} {{ $item['unit'] }}
        · Stok sistem pada periode: {{ number_format($summary['system_stock'], 2) }} {{ $item['unit'] }}
        · Dibuat {{ now()->format('d M Y H:i') }}
    </div>
</body>
</html>
