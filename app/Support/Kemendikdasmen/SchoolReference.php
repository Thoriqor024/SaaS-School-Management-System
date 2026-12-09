<?php

namespace App\Support\Kemendikdasmen;

use App\Models\PpdbSchoolRef;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Joins the two Kemendikdasmen sources and caches the result locally.
 *
 * Portal Data gives identity per region (no coordinates), Sekolah Kita gives
 * latitude/longitude per NPSN. A regency is synced at most once a day unless the
 * caller asks for a refresh, so the picker does not hammer the public API.
 */
class SchoolReference
{
    /**
     * Coordinate lookups done in one request. The next visit gets the rest,
     * because every lookup is saved with `coordinates_synced_at`.
     */
    private const COORDINATE_BUDGET = 30;

    public function __construct(
        protected DataPortalClient $portal,
        protected SekolahKitaClient $sekolahKita,
    ) {
    }

    /**
     * Pull every SMP/MTs of a regency into ppdb_school_refs.
     */
    public function syncRegency(string $kodeKabupaten, bool $force = false): void
    {
        $kodeKabupaten = $this->digits($kodeKabupaten);

        if (strlen($kodeKabupaten) !== 6) {
            return;
        }

        $isFresh = ! $force && PpdbSchoolRef::query()
            ->where('kode_kabupaten', $kodeKabupaten)
            ->where('synced_at', '>=', now()->subDay())
            ->exists();

        if ($isFresh) {
            return;
        }

        $rows = [];

        foreach (['smp', 'mts'] as $bentuk) {
            foreach ($this->portal->schoolsInRegion($kodeKabupaten, $bentuk) as $row) {
                $rows[$row['npsn']] = $row;
            }
        }

        foreach ($rows as $row) {
            PpdbSchoolRef::updateOrCreate(
                ['npsn' => $row['npsn']],
                [...$row, 'synced_at' => now()],
            );
        }
    }

    /**
     * Districts of a regency that actually have SMP/MTs in the cache.
     *
     * @return array<int, array{code: string, name: string, schools: int}>
     */
    public function districts(string $kodeKabupaten): array
    {
        return PpdbSchoolRef::query()
            ->where('kode_kabupaten', $this->digits($kodeKabupaten))
            ->whereIn('level', ['smp', 'mts'])
            ->whereNotNull('kode_kecamatan')
            ->selectRaw('kode_kecamatan, district, count(*) as schools')
            ->groupBy('kode_kecamatan', 'district')
            ->orderBy('district')
            ->get()
            ->map(fn ($row) => [
                'code' => (string) $row->kode_kecamatan,
                'name' => (string) $row->district,
                'schools' => (int) $row->schools,
            ])
            ->all();
    }

    /**
     * Schools of one district, filling in missing coordinates first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function candidates(string $kodeKecamatan): array
    {
        $kodeKecamatan = $this->digits($kodeKecamatan);

        $query = fn () => PpdbSchoolRef::query()
            ->where('kode_kecamatan', $kodeKecamatan)
            ->whereIn('level', ['smp', 'mts'])
            ->orderBy('name');

        $pending = $query()
            ->whereNull('coordinates_synced_at')
            ->limit(self::COORDINATE_BUDGET)
            ->get();

        foreach ($pending as $ref) {
            if (! $this->resolveCoordinates($ref)) {
                // Portal unreachable: return the rows we already have instead of retrying every school.
                break;
            }
        }

        return $query()
            ->get()
            ->map(fn (PpdbSchoolRef $ref) => [
                'npsn' => $ref->npsn,
                'name' => $ref->name,
                'level' => $ref->level,
                'status' => $ref->status,
                'address' => $ref->address,
                'village' => $ref->village,
                'district' => $ref->district,
                'latitude' => $ref->latitude,
                'longitude' => $ref->longitude,
                'has_coordinates' => $ref->hasCoordinates(),
            ])
            ->all();
    }

    /**
     * @return bool false when the portal could not be reached at all
     */
    protected function resolveCoordinates(PpdbSchoolRef $ref): bool
    {
        try {
            $detail = $this->sekolahKita->detail($ref->npsn);
        } catch (Throwable $exception) {
            Log::warning('Sekolah Kita detail lookup failed.', [
                'npsn' => $ref->npsn,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        $latitude = $detail['lintang'] ?? null;
        $longitude = $detail['bujur'] ?? null;

        // 0/0 is what the portal returns for schools whose position is not filled in.
        $valid = is_numeric($latitude) && is_numeric($longitude)
            && ! ((float) $latitude === 0.0 && (float) $longitude === 0.0);

        $ref->forceFill([
            'latitude' => $valid ? round((float) $latitude, 7) : null,
            'longitude' => $valid ? round((float) $longitude, 7) : null,
            'coordinates_synced_at' => now(),
        ])->save();

        return true;
    }

    protected function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }
}
