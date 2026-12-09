# Kemendikdasmen school data (reverse-engineered)

Captured from the live portals on 2026-12-08 with a headless browser recording the
network traffic of:

- <https://data.kemendikdasmen.go.id/data-induk/satpen/daftar>
- <https://sekolah.data.kemendikdasmen.go.id/sekolah> and `/peta-sekolah`

Both portals are public, read-only, no authentication. No cookies or tokens are
needed, so nothing secret is stored here — only the endpoint shapes the app calls.
The Laravel clients live in `app/Support/Kemendikdasmen/`.

## 1. Portal Data — school list per region

Base: `https://api.data.belajar.id/data-portal-backend/v2`

### Provinces

```
GET /master-data/filters/satuan-pendidikan/360
```

Returns `filters.kodeWilayah[]` = `{ id: "030000", displayName: "JAWA TENGAH" }`
plus all other filter groups (bentuk, status, jalur, …).

### Schools of a region

```
GET /master-data/satuan-pendidikan/daftar-data-induk/360
    ?kodeWilayah=<provinsi|kabupaten|kecamatan>
    &bentukPendidikan=smp|mts
    &limit=200&offset=0
```

`kodeWilayah` is the six digit Kemendagri/BPS code, trimmed of spaces:

| Level     | Example  | Notes                                  |
|-----------|----------|----------------------------------------|
| Provinsi  | `030000` | from the filter endpoint               |
| Kabupaten | `030500` | 4 digit prefix + `00`                  |
| Kecamatan | `030508` | school rows carry `030508AS` (village) |

Response:

```json
{
  "data": [{
    "satuanPendidikanId": "f01e235a-...",
    "npsn": "20305094",
    "nama": "SMP NEGERI 1 MIRIT",
    "bentukPendidikan": "SMP",
    "statusSatuanPendidikan": "NEGERI",
    "jenjangPendidikan": "PENDIDIKAN DASAR",
    "kodeWilayah": "030508AS",
    "namaDesa": "WINONG",
    "namaKecamatan": "KEC. MIRIT",
    "namaKabupaten": "KAB. KEBUMEN",
    "namaProvinsi": "PROV. JAWA TENGAH",
    "alamatJalan": "Jl. Raya Mirit KM 4 Winong, Mirit"
  }],
  "meta": { "limit": 200, "offset": 0, "total": 1 }
}
```

Notes:

- `limit` up to 500 works; the client paginates in steps of 200.
- A region with no schools of that bentuk answers `404 {"error":{"message":"Record not found"}}`.
- `bentukPendidikan` is case sensitive: `smp`, `mts` (not `SMP`, not `mts-sederajat`).
- **There are no coordinates in this API.** That is why the picker joins Sekolah Kita.

## 2. Sekolah Kita — regency lookup and coordinates

Base: `https://sekolah.data.kemendikdasmen.go.id/v1/sekolah-service`

### Regency search (used for the "kabupaten/kota" box)

```
POST /referensi/wilayah
{"keyword": "kebumen"}
```

```json
{"status_code":200,"message":"success","data":[{
  "kode_provinsi":"030000  ","provinsi":"Prov. Jawa Tengah",
  "kode_kabupaten":"030500  ","kabupaten":"Kab. Kebumen"
}]}
```

Codes come back space padded and only at regency level (a district keyword returns
an empty list), so districts are derived from the schools the Portal Data returns.

### School profile + coordinates (per sekolah_id)

```
GET /sekolah/full-detail/{sekolah_id}
```

`data.sekolah[0]` contains `lintang`, `bujur`, `alamat_jalan`, `kecamatan`,
`kabupaten`, `akreditasi`, rombel/peserta-didik stats, …

- The path needs the Sekolah Kita `sekolah_id`, not the NPSN. A NPSN in the path
  answers `200` with an empty `sekolah` list, so the NPSN is resolved first:

```
POST /sekolah/cari-sekolah
{"page": 0, "size": 10, "keyword": "20331637"}
// data[0].sekolah_id
```

  `page` is zero based and both `page` and `size` are required.
- An unfilled position is reported as `lintang: 0, bujur: 0`; the client stores
  `null` instead so it never becomes a real point on the map.

### Other endpoints seen (not used yet)

```
POST /sekolah/cari-sekolah            {page,size,keyword,kabupaten_kota,bentuk_pendidikan,status_sekolah}
POST /sekolah/cari-sekolah-by-location {lintang,bujur}   -> nearby schools with lintang/bujur/distance_km
GET  /referensi/bentuk-pendidikan
```

## How the app uses this

1. `POST /ppdb/api/regencies` → Sekolah Kita `/referensi/wilayah`.
2. `POST /ppdb/api/districts` → `SchoolReference::syncRegency()` pulls SMP and MTs
   of the regency from Portal Data into `ppdb_school_refs` (once a day), then
   groups them by district code.
3. `POST /ppdb/api/candidates` → rows of one district, filling missing coordinates
   from `/sekolah/cari-sekolah` then `/sekolah/full-detail/{sekolah_id}` (cached,
   budgeted per request). It also tells the page which NPSN already belong to the
   selected PPDB school.
4. `POST /ppdb/targets/bulk` → creates `ppdb_target_schools` rows with
   `source = kemendikdasmen`, skipping NPSN that are already targets of that school.

Be a good citizen with these public APIs: the sync is cached for a day, coordinate
lookups are budgeted, and requests carry a normal user agent with a timeout.
