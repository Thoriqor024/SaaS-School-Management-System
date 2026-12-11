<?php

namespace App\Http\Controllers;

use App\Models\PpdbTargetSchool;
use App\Support\Kemendikdasmen\SekolahKitaClient;
use App\Support\Kemendikdasmen\SchoolReference;
use App\Support\OptionLists;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Picking target schools from the Kemendikdasmen master data instead of typing them.
 */
class PpdbSchoolDiscoveryController extends Controller
{
    public function __construct(
        protected SchoolReference $reference,
        protected SekolahKitaClient $sekolahKita,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Ppdb/Discover', [
            'schools' => OptionLists::schools($user),
            'officers' => OptionLists::ppdbOfficers($user),
        ]);
    }

    /**
     * Regencies matching a name, proxied so the browser never calls the portal directly.
     */
    public function regencies(Request $request): JsonResponse
    {
        $data = $request->validate([
            'keyword' => ['required', 'string', 'min:3', 'max:60'],
        ]);

        try {
            $rows = $this->sekolahKita->regencies($data['keyword']);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Data wilayah Kemendikdasmen sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.',
            ], 503);
        }

        return response()->json(['data' => $rows]);
    }

    /**
     * Districts of a regency, after syncing that regency's SMP/MTs once.
     */
    public function districts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode_kabupaten' => ['required', 'string', 'max:16'],
            'refresh' => ['nullable', 'boolean'],
        ]);

        $code = (string) preg_replace('/\D/', '', $data['kode_kabupaten']);

        if (strlen($code) !== 6) {
            return response()->json(['message' => 'Kode kabupaten/kota tidak valid.'], 422);
        }

        try {
            $this->reference->syncRegency($code, $request->boolean('refresh'));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Daftar sekolah Kemendikdasmen sedang tidak bisa diambil. Coba lagi beberapa saat lagi.',
            ], 503);
        }

        return response()->json(['data' => $this->reference->districts($code)]);
    }

    /**
     * Schools of one district with coordinates, and which of them already belong
     * to the selected PPDB school.
     */
    public function candidates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'kode_kecamatan' => ['required', 'string', 'max:16'],
            'school_id' => ['required', 'uuid', 'exists:schools,id'],
        ]);

        $this->ensureRecordScope($request, $data['school_id']);

        $code = (string) preg_replace('/\D/', '', $data['kode_kecamatan']);

        if (strlen($code) !== 6) {
            return response()->json(['message' => 'Kode kecamatan tidak valid.'], 422);
        }

        try {
            $candidates = $this->reference->candidates($code);
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'Koordinat sekolah sedang tidak bisa diambil. Coba lagi beberapa saat lagi.',
            ], 503);
        }

        $existing = PpdbTargetSchool::query()
            ->where('school_id', $data['school_id'])
            ->whereIn('npsn', collect($candidates)->pluck('npsn')->all())
            ->pluck('npsn')
            ->all();

        return response()->json([
            'data' => $candidates,
            'existing' => $existing,
        ]);
    }
}
