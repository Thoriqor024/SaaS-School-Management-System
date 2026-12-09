import { Link, router } from '@inertiajs/react';
import { CheckCircle2, Loader2, MapPin, Search, Target } from 'lucide-react';
import { useMemo, useState } from 'react';
import PpdbMap from '../../Components/PpdbMap';
import { Alert, Badge, Card, EmptyState, Field, Input, PageHeader, Select, StatCard } from '../../Components/ui';
import AppLayout from '../../Layouts/AppLayout';
import { cx, formatNumber, titleCase } from '../../lib/format';

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

async function postJson(url, payload) {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify(payload),
    });

    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        throw new Error(body.message ?? 'Permintaan ke server gagal.');
    }

    return body;
}

export default function PpdbDiscover({ schools, officers }) {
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
            return await postJson(url, payload);
        } catch (requestError) {
            setError(requestError.message);
            return null;
        } finally {
            setBusy('');
        }
    };

    const searchRegencies = async (term = keyword) => {
        if (!schoolId) {
            setError('Akun ini belum terhubung ke sekolah PPDB. Hubungi admin untuk menautkan sekolah.');
            return;
        }

        if (term.trim().length < 3) {
            setError('Ketik minimal 3 huruf nama kabupaten/kota.');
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
            setError('Pilih sekolah PPDB dulu sebelum memuat sekolah sasaran.');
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
            setError('Akun ini belum terhubung ke sekolah PPDB. Hubungi admin untuk menautkan sekolah.');
            return;
        }

        router.post('/ppdb/targets/bulk', {
            school_id: schoolId,
            pic_user_id: officerId || null,
            npsn: selected,
        }, {
            preserveScroll: true,
            onError: (errors) => setError(
                errors.school_id ?? errors.npsn ?? 'Sekolah sasaran gagal disimpan. Periksa data lalu coba lagi.'
            ),
        });
    };

    return (
        <AppLayout title="Pilih sekolah sasaran">
            <PageHeader
                title="Pilih sekolah sasaran"
                description="Pilih kabupaten/kota lalu kecamatan, dan sistem menampilkan sekolah SMP/MTs beserta titik koordinatnya dari data Kemendikdasmen."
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

            <Card className="mb-4 p-4">
                {schools.length === 0 ? (
                    <Alert tone="amber">
                        Akun ini belum terhubung ke sekolah PPDB. Sasaran selalu disimpan untuk satu sekolah, jadi minta admin menautkan akun Anda ke sekolah atau membuat sekolah dulu.
                    </Alert>
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <Field label="Sekolah PPDB" hint="Sasaran yang dipilih disimpan untuk sekolah ini.">
                            <Select value={schoolId} onChange={(event) => chooseSchool(event.target.value)} disabled={schools.length < 2}>
                                {schools.map((school) => (
                                    <option key={school.id} value={school.id}>{school.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Petugas (opsional)" hint="Sekolah yang dipilih langsung ditugaskan ke petugas ini.">
                            <Select value={officerId} onChange={(event) => setOfficerId(event.target.value)}>
                                <option value="">Belum ditugaskan</option>
                                {officers.map((officer) => (
                                    <option key={officer.id} value={officer.id}>{officer.name}</option>
                                ))}
                            </Select>
                        </Field>
                    </div>
                )}
            </Card>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Kabupaten/kota" value={regency?.kabupaten ?? '—'} icon={MapPin} tone="indigo" hint={regency?.provinsi ?? 'Belum dipilih'} />
                <StatCard label="Kecamatan" value={district?.name ?? '—'} icon={MapPin} tone="sky" hint={district ? `${district.schools} sekolah SMP/MTs` : 'Belum dipilih'} />
                <StatCard label="Sekolah ditemukan" value={formatNumber(candidates.length)} icon={Target} tone="violet" hint={`${withCoordinates} punya koordinat`} />
                <StatCard label="Dipilih" value={formatNumber(selected.length)} icon={CheckCircle2} tone="emerald" hint={`${existing.length} sudah jadi sasaran`} />
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="space-y-4 p-4 lg:col-span-1">
                    <div>
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Langkah 1</p>
                        <h2 className="text-sm font-semibold text-slate-900">Cakupan area</h2>
                    </div>

                    <Field label="Cari kabupaten/kota" hint="Minimal 3 huruf, mis. “Kebumen”.">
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
                                placeholder="Kebumen"
                            />
                            <button
                                type="button"
                                onClick={() => searchRegencies()}
                                disabled={busy === 'regencies' || schools.length === 0}
                                className="btn-primary shrink-0"
                            >
                                {busy === 'regencies' ? <Loader2 className="h-4 w-4 animate-spin" /> : <Search className="h-4 w-4" />}
                            </button>
                        </div>
                    </Field>

                    {searched && (
                        <div className="space-y-1.5">
                            {regencies.length === 0 && (
                                <p className="text-xs text-slate-500">Tidak ada kabupaten/kota yang cocok.</p>
                            )}
                            {regencies.map((row) => (
                                <button
                                    key={row.kode_kabupaten}
                                    type="button"
                                    onClick={() => chooseRegency(row)}
                                    className={cx(
                                        'flex w-full items-center justify-between gap-2 rounded-xl border px-3 py-2 text-left text-sm transition',
                                        regency?.kode_kabupaten === row.kode_kabupaten
                                            ? 'border-brand-300 bg-brand-50 text-brand-800'
                                            : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                                    )}
                                >
                                    <span className="min-w-0">
                                        <span className="block truncate font-medium">{row.kabupaten}</span>
                                        <span className="block truncate text-[11px] text-slate-500">{row.provinsi}</span>
                                    </span>
                                    <span className="text-[11px] tabular-nums text-slate-400">{row.kode_kabupaten}</span>
                                </button>
                            ))}
                        </div>
                    )}

                    <div className="border-t border-slate-100 pt-3">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Langkah 2</p>
                        <h2 className="mb-2 text-sm font-semibold text-slate-900">Kecamatan</h2>

                        <Select value={districtCode} onChange={(event) => chooseDistrict(event.target.value)} disabled={!regency || schools.length === 0 || busy === 'districts'}>
                            <option value="">{regency ? 'Pilih kecamatan…' : 'Pilih kabupaten/kota dulu'}</option>
                            {districts.map((row) => (
                                <option key={row.code} value={row.code}>{row.name} ({row.schools})</option>
                            ))}
                        </Select>

                        {busy === 'districts' && (
                            <p className="mt-2 flex items-center gap-1.5 text-[11px] text-slate-500">
                                <Loader2 className="h-3 w-3 animate-spin" /> Mengambil daftar sekolah kabupaten/kota…
                            </p>
                        )}
                        {regency && (
                            <button
                                type="button"
                                onClick={() => chooseRegency(regency, true)}
                                className="btn-secondary mt-2 w-full text-xs"
                                disabled={busy === 'districts'}
                            >
                                Sinkronkan ulang data kabupaten/kota ini
                            </button>
                        )}
                    </div>
                </Card>

                <Card className="overflow-hidden lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <div>
                            <h2 className="text-sm font-semibold text-slate-900">Sekolah di kecamatan ini</h2>
                            <p className="text-xs text-slate-500">
                                {district ? `${district.name} · ${district.schools} sekolah SMP/MTs` : 'Pilih kecamatan untuk memuat daftar sekolah.'}
                            </p>
                        </div>
                        {selectable.length > 0 && (
                            <button type="button" onClick={toggleAll} className="btn-secondary text-xs">
                                {selected.length === selectable.length ? 'Batal pilih semua' : `Pilih semua (${selectable.length})`}
                            </button>
                        )}
                    </div>

                    {busy === 'candidates' && (
                        <p className="flex items-center justify-center gap-2 px-4 py-16 text-sm text-slate-500">
                            <Loader2 className="h-4 w-4 animate-spin" /> Mengambil daftar sekolah dan koordinatnya…
                        </p>
                    )}

                    {busy !== 'candidates' && candidates.length === 0 && (
                        <EmptyState
                            icon={MapPin}
                            title="Belum ada sekolah"
                            description="Pilih kabupaten/kota lalu kecamatan di sebelah kiri untuk menampilkan sekolah yang bisa dijadikan sasaran."
                        />
                    )}

                    {candidates.length > 0 && (
                        <div className="max-h-[420px] overflow-y-auto">
                            <table className="min-w-full">
                                <thead className="sticky top-0 bg-slate-50/95 backdrop-blur">
                                    <tr>
                                        <th className="th w-10" />
                                        <th className="th">Sekolah</th>
                                        <th className="th">Bentuk</th>
                                        <th className="th">Koordinat</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {candidates.map((row) => {
                                        const isExisting = existing.includes(row.npsn);
                                        const isSelected = selected.includes(row.npsn);

                                        return (
                                            <tr key={row.npsn} className={cx(isExisting ? 'bg-slate-50/60' : 'hover:bg-slate-50/70')}>
                                                <td className="td">
                                                    <input
                                                        type="checkbox"
                                                        className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                                        checked={isSelected}
                                                        disabled={isExisting}
                                                        onChange={() => toggle(row.npsn)}
                                                    />
                                                </td>
                                                <td className="td">
                                                    <p className="font-medium text-slate-800">{row.name}</p>
                                                    <p className="text-[11px] text-slate-500">
                                                        NPSN {row.npsn} · {row.village ?? '—'} · {row.address ?? 'Alamat belum diisi'}
                                                    </p>
                                                </td>
                                                <td className="td">
                                                    <div className="flex flex-wrap gap-1">
                                                        <Badge tone="indigo">{(row.level ?? 'smp').toUpperCase()}</Badge>
                                                        <Badge tone={row.status === 'negeri' ? 'sky' : 'amber'}>{titleCase(row.status)}</Badge>
                                                        {isExisting && <Badge tone="emerald">Sudah jadi sasaran</Badge>}
                                                    </div>
                                                </td>
                                                <td className="td">
                                                    {row.has_coordinates ? (
                                                        <span className="text-[11px] tabular-nums text-slate-500">
                                                            {row.latitude.toFixed(5)}, {row.longitude.toFixed(5)}
                                                        </span>
                                                    ) : (
                                                        <span className="text-[11px] text-rose-600">Belum ada koordinat</span>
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
                        <div className="space-y-3 border-t border-slate-100 p-4">
                            <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Langkah 3</p>

                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-xs text-slate-500">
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
                                    <CheckCircle2 className="h-4 w-4" />
                                    Tambah {selected.length || ''} sekolah sasaran
                                </button>
                            </div>
                        </div>
                    )}
                </Card>
            </div>

            {candidates.length > 0 && (
                <Card className="mt-4 p-4">
                    <h2 className="mb-2 text-sm font-semibold text-slate-900">Sebaran sekolah</h2>
                    <PpdbMap points={mapPoints} height={340} />
                    <p className="mt-2 text-[11px] text-slate-500">
                        Pin merah = belum menjadi sasaran. Sekolah tanpa koordinat tidak muncul di peta dan bisa dilengkapi manual di halaman daftar sasaran.
                    </p>
                </Card>
            )}
        </AppLayout>
    );
}
