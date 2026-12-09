import { Link, router, useForm } from '@inertiajs/react';
import { Crosshair, Loader2, MapPin, ShieldCheck, Target } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, DataTable, Field, Input, Modal, PageHeader, Select, StatCard, Textarea, confirmDelete } from '../../Components/ui';
import { formatDate, formatNumber } from '../../lib/format';
import { compressImage } from '../../lib/image';

const METHOD_LABELS = {
    brochure: 'Sebar brosur',
    presentation: 'Presentasi di sekolah',
    exhibition: 'Pameran atau stan',
};

export default function PpdbVisits({ targets, visits, canVisit, canManage, methods, radius, today }) {
    const [checkingIn, setCheckingIn] = useState(null);

    const verifiedCount = visits.filter((visit) => visit.is_verified).length;

    return (
        <AppLayout title="Kunjungan lapangan">
            <PageHeader
                title="Kunjungan lapangan"
                description={`Petugas check-in dengan GPS. Kunjungan dianggap sah bila jaraknya dalam ${radius} m dari titik sekolah.`}
            >
                <Link href="/ppdb/targets" className="btn-secondary">
                    <Target className="h-4 w-4" /> Sekolah sasaran
                </Link>
                <Link href="/ppdb" className="btn-primary">
                    <ShieldCheck className="h-4 w-4" /> Monitoring
                </Link>
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <StatCard label="Sekolah yang bisa dikunjungi" value={formatNumber(targets.length)} hint="Ditugaskan atau belum bertugas" />
                <StatCard label="Kunjungan tercatat" value={formatNumber(visits.length)} hint="Termasuk yang belum terverifikasi" />
                <StatCard label="Terverifikasi geotag" value={formatNumber(verifiedCount)} hint={`Radius ${radius} m`} />
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="overflow-hidden">
                    <CardHeader title="Sekolah untuk dikunjungi" description="Pilih check-in pada sekolah yang sudah Anda datangi." />
                    <DataTable
                        columns={[
                            {
                                key: 'name',
                                label: 'Sekolah',
                                render: (row) => (
                                    <div>
                                        <p className="font-medium text-slate-800">{row.name}</p>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            {row.district ?? 'Kecamatan belum diisi'} · {row.pic ? `Petugas ${row.pic}` : 'Belum ditugaskan'}
                                        </p>
                                    </div>
                                ),
                            },
                            {
                                key: 'state',
                                label: 'Status',
                                render: (row) => (
                                    <Badge tone={row.verified_visits_count > 0 ? 'emerald' : row.has_coordinates ? 'amber' : 'rose'}>
                                        {row.verified_visits_count > 0
                                            ? `${row.verified_visits_count} terverifikasi`
                                            : row.has_coordinates ? 'Belum dikunjungi' : 'Tanpa koordinat'}
                                    </Badge>
                                ),
                            },
                            {
                                key: 'last_visit_date',
                                label: 'Kunjungan terakhir',
                                render: (row) => formatDate(row.last_visit_date),
                                hideOnMobile: true,
                            },
                            {
                                key: 'actions',
                                label: '',
                                hideOnMobile: true,
                                render: (row) => (canVisit && row.has_coordinates ? (
                                    <button type="button" onClick={() => setCheckingIn(row)} className="btn-secondary text-xs">
                                        <MapPin className="h-3.5 w-3.5" /> Check-in
                                    </button>
                                ) : null),
                            },
                        ]}
                        rows={targets}
                        empty={<p className="px-5 py-10 text-center text-sm text-slate-500">Belum ada sekolah yang ditugaskan kepada Anda.</p>}
                    />

                    {canVisit && (
                        <div className="border-t border-slate-100 bg-slate-50/60 p-4">
                            <button
                                type="button"
                                onClick={() => setCheckingIn(targets[0] ?? null)}
                                disabled={targets.length === 0}
                                className="btn-primary w-full"
                            >
                                <MapPin className="h-4 w-4" /> Catat kunjungan
                            </button>
                        </div>
                    )}
                </Card>

                <Card className="overflow-hidden">
                    <CardHeader title="Laporan kunjungan terbaru" description="Jarak check-in dan status verifikasinya." />
                    <DataTable
                        columns={[
                            { key: 'school', label: 'Sekolah' },
                            { key: 'officer', label: 'Petugas' },
                            { key: 'visit_date', label: 'Tanggal', render: (row) => formatDate(row.visit_date) },
                            {
                                key: 'is_verified',
                                label: 'Geotag',
                                render: (row) => (
                                    <div className="flex flex-col gap-1">
                                        <Badge tone={row.is_verified ? 'emerald' : row.outcome === 'not_reached' ? 'slate' : 'amber'}>
                                            {row.outcome === 'not_reached'
                                                ? 'Tidak tercapai'
                                                : row.is_verified ? 'Terverifikasi' : 'Di luar radius, menunggu verifikasi'}
                                        </Badge>
                                        <span className="text-xs text-slate-500">
                                            {row.outcome === 'not_reached'
                                                ? row.notes ?? 'Tanpa catatan'
                                                : `${formatNumber(row.distance_meters)} m dari sekolah${row.accuracy_meters ? ` · GPS ±${formatNumber(row.accuracy_meters)} m` : ''}`}
                                        </span>
                                        {row.outcome === 'visited' && (
                                            <span className="text-xs text-slate-500">
                                                {formatNumber(row.brochure_count)} brosur · {formatNumber(row.audience_count)} siswa ditemui
                                            </span>
                                        )}
                                        {row.photo_url && (
                                            <a href={row.photo_url} target="_blank" rel="noreferrer" className="text-xs font-medium text-brand-700 hover:underline">
                                                Lihat foto bukti
                                            </a>
                                        )}
                                    </div>
                                ),
                            },
                            {
                                key: 'actions',
                                label: '',
                                hideOnMobile: true,
                                render: (row) => (
                                    <div className="flex flex-col items-end gap-2">
                                        {canManage && row.outcome === 'visited' && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/ppdb/visits/${row.id}/verify`, {}, { preserveScroll: true })}
                                                className="btn-secondary btn-sm"
                                                title={row.is_verified ? 'Cabut verifikasi manual' : 'Verifikasi setelah memeriksa foto dan akurasi GPS'}
                                            >
                                                <ShieldCheck className="h-3.5 w-3.5" />
                                                {row.is_verified ? 'Batalkan verifikasi' : 'Verifikasi manual'}
                                            </button>
                                        )}
                                        {canManage && (
                                            <button
                                                type="button"
                                                onClick={() => confirmDelete(`/ppdb/visits/${row.id}`, 'Hapus laporan kunjungan ini?')}
                                                className="text-xs font-medium text-rose-600 hover:underline"
                                            >
                                                Hapus
                                            </button>
                                        )}
                                    </div>
                                ),
                            },
                        ]}
                        rows={visits}
                        empty={<p className="px-5 py-10 text-center text-sm text-slate-500">Belum ada kunjungan yang tercatat.</p>}
                    />
                </Card>
            </div>

            {checkingIn && (
                <VisitModal
                    targets={targets}
                    target={checkingIn}
                    methods={methods}
                    radius={radius}
                    today={today}
                    onClose={() => setCheckingIn(null)}
                />
            )}
        </AppLayout>
    );
}

export function VisitModal({ targets, target, methods, radius, today, onClose }) {
    const [locating, setLocating] = useState(false);
    const [locationError, setLocationError] = useState(null);

    const { data, setData, post, processing, errors } = useForm({
        target_school_id: target?.id ?? '',
        outcome: 'visited',
        visit_date: today,
        method: 'brochure',
        brochure_count: 0,
        audience_count: 0,
        checkin_latitude: '',
        checkin_longitude: '',
        accuracy_meters: '',
        notes: '',
        photo: null,
    });

    const selected = targets.find((row) => row.id === data.target_school_id) ?? target;

    const locate = () => {
        if (!navigator.geolocation) {
            setLocationError('Browser ini tidak mendukung fitur lokasi.');
            return;
        }

        setLocating(true);
        setLocationError(null);

        navigator.geolocation.getCurrentPosition(
            (position) => {
                setData((current) => ({
                    ...current,
                    checkin_latitude: position.coords.latitude.toFixed(6),
                    checkin_longitude: position.coords.longitude.toFixed(6),
                    accuracy_meters: Math.round(position.coords.accuracy ?? 0),
                }));
                setLocating(false);
            },
            () => {
                setLocationError('Lokasi tidak bisa dibaca. Izinkan akses lokasi, atau catat kunjungan sebagai “tidak tercapai”.');
                setLocating(false);
            },
            { enableHighAccuracy: true, timeout: 15000 },
        );
    };

    const submit = (event) => {
        event.preventDefault();
        post('/ppdb/visits', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title="Catat kunjungan"
            description={`Lakukan check-in dari sekolah. Kunjungan sah bila jaraknya dalam ${radius} m dari titik sekolah.`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="ppdb-visit-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        Simpan kunjungan
                    </button>
                </div>
            }
        >
            <form id="ppdb-visit-form" onSubmit={submit} className="space-y-4">
                <Field label="Sekolah sasaran" error={errors.target_school_id} required>
                    <Select value={data.target_school_id} onChange={(event) => setData('target_school_id', event.target.value)}>
                        {targets.map((row) => (
                            <option key={row.id} value={row.id}>{row.name}</option>
                        ))}
                    </Select>
                </Field>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Hasil kunjungan" error={errors.outcome} required>
                        <Select value={data.outcome} onChange={(event) => setData('outcome', event.target.value)}>
                            <option value="visited">Sekolah berhasil dikunjungi</option>
                            <option value="not_reached">Tidak sampai ke sekolah</option>
                        </Select>
                    </Field>
                    <Field label="Tanggal kunjungan" error={errors.visit_date} required>
                        <Input type="date" max={today} value={data.visit_date} onChange={(event) => setData('visit_date', event.target.value)} />
                    </Field>
                    <Field label="Cara kunjungan" error={errors.method}>
                        <Select value={data.method ?? ''} onChange={(event) => setData('method', event.target.value)}>
                            <option value="">Tidak disebutkan</option>
                            {methods.map((method) => (
                                <option key={method} value={method}>{METHOD_LABELS[method] ?? method}</option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Brosur yang dibagikan" error={errors.brochure_count}>
                        <Input type="number" min="0" value={data.brochure_count} onChange={(event) => setData('brochure_count', event.target.value)} />
                    </Field>
                    <Field label="Jumlah siswa yang ditemui" error={errors.audience_count}>
                        <Input type="number" min="0" value={data.audience_count} onChange={(event) => setData('audience_count', event.target.value)} />
                    </Field>
                    <Field label="Foto dokumentasi" error={errors.photo} hint="Opsional. Foto dikecilkan dulu di browser sebelum diunggah.">
                        <input
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            onChange={async (event) => {
                                const file = event.target.files?.[0] ?? null;
                                setData('photo', file ? await compressImage(file) : null);
                            }}
                            className="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200"
                        />
                    </Field>
                </div>

                {data.outcome === 'visited' && (
                    <div className="rounded-lg border border-slate-200 bg-slate-50 p-4">
                        <div className="flex flex-wrap items-center gap-2">
                            <button type="button" onClick={locate} disabled={locating} className="btn-secondary text-xs">
                                {locating ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Crosshair className="h-3.5 w-3.5" />}
                                Ambil titik GPS
                            </button>
                            {selected && !selected.has_coordinates && (
                                <span className="text-xs text-rose-600">Sekolah ini belum punya koordinat. Isi dulu di daftar sasaran.</span>
                            )}
                        </div>
                        {locationError && <p className="mt-2 text-xs text-rose-600">{locationError}</p>}
                        <div className="mt-3 grid gap-4 sm:grid-cols-3">
                            <Field label="Latitude" error={errors.checkin_latitude}>
                                <Input value={data.checkin_latitude} onChange={(event) => setData('checkin_latitude', event.target.value)} />
                            </Field>
                            <Field label="Longitude" error={errors.checkin_longitude}>
                                <Input value={data.checkin_longitude} onChange={(event) => setData('checkin_longitude', event.target.value)} />
                            </Field>
                            <Field label="Akurasi GPS (m)" error={errors.accuracy_meters} hint="Membantu admin memeriksa check-in di luar radius.">
                                <Input value={data.accuracy_meters} onChange={(event) => setData('accuracy_meters', event.target.value)} />
                            </Field>
                        </div>
                    </div>
                )}

                <Field label="Catatan" error={errors.notes} hint="Misalnya kontak guru BK, atau alasan sekolah tidak tercapai.">
                    <Textarea rows={3} value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
