<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Perintah Pemeriksaan</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        .header { text-align: center; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 12px; }
        .title { font-size: 14px; font-weight: bold; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        td { padding: 4px 6px; vertical-align: top; }
        .label { width: 32%; font-weight: bold; }
        .section { font-weight: bold; margin: 10px 0 4px; }
        .box { border: 1px solid #d1d5db; padding: 8px; margin-bottom: 10px; }
        .qr { text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <div>UKS SEKOLAH / PESANTREN</div>
        <div>RS MITRA TERKAIT</div>
        <div class="title">SURAT PERINTAH PEMERIKSAAN KE RUMAH SAKIT MITRA</div>
        <div>Nomor: {{ $referral->referral_number }}</div>
    </div>

    <div class="section">Identitas Pasien</div>
    <table>
        <tr><td class="label">Nama</td><td>{{ $referral->visit->student?->full_name ?? $referral->visit->employee?->full_name }}</td></tr>
        <tr><td class="label">NISN / NIP</td><td>{{ $referral->visit->student?->nisn ?? $referral->visit->employee?->employee_number }}</td></tr>
        <tr><td class="label">NIK</td><td>{{ $referral->visit->student?->nik ?? $referral->visit->employee?->nik }}</td></tr>
        <tr><td class="label">Tanggal Lahir</td><td>{{ $referral->visit->student?->birth_date?->format('d/m/Y') ?? $referral->visit->employee?->birth_date?->format('d/m/Y') }}</td></tr>
        <tr><td class="label">Penjamin Biaya</td><td>{{ $referral->billing_guarantor }}</td></tr>
        <tr><td class="label">Pendamping</td><td>{{ $referral->escort_name ?? '-' }} {{ $referral->escort_phone ? '('.$referral->escort_phone.')' : '' }}</td></tr>
    </table>

    <div class="section">Ringkasan Klinis</div>
    <div class="box">
        <div><strong>TTV:</strong>
            Suhu {{ $referral->visit->temperature ?? '-' }}°C,
            TD {{ $referral->visit->blood_pressure ?? '-' }},
            Nadi {{ $referral->visit->pulse ?? '-' }}x/mnt,
            BB {{ $referral->visit->weight ?? '-' }} kg,
            TB {{ $referral->visit->height ?? '-' }} cm
        </div>
        <div><strong>ICD-10:</strong> {{ $referral->visit->icd10?->code }} {{ $referral->visit->icd10?->name_id }}</div>
        <div><strong>S:</strong> {{ $referral->visit->subjective }}</div>
        <div><strong>O:</strong> {{ $referral->visit->objective }}</div>
        <div><strong>A:</strong> {{ $referral->visit->assessment_notes }}</div>
        <div><strong>P:</strong> {{ $referral->visit->plan }}</div>
        <div><strong>Ringkasan:</strong> {{ $referral->clinical_summary }}</div>
    </div>

    <div class="section">Pemeriksaan Penunjang yang Diminta</div>
    <div class="box">
        @if(is_array($referral->requested_exams) && count($referral->requested_exams))
            <ul>
                @foreach($referral->requested_exams as $exam)
                    <li>{{ $exam }}</li>
                @endforeach
            </ul>
        @else
            -
        @endif
    </div>

    <div class="section">Pengesahan Dokter</div>
    <table>
        <tr><td class="label">Nama Dokter</td><td>{{ $referral->practitioner->name }}</td></tr>
        <tr><td class="label">No. SIP</td><td>{{ $referral->practitioner->sip_number }}</td></tr>
        <tr><td class="label">RS Mitra</td><td>{{ $referral->practitioner->partner_hospital_name ?? $referral->facility->name }}</td></tr>
    </table>

    <div class="qr">
        {!! $qrSvg !!}
        <div>{{ $verifyUrl }}</div>
    </div>
</body>
</html>
