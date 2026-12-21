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
    <p>Data pasien, fasilitas kesehatan, dan dokter hanya dapat dilihat oleh petugas yang berwenang di SiswaHub.</p>
</body>
</html>
