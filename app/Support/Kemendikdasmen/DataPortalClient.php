<?php

namespace App\Support\Kemendikdasmen;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Client for the public JSON API behind data.kemendikdasmen.go.id.
 *
 * Reverse-engineered from the portal traffic:
 *   GET /master-data/satuan-pendidikan/daftar-data-induk/360
 *       ?kodeWilayah=<provinsi|kabupaten|kecamatan>&bentukPendidikan=smp|mts&limit=&offset=
 *
 * `kodeWilayah` is the six digit region code: 030000 (province), 030500
 * (regency), 030508 (district). School rows only carry the village code
 * (e.g. 030508AS), so the district is the first six digits.
 */
class DataPortalClient
{
    public function __construct(protected ?string $baseUrl = null)
    {
        $this->baseUrl = rtrim(
            $baseUrl ?? (string) config('services.kemendikdasmen.data_portal', 'https://api.data.belajar.id/data-portal-backend/v2'),
            '/',
        );
    }

    /**
     * Every school of one bentuk in a regency.
     *
     * @return array<int, array<string, mixed>>
     */
    public function schoolsInRegion(string $kodeWilayah, string $bentuk = 'smp'): array
    {
        $limit = 200;
        $offset = 0;
        $rows = [];

        do {
            $response = $this->request()->get($this->baseUrl.'/master-data/satuan-pendidikan/daftar-data-induk/360', [
                'kodeWilayah' => $kodeWilayah,
                'bentukPendidikan' => $bentuk,
                'limit' => $limit,
                'offset' => $offset,
            ]);

            // Regions without this bentuk answer 404 "Record not found".
            if ($response->notFound()) {
                break;
            }

            $response->throw();

            foreach ((array) $response->json('data', []) as $row) {
                $mapped = $this->mapRow((array) $row);

                if ($mapped['npsn'] !== '' && $mapped['level'] !== null) {
                    $rows[] = $mapped;
                }
            }

            $total = (int) $response->json('meta.total', 0);
            $offset += $limit;
        } while ($offset < $total && $offset < 2000);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function mapRow(array $row): array
    {
        $digits = (string) preg_replace('/\D/', '', strtoupper(trim((string) ($row['kodeWilayah'] ?? ''))));
        $kodeKecamatan = strlen($digits) >= 6 ? substr($digits, 0, 6) : null;
        $bentuk = strtoupper(trim((string) ($row['bentukPendidikan'] ?? '')));

        return [
            'npsn' => trim((string) ($row['npsn'] ?? '')),
            'name' => trim((string) ($row['nama'] ?? '')),
            'level' => match ($bentuk) {
                'SMP' => 'smp',
                'MTS' => 'mts',
                default => null,
            },
            'status' => strtoupper(trim((string) ($row['statusSatuanPendidikan'] ?? ''))) === 'NEGERI' ? 'negeri' : 'swasta',
            'address' => trim((string) ($row['alamatJalan'] ?? '')) ?: null,
            'village' => $this->cleanName($row['namaDesa'] ?? null),
            'district' => $this->cleanName($row['namaKecamatan'] ?? null),
            'city' => $this->cleanName($row['namaKabupaten'] ?? null),
            'kode_kecamatan' => $kodeKecamatan,
            'kode_kabupaten' => $kodeKecamatan ? substr($kodeKecamatan, 0, 4).'00' : null,
        ];
    }

    /**
     * "KEC. MIRIT" -> "Mirit", "KAB. KEBUMEN" -> "Kebumen".
     */
    protected function cleanName(mixed $value): ?string
    {
        $name = trim((string) $value);

        if ($name === '') {
            return null;
        }

        $name = (string) preg_replace('/^(KEC|KAB|KOTA|PROV)\.?\s+/i', '', $name);

        return Str::title(Str::lower($name));
    }

    /**
     * One attempt with a short timeout: a slow portal must answer 503 quickly
     * instead of holding the request open past PHP's execution limit.
     */
    protected function request(): PendingRequest
    {
        return Http::withHeaders([
            'Accept' => 'application/json',
            'User-Agent' => 'SiswaHub-PPDB/1.0 (+school management system)',
        ])->timeout(10);
    }
}
