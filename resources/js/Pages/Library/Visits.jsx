import { router, useForm } from '@inertiajs/react';
import { BookOpen, FileDown, FileText, Loader2, Save, Search, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { enumLabel, formatDateTime } from '../../lib/format';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    DataTable,
    EmptyState,
    Field,
    Input,
    PageHeader,
    Pagination,
    Select,
    Textarea,
} from '../../Components/ui';

export default function LibraryVisits({ visits, filters, canManage, purposes, counts }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const form = useForm({
        member_code: '',
        purpose: purposes?.[0] ?? 'Baca di tempat',
        notes: '',
    });

    const submit = (event) => {
        event.preventDefault();
        form.post('/library/visits', { preserveScroll: true, onSuccess: () => form.reset('member_code', 'notes') });
    };

    const columns = [
        { key: 'visited_at', label: 'Waktu', render: (v) => <span className="text-xs text-slate-600">{formatDateTime(v.visited_at)}</span> },
        {
            key: 'name',
            label: 'Anggota',
            render: (v) => (
                <div>
                    <p className="font-medium text-slate-800">{v.name}</p>
                    <p className="text-[11px] text-slate-500">{v.member_code} · {enumLabel(v.member_type)}</p>
                </div>
            ),
        },
        { key: 'classroom', label: 'Kelas', render: (v) => <span className="text-xs text-slate-600">{v.classroom ?? '—'}</span> },
        { key: 'purpose', label: 'Tujuan', render: (v) => <Badge tone="sky">{v.purpose}</Badge> },
        { key: 'notes', label: 'Catatan', render: (v) => <span className="text-xs text-slate-500">{v.notes ?? '—'}</span> },
        { key: 'recorded_by', label: 'Dicatat oleh', render: (v) => <span className="text-xs text-slate-500">{v.recorded_by ?? '—'}</span> },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (v) => canManage ? (
                <button type="button" onClick={() => { if (confirm('Hapus catatan kunjungan ini?')) router.delete('/library/visits/' + v.id, { preserveScroll: true }); }} className="btn-secondary h-8 text-xs text-rose-600">
                    <Trash2 className="h-3.5 w-3.5" /> Hapus
                </button>
            ) : null,
        },
    ];

    return (
        <AppLayout title="Kunjungan perpustakaan">
            <PageHeader
                title="Kunjungan perpustakaan"
                description="Catat kunjungan anggota perpustakaan dan lihat rekapan bulanan."
            />

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Total kunjungan" value={counts.total} />
                <Tile label="Hari ini" value={counts.today} tone="sky" />
                <Tile label="Bulan ini" value={counts.this_month} tone="emerald" />
                <Tile label="Anggota unik (bulan)" value={counts.unique_members} tone="violet" />
            </div>

            <Card className="mb-4">
                <CardHeader title="Catat kunjungan" description="Masukkan kode anggota dan tujuan kegiatan. Waktu dicatat otomatis." />
                <form onSubmit={submit} className="grid gap-3 px-4 py-4 sm:grid-cols-2 sm:px-5 lg:grid-cols-3">
                    <Field label="Kode anggota" required error={form.errors.member_code}>
                        <Input value={form.data.member_code} onChange={(e) => form.setData('member_code', e.target.value)} placeholder="LIB-XXXXXX" />
                    </Field>
                    <Field label="Tujuan kegiatan" required>
                        <Select value={form.data.purpose} onChange={(e) => form.setData('purpose', e.target.value)}>
                            {purposes.map((p) => <option key={p} value={p}>{p}</option>)}
                        </Select>
                    </Field>
                    <div className="sm:col-span-2 lg:col-span-3">
                        <Field label="Catatan">
                            <Textarea rows={2} value={form.data.notes} onChange={(e) => form.setData('notes', e.target.value)} />
                        </Field>
                    </div>
                    <div className="sm:col-span-2 lg:col-span-3 flex justify-end">
                        <button type="submit" disabled={form.processing} className="btn-primary">
                            {form.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                            Catat kunjungan
                        </button>
                    </div>
                </form>
            </Card>

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
                    <form
                        className="flex flex-1 gap-2 sm:max-w-sm"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get('/library/visits', { ...filters, search }, { preserveState: true, preserveScroll: true, replace: true });
                        }}
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari anggota atau tujuan…" className="pl-9" />
                        </div>
                        <button type="submit" className="btn-secondary">Cari</button>
                    </form>
                    <Input
                        type="date"
                        value={filters.from ?? ''}
                        onChange={(e) => router.get('/library/visits', { ...filters, search, from: e.target.value }, { preserveState: true, preserveScroll: true, replace: true })}
                    />
                    <Input
                        type="date"
                        value={filters.to ?? ''}
                        onChange={(e) => router.get('/library/visits', { ...filters, search, to: e.target.value }, { preserveState: true, preserveScroll: true, replace: true })}
                    />
                    {canManage ? (
                        <>
                            <a href={`/library/visits/export?format=csv&from=${filters.from ?? ''}&to=${filters.to ?? ''}&search=${encodeURIComponent(search)}`} className="btn-secondary">
                                <FileDown className="h-4 w-4" /> CSV
                            </a>
                            <a href={`/library/visits/export?format=pdf&from=${filters.from ?? ''}&to=${filters.to ?? ''}&search=${encodeURIComponent(search)}`} className="btn-secondary">
                                <FileText className="h-4 w-4" /> PDF
                            </a>
                        </>
                    ) : null}
                </div>

                <DataTable
                    columns={columns}
                    rows={visits.data}
                    empty={<EmptyState icon={BookOpen} title="Belum ada kunjungan" description="Catatan kunjungan anggota akan muncul di sini." />}
                />
                <Pagination paginator={visits} />
            </Card>
        </AppLayout>
    );
}

function Tile({ label, value, tone = 'slate' }) {
    const tones = { slate: 'text-slate-900', sky: 'text-sky-700', emerald: 'text-emerald-700', violet: 'text-violet-700' };
    return (
        <div className="card p-3.5">
            <p className={`text-lg font-bold leading-tight tabular-nums ${tones[tone]}`}>{value}</p>
            <p className="text-[11px] text-slate-500">{label}</p>
        </div>
    );
}
