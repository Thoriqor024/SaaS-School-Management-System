import { Link, router, usePage } from '@inertiajs/react';
import { Check, Loader2, MapPin, Search, Target } from 'lucide-react';
import { useMemo, useState } from 'react';
import PpdbMap from '../../Components/PpdbMap';
import { Alert, Badge, Card, EmptyState, Field, Input, PageHeader, Select, StatCard } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';
import { cx, formatNumber, titleCase } from '../../lib/format';
import { postJson } from '../../lib/http';

export default function PpdbDiscover({ schools, officers }) {
    const { csrfToken } = usePage().props;
    const [keyword, setKeyword] = useState('');
    const [regencies, setRegencies] = useState([]);
    const [regency, setRegency] = useState(null);
    const [districts, setDistricts] = useState([]);
    const [districtCode, setDistrictCode] = useState('');
    const [candidates, setCandidates] = useState([]);
    const [existing, setExisting] = useState([]);
    const [selected, setSelected] = useState([]);
    const [schoolId, setSchoolId] = useState(schools[0]?.id ?? '');
    const [officerId, setOfficerId] = useState('');
    const [busy, setBusy] = useState('');
    const [error, setError] = useState('');
    const [searched, setSearched] = useState(false);

    const district = districts.find((row) => row.code === districtCode) ?? null;

    const selectable = useMemo(
        () => candidates.filter((row) => !existing.includes(row.npsn)),
        [candidates, existing]
    );

    const withCoordinates = candidates.filter((row) => row.has_coordinates).length;

    const mapPoints = candidates.map((row) => ({
        id: row.npsn,
        name: row.name,
        district: row.district,
        state: 'pending',
        applicants: 0,
        latitude: row.latitude,
        longitude: row.longitude,
    }));

    const call = async (key, url, payload) => {
        setBusy(key);
        setError('');

        try {
            return await postJson(url, payload, csrfToken);
        } catch (requestError) {
            setError(requestError.message);
            return null;
        } finally {
            setBusy('');
        }
    };

    const searchRegencies = async (term = keyword) => {
        if (!schoolId) {
            setError('Akun Anda belum terhubung ke sekolah PPDB. Minta admin menautkan sekolah dulu.');
            return;
        }

        if (term.trim().length < 3) {
            setError('Ketik minimal 3 huruf nama kabupaten atau kota.');
            return;
        }

        const result = await call('regencies', '/ppdb/api/regencies', { keyword: term.trim() });

        if (result) {
            setSearched(true);
            setRegencies(result.data ?? []);
            setRegency(null);
            setDistricts([]);
            setDistrictCode('');
            setCandidates([]);
            setExisting([]);
            setSelected([]);
        }
    };

    const chooseRegency = async (row, refresh = false) => {
        setRegency(row);
        setDistricts([]);
        setDistrictCode('');
        setCandidates([]);
        setExisting([]);
        setSelected([]);

        const result = await call('districts', '/ppdb/api/districts', {
            kode_kabupaten: row.kode_kabupaten,
            refresh,
        });

        if (result) {
            setDistricts(result.data ?? []);
        }
    };

    const chooseDistrict = async (code, forSchool = schoolId) => {
        setDistrictCode(code);
        setCandidates([]);
        setExisting([]);
        setSelected([]);

        if (!code) return;

        if (!forSchool) {
            setError('Pilih sekolah PPDB dulu supaya sistem tahu sasaran ini milik sekolah mana.');
            return;
        }

        const result = await call('candidates', '/ppdb/api/candidates', {
            kode_kecamatan: code,
            school_id: forSchool,
        });

        if (result) {
            setCandidates(result.data ?? []);
            setExisting(result.existing ?? []);
        }
    };

    const chooseSchool = (id) => {
        setSchoolId(id);
        setSelected([]);

        if (districtCode) chooseDistrict(districtCode, id);
    };

    const toggle = (npsn) => {
        setSelected((current) => (current.includes(npsn)
            ? current.filter((item) => item !== npsn)
            : [...current, npsn]));
    };

    const toggleAll = () => {
        setSelected((current) => (current.length === selectable.length ? [] : selectable.map((row) => row.npsn)));
    };

    const submit = () => {
        setError('');

        if (!schoolId) {
            setError('Akun Anda belum terhubung ke sekolah PPDB. Minta admin menautkan sekolah dulu.');
            return;
        }

        router.post('/ppdb/targets/bulk', {
            school_id: schoolId,
            pic_user_id: officerId || null,
            npsn: selected,
        }, {
            preserveScroll: true,
            onError: (errors) => setError(
                errors.school_id ?? errors.npsn ?? 'Sekolah sasaran belum tersimpan. Periksa pilihan Anda, lalu coba lagi.'
            ),
        });
    };

    return (
        <AppLayout title="Pilih sekolah sasaran">
            <PageHeader
                title="Pilih sekolah sasaran"
                description="Cari kabupaten/kota, pilih kecamatan, lalu centang sekolah yang akan dikunjungi. Data sekolah dan koordinatnya diambil dari Kemendikdasmen."
            >
                <Link href="/ppdb/targets" className="btn-secondary">
                    <Target className="h-4 w-4" /> Daftar sasaran
                </Link>
            </PageHeader>

            {error && (
                <div className="mb-4">
                    <Alert tone="rose">{error}</Alert>
                </div>
            )}

            {schools.length === 0 ? (
                <div className="mb-4">
                    <Alert tone="amber">
                        Akun Anda belum terhubung ke sekolah PPDB. Sasaran selalu disimpan untuk satu sekolah,
                        jadi minta admin menautkan akun Anda ke sekolah lebih dulu.
                    </Alert>
                </div>
            ) : (
                <Card className="mb-4 grid gap-4 p-5 sm:grid-cols-2">
                    <Field label="Sekolah PPDB" hint="Sasaran yang dipilih disimpan untuk sekolah ini.">
                        <Select value={schoolId} onChange={(event) => chooseSchool(event.target.value)} disabled={schools.length < 2}>
                            {schools.map((school) => (
                                <option key={school.id} value={school.id}>{school.name}</option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Petugas" hint="Sekolah yang dipilih langsung ditugaskan ke petugas ini.">
                        <Select value={officerId} onChange={(event) => setOfficerId(event.target.value)}>
                            <option value="">Belum ditugaskan</option>
                            {officers.map((officer) => (
                                <option key={officer.id} value={officer.id}>{officer.name}</option>
                            ))}
                        </Select>
                    </Field>
                </Card>
            )}

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Kabupaten/kota" value={regency?.kabupaten ?? '—'} hint={regency?.provinsi ?? 'Belum dipilih'} />
                <StatCard
                    label="Kecamatan"
                    value={district?.name ?? '—'}
                    hint={district ? `${district.schools} sekolah SMP/MTs` : 'Belum dipilih'}
                />
                <StatCard
                    label="Sekolah ditemukan"
                    value={formatNumber(candidates.length)}
                    hint={`${withCoordinates} punya koordinat`}
                />
                <StatCard
                    label="Dipilih"
                    value={formatNumber(selected.length)}
                    hint={`${existing.length} sudah jadi sasaran`}
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="p-5 lg:col-span-1">
                    <div className="flex items-baseline gap-2">
                        <span className="text-xs font-medium tabular-nums text-slate-400">Langkah 1</span>
                        <h2 className="text-sm font-semibold text-slate-900">Cakupan area</h2>
                    </div>

                    <div className="mt-4">
                        <Field label="Cari kabupaten/kota" hint="Minimal 3 huruf, misalnya “Kebumen”.">
                            <div className="flex gap-2">
                                <Input
                                    value={keyword}
                                    onChange={(event) => setKeyword(event.target.value)}
                                    onKeyDown={(event) => {
                                        if (event.key === 'Enter') {
                                            event.preventDefault();
                                            searchRegencies();
                                        }
                                    }}
                                    placeholder="Nama kabupaten atau kota"
                                />
                                <button
                                    type="button"
                                    onClick={() => searchRegencies()}
                                    disabled={busy === 'regencies' || schools.length === 0}
                                    className="btn-primary shrink-0"
                                    aria-label="Cari kabupaten/kota"
                                >
                                    {busy === 'regencies' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Search className="h-4 w-4" />}
                                </button>
                            </div>
                        </Field>
                    </div>

                    {searched && (
                        <div className="mt-3 space-y-1">
                            {regencies.length === 0 && (
                                <p className="text-xs text-slate-500">Tidak ada kabupaten/kota yang cocok. Coba kata kunci lain.</p>
                            )}
                            {regencies.map((row) => (
                                <button
                                    key={row.kode_kabupaten}
                                    type="button"
                                    onClick={() => chooseRegency(row)}
                                    className={cx(
                                        'flex w-full items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left text-sm transition-colors duration-150',
                                        regency?.kode_kabupaten === row.kode_kabupaten
                                            ? 'border-brand-300 bg-brand-50 text-brand-800'
                                            : 'border-transparent text-slate-700 hover:bg-slate-50'
                                    )}
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{row.kabupaten}</span>
                                        <span className="block truncate text-xs text-slate-500">{row.provinsi}</span>
                                    </span>
                                    <span className="text-xs tabular-nums text-slate-400">{row.kode_kabupaten}</span>
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="mt-5 border-t border-slate-100 pt-4">
                        <div className="flex items-baseline gap-2">
                            <span className="text-xs font-medium tabular-nums text-slate-400">Langkah 2</span>
                            <h2 className="text-sm font-semibold text-slate-900">Kecamatan</h2>
                        </div>

                        <Select
                            value={districtCode}
                            onChange={(event) => chooseDistrict(event.target.value)}
                            disabled={!regency || schools.length === 0 || busy === 'districts'}
                            className="mt-3"
                        >
                            <option value="">{regency ? 'Pilih kecamatan' : 'Pilih kabupaten/kota dulu'}</option>
                            {districts.map((row) => (
                                <option key={row.code} value={row.code}>{row.name} ({row.schools})</option>
                            ))}
                        </Select>

                        {busy === 'districts' && (
                            <p className="mt-2 flex items-center gap-1.5 text-xs text-slate-500">
                                <Loader2 className="h-3 w-3 animate-spin" /> Mengambil daftar kecamatan dan sekolah
                            </p>
                        )}

                        {regency && (
                            <button
                                type="button"
                                onClick={() => chooseRegency(regency, true)}
                                className="btn-secondary mt-3 w-full text-xs"
                                disabled={busy === 'districts'}
                            >
                                Ambil ulang data {regency.kabupaten}
                            </button>
                        )}
                    </div>
                </Card>

                <Card className="overflow-hidden lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div className="min-w-0">
                            <h2 className="text-sm font-semibold text-slate-900">Sekolah di kecamatan ini</h2>
                            <p className="mt-1 text-xs text-slate-500">
                                {district
                                    ? `${district.name} · ${district.schools} sekolah SMP/MTs`
                                    : 'Pilih kecamatan untuk memuat daftar sekolah.'}
                            </p>
                        </div>
                        {selectable.length > 0 && (
                            <button type="button" onClick={toggleAll} className="btn-secondary text-xs">
                                {selected.length === selectable.length ? 'Batalkan semua' : `Pilih semua (${selectable.length})`}
                            </button>
                        )}
                    </div>

                    {busy === 'candidates' && (
                        <p className="flex items-center justify-center gap-2 px-5 py-16 text-sm text-slate-500">
                            <Loader2 className="h-4 w-4 animate-spin" /> Mengambil sekolah dan koordinatnya
                        </p>
                    )}

                    {busy !== 'candidates' && candidates.length === 0 && (
                        <EmptyState
                            icon={MapPin}
                            title="Belum ada sekolah yang ditampilkan"
                            description="Pilih kabupaten/kota dan kecamatan di sebelah kiri. Daftar sekolah akan muncul di sini."
                        />
                    )}

                    {candidates.length > 0 && (
                        <div className="max-h-[440px] overflow-y-auto">
                            <table className="min-w-full">
                                <thead className="sticky top-0 bg-slate-50">
                                    <tr>
                                        <th className="th w-10">
                                            <span className="sr-only">Pilih</span>
                                        </th>
                                        <th className="th">Sekolah</th>
                                        <th className="th">Jenjang</th>
                                        <th className="th">Koordinat</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {candidates.map((row) => {
                                        const isExisting = existing.includes(row.npsn);
                                        const isSelected = selected.includes(row.npsn);

                                        return (
                                            <tr key={row.npsn} className={cx(isExisting ? 'bg-slate-50/60' : 'hover:bg-slate-50')}>
                                                <td className="td">
                                                    <input
                                                        type="checkbox"
                                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                                        checked={isSelected}
                                                        disabled={isExisting}
                                                        onChange={() => toggle(row.npsn)}
                                                        aria-label={`Pilih ${row.name}`}
                                                    />
                                                </td>
                                                <td className="td">
                                                    <p className="font-medium text-slate-800">{row.name}</p>
                                                    <p className="mt-0.5 text-xs text-slate-500">
                                                        NPSN {row.npsn} · {row.village ?? 'Desa belum diisi'} · {row.address ?? 'Alamat belum diisi'}
                                                    </p>
                                                </td>
                                                <td className="td">
                                                    <div className="flex flex-wrap gap-1">
                                                        <Badge tone="slate">{row.level === 'mts' ? 'MTs' : 'SMP'}</Badge>
                                                        <Badge tone={row.status === 'negeri' ? 'sky' : 'amber'}>{titleCase(row.status)}</Badge>
                                                        {isExisting && <Badge tone="emerald">Sudah jadi sasaran</Badge>}
                                                    </div>
                                                </td>
                                                <td className="td">
                                                    {row.has_coordinates ? (
                                                        <span className="text-xs tabular-nums text-slate-500">
                                                            {row.latitude.toFixed(5)}, {row.longitude.toFixed(5)}
                                                        </span>
                                                    ) : (
                                                        <span className="text-xs text-rose-600">Belum ada koordinat</span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {candidates.length > 0 && (
                        <div className="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/60 px-5 py-4">
                            <p className="text-xs text-slate-600">
                                {selected.length > 0
                                    ? `${selected.length} sekolah akan ditambahkan sebagai sasaran kunjungan.`
                                    : 'Centang sekolah yang akan dijadikan sasaran.'}
                            </p>
                            <button
                                type="button"
                                onClick={submit}
                                disabled={selected.length === 0}
                                className="btn-primary"
                            >
                                <Check className="h-4 w-4" />
                                {selected.length > 0 ? `Tambah ${selected.length} sekolah` : 'Tambah sekolah sasaran'}
                            </button>
                        </div>
                    )}
                </Card>
            </div>

            {candidates.length > 0 && (
                <Card className="mt-4 p-5">
                    <h2 className="text-sm font-semibold text-slate-900">Sebaran sekolah</h2>
                    <p className="mb-3 mt-1 text-xs text-slate-500">
                        Sekolah tanpa koordinat tidak muncul di peta. Lengkapi koordinatnya dari halaman daftar sasaran.
                    </p>
                    <PpdbMap points={mapPoints} height={340} />
                </Card>
            )}
        </AppLayout>
    );
}
