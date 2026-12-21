import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, Pencil, Plus, Trash2, Wrench } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    CardHeader,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Select,
    Textarea,
    confirmDelete,
} from '../../Components/ui';
import { enumLabel, formatCurrency, formatDate, formatNumber } from '../../lib/format';

export default function Maintenances({ asset, maintenances = [], types = [], canManage = false }) {
    const [editing, setEditing] = useState(null);
    const depreciation = asset.depreciation ?? {};
    const hasDepreciation = depreciation.book_value !== null && depreciation.book_value !== undefined;

    const columns = [
        { key: 'performed_at', label: 'Tanggal', render: (row) => <span className="text-xs text-slate-600">{formatDate(row.performed_at)}</span> },
        { key: 'type', label: 'Jenis', render: (row) => <Badge tone={row.type === 'corrective' ? 'amber' : row.type === 'inspection' ? 'sky' : 'emerald'}>{enumLabel(row.type)}</Badge> },
        { key: 'cost', label: 'Biaya', render: (row) => <span className="text-xs tabular-nums text-slate-700">{row.cost !== null ? formatCurrency(row.cost) : '—'}</span> },
        {
            key: 'vendor',
            label: 'Vendor / pelaksana',
            render: (row) => (
                <div>
                    <p className="text-xs text-slate-700">{row.vendor ?? '—'}</p>
                    {row.performed_by && <p className="text-[11px] text-slate-500">{row.performed_by}</p>}
                </div>
            ),
        },
        { key: 'notes', label: 'Catatan', render: (row) => <span className="text-xs text-slate-500">{row.notes ?? '—'}</span> },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (row) =>
                canManage ? (
                    <div className="flex items-center justify-end gap-1">
                        <button type="button" onClick={() => setEditing(row)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700" title="Ubah">
                            <Pencil className="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/assets/maintenances/${row.id}`, 'Hapus riwayat pemeliharaan ini?')}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                            title="Hapus"
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    </div>
                ) : null,
        },
    ];

    return (
        <AppLayout title="Pemeliharaan aset">
            <PageHeader title={`Pemeliharaan ${asset.name}`} description={`${asset.asset_code} · ${asset.school ?? '—'}`}>
                <Link href="/assets" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
                {canManage && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah perawatan
                    </button>
                )}
            </PageHeader>

            <Card className="mb-4">
                <CardHeader title="Penyusutan (garis lurus)" description="Nilai buku dihitung dari harga beli, tanggal beli, umur ekonomis, dan nilai sisa." />
                {hasDepreciation ? (
                    <div className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                        <SummaryTile label="Harga beli" value={formatCurrency(depreciation.purchase_price)} hint={asset.purchase_date ? `Dibeli ${formatDate(asset.purchase_date)}` : 'Tanggal beli belum diisi'} />
                        <SummaryTile label="Umur ekonomis" value={depreciation.useful_life_years ? `${depreciation.useful_life_years} tahun` : '—'} hint={depreciation.age_months !== null ? `Usia berjalan ${formatNumber(depreciation.age_months)} bulan` : 'Umur belum diisi'} />
                        <SummaryTile label="Penyusutan" value={depreciation.accumulated_depreciation !== null ? formatCurrency(depreciation.accumulated_depreciation) : '—'} hint={depreciation.monthly_depreciation !== null ? `${formatCurrency(depreciation.monthly_depreciation)} per bulan` : 'Belum dapat dihitung'} />
                        <SummaryTile label="Nilai buku" value={formatCurrency(depreciation.book_value)} hint={depreciation.salvage_value !== null ? `Nilai sisa ${formatCurrency(depreciation.salvage_value)}` : 'Tanpa nilai sisa'} tone="emerald" />
                    </div>
                ) : (
                    <p className="p-4 text-sm text-slate-500">
                        Isi harga beli, tanggal pembelian, dan umur ekonomis di halaman ubah aset untuk menghitung penyusutan.
                    </p>
                )}
            </Card>

            <Card className="overflow-hidden">
                <CardHeader title="Riwayat pemeliharaan" description={`${maintenances.length} catatan perawatan, inspeksi, dan perbaikan.`} />
                <DataTable
                    columns={columns}
                    rows={maintenances}
                    empty={<EmptyState icon={Wrench} title="Belum ada riwayat pemeliharaan" description="Catat servis, inspeksi, atau perbaikan aset di sini." />}
                />
            </Card>

            {editing && (
                <MaintenanceModal
                    assetId={asset.id}
                    record={editing === 'new' ? null : editing}
                    types={types}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function SummaryTile({ label, value, hint, tone = 'slate' }) {
    const tones = {
        slate: 'text-slate-900',
        emerald: 'text-emerald-700',
    };

    return (
        <div className="rounded-xl border border-slate-200 p-3.5">
            <p className="text-xs text-slate-500">{label}</p>
            <p className={`mt-1 text-lg font-semibold tabular-nums ${tones[tone] ?? tones.slate}`}>{value}</p>
            {hint && <p className="mt-0.5 text-[11px] text-slate-500">{hint}</p>}
        </div>
    );
}

function MaintenanceModal({ assetId, record, types, onClose }) {
    const isEdit = Boolean(record);
    const { data, setData, post, put, processing, errors } = useForm({
        type: record?.type ?? 'preventive',
        performed_at: record?.performed_at ?? '',
        cost: record?.cost ?? '',
        vendor: record?.vendor ?? '',
        performed_by: record?.performed_by ?? '',
        notes: record?.notes ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/assets/maintenances/${record.id}`, { onSuccess: onClose });
        else post(`/assets/${assetId}/maintenances`, { onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={isEdit ? 'Ubah riwayat pemeliharaan' : 'Tambah riwayat pemeliharaan'}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="maintenance-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        {isEdit ? 'Simpan perubahan' : 'Simpan'}
                    </button>
                </div>
            }
        >
            <form id="maintenance-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Jenis" required error={errors.type}>
                    <Select value={data.type} onChange={(event) => setData('type', event.target.value)}>
                        {types.map((type) => (
                            <option key={type} value={type}>{enumLabel(type)}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Tanggal" required error={errors.performed_at}>
                    <Input type="date" value={data.performed_at} onChange={(event) => setData('performed_at', event.target.value)} required />
                </Field>
                <Field label="Biaya (IDR)" error={errors.cost}>
                    <Input type="number" min="0" step="1000" value={data.cost} onChange={(event) => setData('cost', event.target.value)} />
                </Field>
                <Field label="Vendor" error={errors.vendor}>
                    <Input value={data.vendor} onChange={(event) => setData('vendor', event.target.value)} />
                </Field>
                <Field label="Pelaksana" error={errors.performed_by} className="sm:col-span-2">
                    <Input value={data.performed_by} onChange={(event) => setData('performed_by', event.target.value)} />
                </Field>
                <Field label="Catatan" error={errors.notes} className="sm:col-span-2">
                    <Textarea rows={2} value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
