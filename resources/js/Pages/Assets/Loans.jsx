import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Boxes, Loader2, RotateCcw, Save, Search } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    Textarea,
} from '../../Components/ui';
import { cx, enumLabel, formatDateTime } from '../../lib/format';

const STATUS_TONES = {
    borrowed: 'sky',
    overdue: 'rose',
    returned: 'emerald',
    lost: 'slate',
};

export default function AssetsLoans({ loans, assets, employees, students, schools, filters, statuses, canManage, counts }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [returning, setReturning] = useState(null);

    const checkout = useForm({
        asset_id: '',
        borrower_type: 'employee',
        employee_id: '',
        student_id: '',
        quantity: 1,
        borrowed_at: new Date().toISOString().slice(0, 10),
        due_at: '',
        notes: '',
    });

    const submitCheckout = (event) => {
        event.preventDefault();
        checkout.post('/assets/loans', { preserveScroll: true, onSuccess: () => checkout.reset('quantity', 'notes', 'due_at') });
    };

    const submitReturn = (event) => {
        event.preventDefault();
        const form = new FormData(event.target);
        router.post(`/assets/loans/${returning.id}/return`, {
            condition: form.get('condition'),
            notes: form.get('notes'),
        }, { preserveScroll: true, onSuccess: () => setReturning(null) });
    };

    const columns = [
        {
            key: 'asset',
            label: 'Aset',
            render: (loan) => (
                <div>
                    <p className="font-medium text-slate-800">{loan.asset}</p>
                    <p className="text-[11px] text-slate-500">{loan.asset_code}</p>
                </div>
            ),
        },
        { key: 'borrower', label: 'Peminjam', render: (loan) => <span className="text-sm text-slate-700">{loan.borrower}</span> },
        { key: 'quantity', label: 'Jumlah', render: (loan) => <span className="tabular-nums">{loan.quantity} {loan.unit}</span> },
        { key: 'borrowed_at', label: 'Dipinjam', render: (loan) => <span className="text-xs text-slate-600">{formatDateTime(loan.borrowed_at)}</span> },
        { key: 'due_at', label: 'Jatuh tempo', render: (loan) => <span className="text-xs text-slate-600">{loan.due_at ? formatDateTime(loan.due_at) : '—'}</span> },
        { key: 'status', label: 'Status', render: (loan) => <Badge tone={STATUS_TONES[loan.status] ?? 'slate'}>{enumLabel(loan.status)}</Badge> },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (loan) => (
                loan.status === 'borrowed' || loan.status === 'overdue' ? (
                    <button type="button" onClick={() => setReturning(loan)} className="btn-secondary h-8 text-xs">
                        <RotateCcw className="h-3.5 w-3.5" /> Kembalikan
                    </button>
                ) : (
                    <span className="text-[11px] text-slate-400">{loan.returned_at ? `Dikembalikan ${loan.returned_at}` : '—'}</span>
                )
            ),
        },
    ];

    const borrowers = checkout.data.borrower_type === 'employee' ? employees : students;

    return (
        <AppLayout title="Peminjaman aset">
            <PageHeader
                title="Peminjaman aset"
                description="Catat peminjaman dan pengembalian aset sekolah. Stok tersedia dihitung otomatis."
            >
                <a href="/assets" className="btn-secondary no-print">
                    <ArrowLeft className="h-4 w-4" /> Aset
                </a>
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Total catatan" value={counts.total} />
                <Tile label="Sedang dipinjam" value={counts.active} tone="sky" />
                <Tile label="Terlambat" value={counts.overdue} tone="rose" />
                <Tile label="Dikembalikan" value={counts.returned} tone="emerald" />
            </div>

            {canManage && (
                <Card className="mb-4">
                    <CardHeader title="Pinjamkan aset" description="Pilih aset dengan stok tersedia dan peminjam." />
                    <form onSubmit={submitCheckout} className="grid gap-3 px-4 py-4 sm:grid-cols-2 sm:px-5 lg:grid-cols-3">
                        <Field label="Aset" required error={checkout.errors.asset_id}>
                            <Select value={checkout.data.asset_id} onChange={(e) => checkout.setData('asset_id', e.target.value)}>
                                <option value="">Pilih aset…</option>
                                {assets.map((asset) => (
                                    <option key={asset.id} value={asset.id}>
                                        {asset.name} ({asset.asset_code}) · tersedia {asset.available} {asset.unit}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Tipe peminjam" required>
                            <Select value={checkout.data.borrower_type} onChange={(e) => checkout.setData('borrower_type', e.target.value)}>
                                <option value="employee">Karyawan</option>
                                <option value="student">Siswa</option>
                            </Select>
                        </Field>
                        <Field label={checkout.data.borrower_type === 'employee' ? 'Karyawan' : 'Siswa'} required error={checkout.data.borrower_type === 'employee' ? checkout.errors.employee_id : checkout.errors.student_id}>
                            <Select
                                value={checkout.data.borrower_type === 'employee' ? checkout.data.employee_id : checkout.data.student_id}
                                onChange={(e) => checkout.setData(checkout.data.borrower_type === 'employee' ? 'employee_id' : 'student_id', e.target.value)}
                            >
                                <option value="">Pilih…</option>
                                {borrowers.map((b) => (
                                    <option key={b.id} value={b.id}>{b.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Jumlah" required error={checkout.errors.quantity}>
                            <Input type="number" min="1" value={checkout.data.quantity} onChange={(e) => checkout.setData('quantity', e.target.value)} />
                        </Field>
                        <Field label="Tanggal pinjam" required error={checkout.errors.borrowed_at}>
                            <Input type="date" value={checkout.data.borrowed_at} onChange={(e) => checkout.setData('borrowed_at', e.target.value)} />
                        </Field>
                        <Field label="Jatuh tempo" error={checkout.errors.due_at}>
                            <Input type="date" value={checkout.data.due_at} onChange={(e) => checkout.setData('due_at', e.target.value)} />
                        </Field>
                        <div className="sm:col-span-2 lg:col-span-3">
                            <Field label="Catatan" error={checkout.errors.notes}>
                                <Textarea rows={2} value={checkout.data.notes} onChange={(e) => checkout.setData('notes', e.target.value)} />
                            </Field>
                        </div>
                        <div className="sm:col-span-2 lg:col-span-3 flex justify-end">
                            <button type="submit" disabled={checkout.processing} className="btn-primary">
                                {checkout.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                                Pinjamkan
                            </button>
                        </div>
                    </form>
                </Card>
            )}

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
                    <form
                        className="flex flex-1 gap-2 sm:max-w-sm"
                        onSubmit={(event) => {
                            event.preventDefault();
                            router.get('/assets/loans', { ...filters, search }, { preserveState: true, preserveScroll: true, replace: true });
                        }}
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari aset atau peminjam…" className="pl-9" />
                        </div>
                        <button type="submit" className="btn-secondary">Cari</button>
                    </form>
                    <Select
                        value={filters.status ?? ''}
                        onChange={(e) => router.get('/assets/loans', { ...filters, search, status: e.target.value }, { preserveState: true, preserveScroll: true, replace: true })}
                    >
                        <option value="">Semua status</option>
                        {statuses.map((s) => <option key={s} value={s}>{enumLabel(s)}</option>)}
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    rows={loans.data}
                    empty={<EmptyState icon={Boxes} title="Belum ada peminjaman" description="Catatan peminjaman aset akan muncul di sini." />}
                />
                <Pagination paginator={loans} />
            </Card>

            {returning && (
                <Modal open onClose={() => setReturning(null)} title="Kembalikan aset" description={`${returning.asset} · ${returning.borrower}`}>
                    <form onSubmit={submitReturn} className="space-y-3">
                        <Field label="Kondisi saat kembali">
                            <Select name="condition" defaultValue={returning.condition_out ?? 'good'}>
                                <option value="good">Baik</option>
                                <option value="minor_damage">Rusak ringan</option>
                                <option value="major_damage">Rusak berat</option>
                                <option value="broken">Rusak</option>
                            </Select>
                        </Field>
                        <Field label="Catatan">
                            <Textarea name="notes" rows={2} defaultValue={returning.notes ?? ''} />
                        </Field>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setReturning(null)} className="btn-secondary">Batal</button>
                            <button type="submit" className="btn-primary">
                                <Save className="h-4 w-4" /> Kembalikan
                            </button>
                        </div>
                    </form>
                </Modal>
            )}
        </AppLayout>
    );
}

function Tile({ label, value, tone = 'slate' }) {
    const tones = { slate: 'text-slate-900', sky: 'text-sky-700', rose: 'text-rose-700', emerald: 'text-emerald-700' };
    return (
        <div className="card p-3.5">
            <p className={cx('text-lg font-bold leading-tight tabular-nums', tones[tone])}>{value}</p>
            <p className="text-[11px] text-slate-500">{label}</p>
        </div>
    );
}
