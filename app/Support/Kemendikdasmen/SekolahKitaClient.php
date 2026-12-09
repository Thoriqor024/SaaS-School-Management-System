<?php

namespace App\Support\Kemendikdasmen;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Client for the API behind https://sekolah.data.kemendikdasmen.go.id
 *
 * Reverse-engineered from the portal traffic:
 *   POST /referensi/wilayah              {"keyword":"kebumen"}  -> regency codes
 *   GET  /sekolah/full-detail/{npsn}     -> school profile incl. lintang/bujur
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

        $response = $this->request()->get($this->baseUrl.'/sekolah/full-detail/'.rawurlencode($npsn));

        if (! $response->successful()) {
            return null;
        }

        $school = $response->json('data.sekolah.0');

        return is_array($school) ? $school : null;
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
