<?php

namespace Tests\Feature;

use App\Models\PpdbSchoolRef;
use App\Models\PpdbTargetSchool;
use App\Models\Role;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PpdbSchoolDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cache::flush();

        PpdbTargetSchool::query()->delete();
    }

    /**
     * Fake both Kemendikdasmen hosts with the payload shape the live portals return.
     */
    private function fakePortal(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();
            $query = [];
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            if (str_contains($url, '/master-data/satuan-pendidikan/daftar-data-induk/')) {
                $mts = ($query['bentukPendidikan'] ?? '') === 'mts';

                return Http::response([
                    'data' => $mts
                        ? [[
                            'npsn' => '20331902',
                            'nama' => 'MTs Negeri 1 Mirit',
                            'bentukPendidikan' => 'MTS',
                            'bentukPendidikanGroup' => 'SMP SEDERAJAT',
                            'statusSatuanPendidikan' => 'NEGERI',
                            'jenjangPendidikan' => 'PENDIDIKAN DASAR',
                            'kodeWilayah' => '030508AS',
                            'namaDesa' => 'WINONG',
                            'namaKecamatan' => 'KEC. MIRIT',
                            'namaKabupaten' => 'KAB. KEBUMEN',
                            'namaProvinsi' => 'PROV. JAWA TENGAH',
                            'alamatJalan' => 'Jl. Raya Mirit',
                        ]]
                        : [[
                            'npsn' => '20305094',
                            'nama' => 'SMP NEGERI 1 MIRIT',
                            'bentukPendidikan' => 'SMP',
                            'bentukPendidikanGroup' => 'SMP SEDERAJAT',
                            'statusSatuanPendidikan' => 'NEGERI',
                            'jenjangPendidikan' => 'PENDIDIKAN DASAR',
                            'kodeWilayah' => '030508AS',
                            'namaDesa' => 'WINONG',
                            'namaKecamatan' => 'KEC. MIRIT',
                            'namaKabupaten' => 'KAB. KEBUMEN',
                            'namaProvinsi' => 'PROV. JAWA TENGAH',
                            'alamatJalan' => 'Jl. Raya Mirit KM 4 Winong',
                        ]],
                    'meta' => ['limit' => 200, 'offset' => 0, 'total' => 1],
                ]);
            }

            if (str_contains($url, '/referensi/wilayah')) {
                return Http::response([
                    'status_code' => 200,
                    'message' => 'success',
                    'data' => [[
                        'kode_provinsi' => '030000  ',
                        'provinsi' => 'Prov. Jawa Tengah',
                        'kode_kabupaten' => '030500  ',
                        'kabupaten' => 'Kab. Kebumen',
                    ]],
                ]);
            }

            if (str_contains($url, '/sekolah/cari-sekolah')) {
                $npsn = (string) ($request->data()['keyword'] ?? '');

                return Http::response([
                    'status_code' => 200,
                    'message' => 'success',
                    'total' => 1,
                    'data' => $npsn === '' ? [] : [[
                        'npsn' => $npsn,
                        'nama' => 'Sekolah '.$npsn,
                        // The portal needs this internal id for the detail call.
                        'sekolah_id' => 'SK-'.$npsn,
                    ]],
                ]);
            }

            if (str_contains($url, '/sekolah/full-detail/')) {
                $npsn = str_replace('SK-', '', basename(parse_url($url, PHP_URL_PATH)));

                // One school has an unfilled position, which the portal reports as 0/0.
                $lintang = $npsn === '20331902' ? 0 : -7.7517;
                $bujur = $npsn === '20331902' ? 0 : 109.7808;

                return Http::response([
                    'status_code' => 200,
                    'message' => 'success',
                    'data' => ['sekolah' => [[
                        'npsn' => $npsn,
                        'nama' => 'Sekolah '.$npsn,
                        'lintang' => $lintang,
                        'bujur' => $bujur,
                        'kecamatan' => 'Kec. Mirit',
                        'kabupaten' => 'Kab. Kebumen',
                    ]]],
                ]);
            }

            return Http::response(['message' => 'not found'], 404);
        });
    }

    private function officer(School $school): User
    {
        $account = User::create([
            'name' => 'PPDB Officer',
            'email' => 'discovery-officer@siswahub.test',
            'password' => Hash::make('password'),
            'school_id' => $school->id,
            'branch_id' => $school->branches()->value('id'),
            'is_active' => true,
        ]);

        $account->roles()->sync([Role::where('slug', 'ppdb_officer')->firstOrFail()->id]);

        return $account;
    }

    public function test_regency_search_is_proxied_to_sekolah_kita(): void
    {
        $this->fakePortal();
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();

        $response = $this->actingAs($admin)->postJson('/ppdb/api/regencies', ['keyword' => 'kebumen']);

        $response->assertOk()
            ->assertJsonPath('data.0.kode_kabupaten', '030500')
            ->assertJsonPath('data.0.kabupaten', 'Kab. Kebumen');
    }

    public function test_districts_and_candidates_are_synced_from_the_portal(): void
    {
        $this->fakePortal();
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        $districts = $this->actingAs($admin)->postJson('/ppdb/api/districts', ['kode_kabupaten' => '030500  ']);

        $districts->assertOk()
            ->assertJsonPath('data.0.code', '030508')
            ->assertJsonPath('data.0.name', 'Mirit')
            ->assertJsonPath('data.0.schools', 2);

        $this->assertSame(2, PpdbSchoolRef::count());
        $this->assertDatabaseHas('ppdb_school_refs', [
            'npsn' => '20305094',
            'level' => 'smp',
            'status' => 'negeri',
            'district' => 'Mirit',
            'city' => 'Kebumen',
            'kode_kecamatan' => '030508',
            'kode_kabupaten' => '030500',
        ]);

        $candidates = $this->actingAs($admin)->postJson('/ppdb/api/candidates', [
            'kode_kecamatan' => '030508',
            'school_id' => $school->id,
        ]);

        $candidates->assertOk();

        $rows = collect($candidates->json('data'))->keyBy('npsn');

        $this->assertCount(2, $rows);
        $this->assertTrue($rows['20305094']['has_coordinates']);
        $this->assertEqualsWithDelta(-7.7517, $rows['20305094']['latitude'], 0.0001);
        $this->assertEqualsWithDelta(109.7808, $rows['20305094']['longitude'], 0.0001);

        // The portal reports an unfilled position as 0/0, which must not become a real point.
        $this->assertFalse($rows['20331902']['has_coordinates']);
        $this->assertNull($rows['20331902']['latitude']);

        $this->assertSame([], $candidates->json('existing'));
    }

    public function test_candidates_flag_schools_that_are_already_targets(): void
    {
        $this->fakePortal();
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        PpdbTargetSchool::create([
            'school_id' => $school->id,
            'name' => 'SMP NEGERI 1 MIRIT',
            'npsn' => '20305094',
            'level' => 'smp',
            'status' => 'negeri',
        ]);

        $this->actingAs($admin)->postJson('/ppdb/api/districts', ['kode_kabupaten' => '030500'])->assertOk();

        $this->actingAs($admin)->postJson('/ppdb/api/candidates', [
            'kode_kecamatan' => '030508',
            'school_id' => $school->id,
        ])
            ->assertOk()
            ->assertJsonPath('existing.0', '20305094');
    }

    public function test_bulk_store_adds_picked_schools_and_skips_duplicates(): void
    {
        $this->fakePortal();
        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $school = School::orderBy('code')->firstOrFail();

        $this->actingAs($admin)->postJson('/ppdb/api/districts', ['kode_kabupaten' => '030500'])->assertOk();

        $this->actingAs($admin)
            ->post('/ppdb/targets/bulk', [
                'school_id' => $school->id,
                'npsn' => ['20305094', '20331902'],
            ])
            ->assertRedirect('/ppdb/targets')
            ->assertSessionHasNoErrors();

        $this->assertSame(2, PpdbTargetSchool::where('school_id', $school->id)->count());
        $this->assertDatabaseHas('ppdb_target_schools', [
            'npsn' => '20305094',
            'name' => 'SMP NEGERI 1 MIRIT',
            'level' => 'smp',
            'status' => 'negeri',
            'source' => 'kemendikdasmen',
            'school_id' => $school->id,
        ]);

        // Running the same selection again must not create duplicates.
        $this->actingAs($admin)->post('/ppdb/targets/bulk', [
            'school_id' => $school->id,
            'npsn' => ['20305094', '20331902'],
        ])->assertRedirect('/ppdb/targets')->assertSessionHas('error');

        $this->assertSame(2, PpdbTargetSchool::where('school_id', $school->id)->count());
    }

    public function test_discovery_requires_ppdb_manage(): void
    {
        $this->fakePortal();
        $school = School::orderBy('code')->firstOrFail();
        $officer = $this->officer($school);

        $this->actingAs($officer)->get('/ppdb/targets/discover')->assertForbidden();
        $this->actingAs($officer)->postJson('/ppdb/api/districts', ['kode_kabupaten' => '030500'])->assertForbidden();

        $admin = User::where('email', 'admin@siswahub.test')->firstOrFail();
        $this->actingAs($admin)->get('/ppdb/targets/discover')->assertOk();
    }
}
