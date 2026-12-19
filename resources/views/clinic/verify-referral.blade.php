<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Verifikasi Surat Rujukan</title>
</head>
<body>
    <h1>Verifikasi Surat Rujukan</h1>
    <p>Nomor: {{ $referral->referral_number }}</p>
    <p>Status: {{ ['pending_departure' => 'Menunggu berangkat', 'at_hospital' => 'Di RS', 'completed_returned' => 'Selesai kembali'][$referral->status] ?? $referral->status }}</p>
    <p>Pasien: {{ $referral->visit->student?->full_name ?? $referral->visit->employee?->full_name }}</p>
    <p>RS Mitra: {{ $referral->facility->name }}</p>
    <p>Dokter: {{ $referral->practitioner->name }} (SIP: {{ $referral->practitioner->sip_number }})</p>
</body>
</html>
