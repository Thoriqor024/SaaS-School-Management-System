import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowDownCircle,
    ArrowLeft,
    ArrowUpCircle,
    ClipboardCheck,
    FileDown,
    FileText,
    History,
    Loader2,
    Package,
    Scale,
} from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Select,
    Textarea,
} from '../../Components/ui';
import { enumLabel, formatDate, formatNumber, titleCase, todayISO } from '../../lib/format';

const MOVEMENT_TONES = { opening: 'slate', in: 'emerald', out: 'rose', opname: 'amber' };
const MOVEMENT_LABELS = { opening: 'Saldo awal', in: 'Stok masuk', out: 'Stok keluar', opname: 'Opname' };
const REASON_LABELS = { usage: 'Pemakaian', damaged: 'Rusak', expired: 'Kedaluwarsa', other: 'Lainnya' };

function qty(value) {
    if (value === null || value === undefined) return '—';
    return Number(value).toLocaleString('en-GB', { maximumFractionDigits: 2 });
}

export default function StockCard({ item, filters, summary, movements, canManage }) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [modal, setModal] = useState(null);

    const applyPeriod = (event) => {
        event.preventDefault();
        router.get(`/cafeteria/inventory/${item.id}/stock-card`, { from, to }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const columns = [
        {
            key: 'movement_date',
            label: 'Tanggal',
            render: (row) => <span className="text-xs tabular-nums text-slate-600">{formatDate(row.movement_date)}</span>,
        },
        {
            key: 'type',
            label: 'Jenis',
            render: (row) => <Badge tone={MOVEMENT_TONES[row.type] ?? 'slate'}>{MOVEMENT_LABELS[row.type] ?? titleCase(row.type)}</Badge>,
        },
        {
            key: 'details',
            label: 'Rincian',
            render: (row) => (
                <div className="min-w-0">
                    {row.reference && <p className="text-xs font-medium text-slate-700">{row.reference}</p>}
                    {row.reason && <p className="text-[11px] text-slate-500">{REASON_LABELS[row.reason] ?? titleCase(row.reason)}</p>}
                    {row.note && <p className="text-[11px] text-slate-500">{row.note}</p>}
                    {row.recorded_by && <p className="text-[11px] text-slate-400">oleh {row.recorded_by}</p>}
                    {!row.reference && !row.reason && !row.note && !row.recorded_by && <span className="text-xs text-slate-400">—</span>}
                </div>
            ),
        },
        {
            key: 'quantity_in',
            label: 'Masuk',
            headerClassName: 'text-right',
            className: 'text-right tabular-nums text-emerald-700',
            hideOnMobile: true,
            render: (row) => (row.quantity_in > 0 ? (row.type === 'opname' ? `+${qty(row.quantity_in)}` : qty(row.quantity_in)) : <span className="text-slate-300">—</span>),
        },
        {
            key: 'quantity_out',
            label: 'Keluar',
            headerClassName: 'text-right',
            className: 'text-right tabular-nums text-rose-700',
            hideOnMobile: true,
            render: (row) => (row.quantity_out > 0 ? (row.type === 'opname' ? `-${qty(row.quantity_out)}` : qty(row.quantity_out)) : <span className="text-slate-300">—</span>),
        },
        {
            key: 'balance_after',
            label: `Saldo (${item.unit})`,
            headerClassName: 'text-right',
            className: 'text-right font-semibold tabular-nums text-slate-800',
            render: (row) => qty(row.balance_after),
        },
    ];

    return (
        <AppLayout title="Kartu stok">
            <PageHeader
                title={item.name}
                description={`${enumLabel(item.category)} · ${item.branch ?? 'Semua cabang'} · Stok saat ini ${qty(item.quantity)} ${item.unit} (min ${qty(item.min_quantity)})`}
            >
                <Link href="/cafeteria/inventory" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
                <a href={`/cafeteria/inventory/${item.id}/stock-card/export?format=csv&from=${filters.from}&to=${filters.to}`} className="btn-secondary">
                    <FileDown className="h-4 w-4" /> CSV
                </a>
                <a href={`/cafeteria/inventory/${item.id}/stock-card/export?format=pdf&from=${filters.from}&to=${filters.to}`} className="btn-secondary">
                    <FileText className="h-4 w-4" /> PDF
                </a>
                {canManage && (
                    <>
                        <button type="button" onClick={() => setModal('out')} className="btn-secondary">
                            <ArrowUpCircle className="h-4 w-4" /> Stok keluar
                        </button>
                        <button type="button" onClick={() => setModal('opname')} className="btn-primary">
                            <ClipboardCheck className="h-4 w-4" /> Opname
                        </button>
                    </>
                )}
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <SummaryTile label="Stok Awal" value={qty(summary.opening)} unit={item.unit} icon={Package} tone="slate" hint="Saldo sebelum periode ini" />
                <SummaryTile label="Stok masuk" value={qty(summary.stock_in)} unit={item.unit} icon={ArrowDownCircle} tone="emerald" hint="Saldo awal + diterima" />
                <SummaryTile label="Stok keluar" value={qty(summary.stock_out)} unit={item.unit} icon={ArrowUpCircle} tone="rose" hint="Pemakaian, rusak, kedaluwarsa" />
                <SummaryTile
                    label="Stok akhir (opname)"
                    value={summary.end_stock === null ? '—' : qty(summary.end_stock)}
                    unit={summary.end_stock === null ? '' : item.unit}
                    icon={ClipboardCheck}
                    tone="amber"
                    hint={summary.end_stock === null ? 'Tidak ada opname pada periode ini' : `Stok sistem ${qty(summary.system_stock)}`}
                />
                <SummaryTile
                    label="Selisih"
                    value={summary.variance === null ? '—' : `${summary.variance > 0 ? '+' : ''}${qty(summary.variance)}`}
                    unit={summary.variance === null ? '' : item.unit}
                    icon={Scale}
                    tone={summary.variance === null ? 'slate' : summary.variance < 0 ? 'rose' : summary.variance > 0 ? 'emerald' : 'slate'}
                    hint="Opname dikurangi stok sistem"
                />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-end sm:justify-between">
                    <div className="flex items-center gap-2 text-sm font-semibold text-slate-800">
                        <History className="h-4 w-4 text-slate-400" /> Mutasi stok
                    </div>
                    <form onSubmit={applyPeriod} className="flex flex-wrap items-end gap-2">
                        <Field label="Dari">
                            <Input type="date" value={from} onChange={(event) => setFrom(event.target.value)} />
                        </Field>
                        <Field label="Sampai">
                            <Input type="date" value={to} onChange={(event) => setTo(event.target.value)} />
                        </Field>
                        <button type="submit" className="btn-secondary">
                            Terapkan
                        </button>
                    </form>
                </div>

                <DataTable
                    columns={columns}
                    rows={movements}
                    empty={<EmptyState icon={History} title="Tidak ada mutasi pada periode ini" description="Ubah rentang tanggal atau catat stok masuk, stok keluar, atau opname." />}
                />
            </Card>

            {modal === 'out' && <StockOutModal item={item} onClose={() => setModal(null)} />}
            {modal === 'opname' && <OpnameModal item={item} onClose={() => setModal(null)} />}
        </AppLayout>
    );
}

function SummaryTile({ label, value, unit, icon: Icon, tone = 'slate', hint }) {
    const tones = {
        slate: 'bg-slate-100 text-slate-600',
        emerald: 'bg-emerald-50 text-emerald-600',
        rose: 'bg-rose-50 text-rose-600',
        amber: 'bg-amber-50 text-amber-600',
    };

    return (
        <div className="card p-3.5">
            <div className="flex items-center gap-2">
                <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-lg ${tones[tone]}`}>
                    <Icon className="h-4 w-4" />
                </span>
                <p className="text-[11px] font-medium leading-tight text-slate-500">{label}</p>
            </div>
            <p className="mt-2 text-lg font-bold tabular-nums leading-tight text-slate-900">
                {value} {unit && <span className="text-xs font-medium text-slate-500">{unit}</span>}
            </p>
            {hint && <p className="mt-0.5 text-[11px] text-slate-400">{hint}</p>}
        </div>
    );
}

function StockOutModal({ item, onClose }) {
    const { data, setData, post, processing, errors } = useForm({
        quantity: '',
        reason: 'usage',
        movement_date: todayISO(),
        reference: '',
        note: '',
    });

    const submit = (event) => {
        event.preventDefault();
        post(`/cafeteria/inventory/${item.id}/stock-out`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            size="max-w-lg"
            title={`Stok keluar · ${item.name}`}
            description={`Stok saat ini: ${qty(item.quantity)} ${item.unit}`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="stock-out-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <ArrowUpCircle className="h-4 w-4" />}
                        Catat stok keluar
                    </button>
                </div>
            }
        >
            <form id="stock-out-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label={`Jumlah (${item.unit})`} required error={errors.quantity}>
                    <Input type="number" step="0.01" min="0.01" max={item.quantity} value={data.quantity} onChange={(e) => setData('quantity', e.target.value)} required />
                </Field>
                <Field label="Alasan" required error={errors.reason}>
                    <Select value={data.reason} onChange={(e) => setData('reason', e.target.value)}>
                        <option value="usage">Pemakaian</option>
                        <option value="damaged">Rusak</option>
                        <option value="expired">Kedaluwarsa</option>
                        <option value="other">Lainnya</option>
                    </Select>
                </Field>
                <Field label="Tanggal" error={errors.movement_date}>
                    <Input type="date" value={data.movement_date} onChange={(e) => setData('movement_date', e.target.value)} />
                </Field>
                <Field label="Referensi" error={errors.reference}>
                    <Input value={data.reference} onChange={(e) => setData('reference', e.target.value)} placeholder="No. nota / permintaan" />
                </Field>
                <Field label="Catatan" error={errors.note} className="sm:col-span-2">
                    <Textarea value={data.note} onChange={(e) => setData('note', e.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}

function OpnameModal({ item, onClose }) {
    const { data, setData, post, processing, errors } = useForm({
        counted_quantity: item.quantity,
        movement_date: todayISO(),
        reference: '',
        note: '',
    });

    const variance = Number(data.counted_quantity || 0) - Number(item.quantity || 0);

    const submit = (event) => {
        event.preventDefault();
        post(`/cafeteria/inventory/${item.id}/opname`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            size="max-w-lg"
            title={`Opname · ${item.name}`}
            description={`Stok sistem: ${qty(item.quantity)} ${item.unit}`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="opname-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <ClipboardCheck className="h-4 w-4" />}
                        Simpan opname
                    </button>
                </div>
            }
        >
            <form id="opname-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label={`Jumlah hasil hitung (${item.unit})`} required error={errors.counted_quantity} hint="Stok fisik yang ditemukan di dapur.">
                    <Input type="number" step="0.01" min="0" value={data.counted_quantity} onChange={(e) => setData('counted_quantity', e.target.value)} required />
                </Field>
                <Field label="Tanggal" error={errors.movement_date}>
                    <Input type="date" value={data.movement_date} onChange={(e) => setData('movement_date', e.target.value)} />
                </Field>
                <Field label="Reference" error={errors.reference}>
                    <Input value={data.reference} onChange={(e) => setData('reference', e.target.value)} placeholder="Berita acara no." />
                </Field>
                <Field label="Catatan" error={errors.note} className="sm:col-span-2">
                    <Textarea value={data.note} onChange={(e) => setData('note', e.target.value)} />
                </Field>
                <div className={`sm:col-span-2 rounded-lg px-4 py-3 text-sm ${variance < 0 ? 'bg-rose-50 text-rose-800' : variance > 0 ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-50 text-slate-600'}`}>
                    Selisih: <span className="font-semibold tabular-nums">{variance > 0 ? '+' : ''}{qty(variance)} {item.unit}</span>
                </div>
            </form>
        </Modal>
    );
}
