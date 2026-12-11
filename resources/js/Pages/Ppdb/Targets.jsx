import { Link, router, useForm } from '@inertiajs/react';
import { FileSpreadsheet, Loader2, MapPin, Pencil, Plus, Target, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge, Card, DataTable, Field, Input, Modal, PageHeader, Pagination, Select, StatCard, Textarea, confirmDelete,
} from '../../Components/ui';
import { formatNumber, titleCase } from '../../lib/format';

const levelLabel = (level) => (level === 'mts' ? 'MTs' : 'SMP');

export default function PpdbTargets({ targets, filters, districts, schools, officers, canManage, counts }) {
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters.search ?? '');

    const apply = (params) => router.get('/ppdb/targets', { ...filters, ...params }, { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => {
        const timer = setTimeout(() => {
            if ((filters.search ?? '') !== search) apply({ search });
        }, 350);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <AppLayout title="Sekolah sasaran PPDB">
            <PageHeader
                title="Sekolah sasaran"
                description="Sekolah asal yang akan dikunjungi tim PPDB. Koordinat dipakai untuk memeriksa check-in petugas di lapangan."
            >
                <Link href="/ppdb" className="btn-secondary">
                    <Target className="h-4 w-4" /> Monitoring
                </Link>
                <Link href="/ppdb/imports" className="btn-secondary">
                    <FileSpreadsheet className="h-4 w-4" /> Impor pendaftar
                </Link>
                {canManage && (
                    <Link href="/ppdb/targets/discover" className="btn-secondary">
                        <MapPin className="h-4 w-4" /> Pilih dari data Kemendikdasmen
                    </Link>
                )}
                {canManage && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah sekolah
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Sekolah sasaran" value={formatNumber(counts.targets)} />
                <StatCard label="Sudah dikunjungi" value={formatNumber(counts.visited)} hint="Minimal satu check-in terverifikasi" />
                <StatCard label="Punya koordinat" value={formatNumber(counts.with_coordinates)} hint="Syarat verifikasi check-in" />
                <StatCard label="Perkiraan siswa" value={formatNumber(counts.estimated_students)} hint="Jumlah siswa kelas akhir" />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-4">
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Cari nama, NPSN, atau kecamatan"
                        className="w-full sm:w-64"
                        aria-label="Cari sekolah sasaran"
                    />
                    <Select value={filters.district ?? ''} onChange={(event) => apply({ district: event.target.value })} className="w-full sm:w-48" aria-label="Kecamatan">
                        <option value="">Semua kecamatan</option>
                        {districts.map((district) => (
                            <option key={district} value={district}>{district}</option>
                        ))}
                    </Select>
                    <Select value={filters.level ?? ''} onChange={(event) => apply({ level: event.target.value })} className="w-full sm:w-44" aria-label="Jenjang">
                        <option value="">Semua jenjang</option>
                        <option value="smp">SMP</option>
                        <option value="mts">MTs</option>
                    </Select>
                    <Select value={filters.status ?? ''} onChange={(event) => apply({ status: event.target.value })} className="w-full sm:w-44" aria-label="Status sekolah">
                        <option value="">Semua status</option>
                        <option value="negeri">Negeri</option>
                        <option value="swasta">Swasta</option>
                    </Select>
                    {schools.length > 1 && (
                        <Select value={filters.school_id ?? ''} onChange={(event) => apply({ school_id: event.target.value })} className="w-full sm:w-48" aria-label="Sekolah PPDB">
                            <option value="">Semua sekolah</option>
                            {schools.map((school) => (
                                <option key={school.id} value={school.id}>{school.name}</option>
                            ))}
                        </Select>
                    )}
                </div>

                <DataTable
                    columns={[
                        {
                            key: 'name',
                            label: 'Sekolah',
                            render: (row) => (
                                <div>
                                    <p className="font-medium text-slate-800">{row.name}</p>
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        {row.npsn ? `NPSN ${row.npsn}` : 'Tanpa NPSN'} · {row.district ?? 'Kecamatan belum diisi'}
                                        {row.source === 'kemendikdasmen' ? ' · data Kemendikdasmen' : ''}
                                    </p>
                                </div>
                            ),
                        },
                        {
                            key: 'level',
                            label: 'Jenjang',
                            render: (row) => (
                                <div className="flex flex-wrap gap-1">
                                    <Badge tone="slate">{levelLabel(row.level)}</Badge>
                                    <Badge tone={row.status === 'negeri' ? 'sky' : 'amber'}>{titleCase(row.status)}</Badge>
                                </div>
                            ),
                        },
                        { key: 'pic', label: 'Petugas', render: (row) => row.pic ?? '—' },
                        {
                            key: 'verified_visits_count',
                            label: 'Kunjungan',
                            render: (row) => (
                                <Badge tone={row.verified_visits_count > 0 ? 'emerald' : 'slate'}>
                                    {row.verified_visits_count > 0 ? `${row.verified_visits_count} terverifikasi` : `${row.visits_count} tercatat`}
                                </Badge>
                            ),
                        },
                        {
                            key: 'latitude',
                            label: 'Koordinat',
                            render: (row) => (row.latitude !== null && row.longitude !== null
                                ? <span className="whitespace-nowrap text-xs tabular-nums text-slate-500">{row.latitude.toFixed(5)}, {row.longitude.toFixed(5)}</span>
                                : <span className="text-xs text-rose-600">Belum diisi</span>),
                            hideOnMobile: true,
                        },
                        {
                            key: 'actions',
                            label: '',
                            hideOnMobile: true,
                            render: (row) => (canManage ? (
                                <div className="flex justify-end gap-1">
                                    <button
                                        type="button"
                                        onClick={() => setEditing(row)}
                                        className="rounded-md p-1.5 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"
                                        title="Ubah sekolah"
                                        aria-label={`Ubah ${row.name}`}
                                    >
                                        <Pencil className="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => confirmDelete(`/ppdb/targets/${row.id}`, `Hapus ${row.name} beserta laporan kunjungannya?`)}
                                        className="rounded-md p-1.5 text-slate-400 transition-colors hover:bg-rose-50 hover:text-rose-600"
                                        title="Hapus sekolah"
                                        aria-label={`Hapus ${row.name}`}
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            ) : null),
                        },
                    ]}
                    rows={targets.data}
                    empty={(
                        <p className="px-5 py-10 text-center text-sm text-slate-500">
                            Belum ada sekolah sasaran. Tambahkan sekolah asal yang akan dikunjungi tim Anda.
                        </p>
                    )}
                />

                <Pagination paginator={targets} />
            </Card>

            {editing && (
                <TargetModal
                    target={editing === 'new' ? null : editing}
                    schools={schools}
                    officers={officers}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function TargetModal({ target, schools, officers, onClose }) {
    const isEdit = Boolean(target);
    const { data, setData, post, put, processing, errors } = useForm({
        school_id: target?.school_id ?? schools[0]?.id ?? '',
        name: target?.name ?? '',
        npsn: target?.npsn ?? '',
        level: target?.level ?? 'smp',
        status: target?.status ?? 'negeri',
        district: target?.district ?? '',
        city: target?.city ?? '',
        address: target?.address ?? '',
        latitude: target?.latitude ?? '',
        longitude: target?.longitude ?? '',
        estimated_students: target?.estimated_students ?? '',
        pic_user_id: target?.pic_user_id ?? '',
        notes: target?.notes ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/ppdb/targets/${target.id}`, { onSuccess: onClose });
        else post('/ppdb/targets', { onSuccess: onClose });
    };

    const useCurrentLocation = () => {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition((position) => {
            setData((current) => ({
                ...current,
                latitude: position.coords.latitude.toFixed(6),
                longitude: position.coords.longitude.toFixed(6),
            }));
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={isEdit ? 'Ubah sekolah sasaran' : 'Tambah sekolah sasaran'}
            description="Koordinat dipakai untuk memeriksa apakah check-in petugas benar terjadi di sekolah."
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="ppdb-target-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        {isEdit ? 'Simpan perubahan' : 'Simpan sekolah'}
                    </button>
                </div>
            }
        >
            <form id="ppdb-target-form" onSubmit={submit} className="space-y-4">
                <Field label="Sekolah PPDB" error={errors.school_id} required>
                    <Select value={data.school_id} onChange={(event) => setData('school_id', event.target.value)}>
                        {schools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                </Field>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Nama sekolah" error={errors.name} required className="sm:col-span-2">
                        <Input value={data.name} onChange={(event) => setData('name', event.target.value)} placeholder="SMP Negeri 1 Pekalongan" required />
                    </Field>
                    <Field label="NPSN" error={errors.npsn} hint="Opsional, 8 angka. Membantu pencocokan data pendaftar.">
                        <Input value={data.npsn} onChange={(event) => setData('npsn', event.target.value)} />
                    </Field>
                    <Field label="Perkiraan siswa kelas akhir" error={errors.estimated_students}>
                        <Input type="number" min="0" value={data.estimated_students} onChange={(event) => setData('estimated_students', event.target.value)} />
                    </Field>
                    <Field label="Jenjang" error={errors.level} required>
                        <Select value={data.level} onChange={(event) => setData('level', event.target.value)}>
                            <option value="smp">SMP</option>
                            <option value="mts">MTs</option>
                        </Select>
                    </Field>
                    <Field label="Status" error={errors.status} required>
                        <Select value={data.status} onChange={(event) => setData('status', event.target.value)}>
                            <option value="negeri">Negeri</option>
                            <option value="swasta">Swasta</option>
                        </Select>
                    </Field>
                    <Field label="Kecamatan" error={errors.district}>
                        <Input value={data.district} onChange={(event) => setData('district', event.target.value)} />
                    </Field>
                    <Field label="Kabupaten/kota" error={errors.city}>
                        <Input value={data.city} onChange={(event) => setData('city', event.target.value)} />
                    </Field>
                    <Field label="Alamat" error={errors.address} className="sm:col-span-2">
                        <Input value={data.address} onChange={(event) => setData('address', event.target.value)} />
                    </Field>
                    <Field label="Latitude" error={errors.latitude}>
                        <Input value={data.latitude} onChange={(event) => setData('latitude', event.target.value)} placeholder="-6.9824" />
                    </Field>
                    <Field label="Longitude" error={errors.longitude}>
                        <Input value={data.longitude} onChange={(event) => setData('longitude', event.target.value)} placeholder="110.4091" />
                    </Field>
                    <div className="sm:col-span-2">
                        <button type="button" onClick={useCurrentLocation} className="btn-secondary text-xs">
                            Pakai lokasi saya sekarang
                        </button>
                    </div>
                    <Field label="Petugas" error={errors.pic_user_id} className="sm:col-span-2">
                        <Select value={data.pic_user_id} onChange={(event) => setData('pic_user_id', event.target.value)}>
                            <option value="">Belum ditugaskan</option>
                            {officers.map((officer) => (
                                <option key={officer.id} value={officer.id}>{officer.name}</option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Catatan" error={errors.notes} className="sm:col-span-2">
                        <Textarea rows={2} value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                    </Field>
                </div>
            </form>
        </Modal>
    );
}
