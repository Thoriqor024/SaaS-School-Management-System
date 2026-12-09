<?php

namespace App\Support\Kemendikdasmen;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Client for the API behind https://sekolah.data.kemendikdasmen.go.id
 *
 * Reverse-engineered from the portal traffic:
 *   POST /referensi/wilayah              {"keyword":"kebumen"}  -> regency codes
 *   POST /sekolah/cari-sekolah           {"page":0,"size":10,"keyword":"<npsn>"}
 *                                        -> sekolah_id for the NPSN
 *   GET  /sekolah/full-detail/{sekolah_id} -> school profile incl. lintang/bujur
 *
 * The data-induk listing has no coordinates at all, so the picker joins the two
 * sources on NPSN.
 */
class SekolahKitaClient
{
    public function __construct(protected ?string $baseUrl = null)
    {
        $this->baseUrl = rtrim(
            $baseUrl ?? (string) config('services.kemendikdasmen.sekolah_kita', 'https://sekolah.data.kemendikdasmen.go.id/v1/sekolah-service'),
            '/',
        );
    }

    /**
     * Regencies matching a free text keyword.
     *
     * @return array<int, array{kode_kabupaten: string, kabupaten: string, provinsi: string}>
     */
    public function regencies(string $keyword): array
    {
        $response = $this->request()->post($this->baseUrl.'/referensi/wilayah', ['keyword' => $keyword]);
        $response->throw();

        return collect($response->json('data', []))
            ->map(fn ($row) => [
                'kode_kabupaten' => trim((string) ($row['kode_kabupaten'] ?? '')),
                'kabupaten' => trim((string) ($row['kabupaten'] ?? '')),
                'provinsi' => trim((string) ($row['provinsi'] ?? '')),
            ])
            ->filter(fn ($row) => $row['kode_kabupaten'] !== '' && $row['kabupaten'] !== '')
            ->unique('kode_kabupaten')
            ->values()
            ->all();
    }

    /**
     * School profile by NPSN, including `lintang` and `bujur`.
     *
     * @return array<string, mixed>|null
     */
    public function detail(string $npsn): ?array
    {
        $npsn = trim($npsn);

        if ($npsn === '') {
            return null;
        }

        $sekolahId = $this->sekolahId($npsn);

        if ($sekolahId === null) {
            return null;
        }

        $response = $this->request()->get($this->baseUrl.'/sekolah/full-detail/'.rawurlencode($sekolahId));

        if (! $response->successful()) {
            return null;
        }

        $school = $response->json('data.sekolah.0');

        return is_array($school) ? $school : null;
    }

    /**
     * The full-detail endpoint needs the Sekolah Kita id, not the NPSN: asking it
     * with a NPSN answers 200 with an empty school list. Search by NPSN first.
     */
    protected function sekolahId(string $npsn): ?string
    {
        $response = $this->request()->post($this->baseUrl.'/sekolah/cari-sekolah', [
            'page' => 0,
            'size' => 10,
            'keyword' => $npsn,
        ]);

        if (! $response->successful()) {
            return null;
        }

        $row = collect($response->json('data', []))->firstWhere('npsn', $npsn);
        $id = trim((string) (is_array($row) ? ($row['sekolah_id'] ?? '') : ''));

        return $id !== '' ? $id : null;
    }

    /**
     * One attempt with a short timeout so a dead portal cannot hang the picker.
     */
    protected function request(): PendingRequest
    {
        return Http::withHeaders([
            'Accept' => 'application/json',
            'User-Agent' => 'SiswaHub-PPDB/1.0 (+school management system)',
        ])->timeout(10);
    }
}
