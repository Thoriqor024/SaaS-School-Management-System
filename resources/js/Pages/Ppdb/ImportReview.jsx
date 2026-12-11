import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, Field, Input, PageHeader, Select, StatCard, confirmDelete } from '../../Components/ui';
import { formatDateTime, formatNumber } from '../../lib/format';

const TYPES = {
    exact: { tone: 'emerald', label: 'Sama persis' },
    alias: { tone: 'emerald', label: 'Alias' },
    fuzzy: { tone: 'amber', label: 'Mirip' },
    manual: { tone: 'sky', label: 'Manual' },
    none: { tone: 'rose', label: 'Belum cocok' },
};

const FILTERS = [
    { key: 'all', label: 'Semua' },
    { key: 'unmatched', label: 'Belum cocok' },
    { key: 'matched', label: 'Sudah cocok' },
];

export default function PpdbImportReview({ import: originImport, rows, schools, canManage }) {
    const [filter, setFilter] = useState('all');

    const visible = rows.filter((row) => {
        if (filter === 'unmatched') return !row.target_school_id;
        if (filter === 'matched') return Boolean(row.target_school_id);
        return true;
    });

    const unmatched = rows.filter((row) => !row.target_school_id).length;

    return (
        <AppLayout title="Periksa impor">
            <PageHeader
                title={originImport.period_label}
                description={`${originImport.original_name} · ${originImport.format.toUpperCase()} · diimpor ${formatDateTime(originImport.parsed_at)}`}
            >
                <Link href="/ppdb/imports" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Daftar impor
                </Link>
                {canManage && (
                    <button
                        type="button"
                        onClick={() => router.post(`/ppdb/imports/${originImport.id}/rematch`, {}, { preserveScroll: true })}
                        className="btn-primary"
                    >
                        <RefreshCw className="h-4 w-4" /> Cocokkan ulang
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <StatCard label="Baris terbaca" value={formatNumber(originImport.total_rows)} />
                <StatCard label="Sekolah cocok" value={`${originImport.match_rate}%`} hint={`${formatNumber(originImport.matched_rows)} dari ${formatNumber(originImport.total_rows)} baris`} />
                <StatCard label="Perlu dipetakan" value={formatNumber(unmatched)} hint="Pilih sekolah sasaran untuk baris ini" />
            </div>

            <Card className="overflow-hidden">
                <CardHeader
                    title="Baris hasil baca"
                    description="Petakan baris ke sekolah sasaran dan perbaiki jumlah pendaftarnya. Pemetaan manual diingat sebagai alias untuk impor berikutnya."
                    action={
                        <div className="flex gap-1">
                            {FILTERS.map((option) => (
                                <button
                                    key={option.key}
                                    type="button"
                                    onClick={() => setFilter(option.key)}
                                    className={`rounded-md px-2.5 py-1 text-xs font-medium transition-colors ${
                                        filter === option.key ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100'
                                    }`}
                                >
                                    {option.label}
                                </button>
                            ))}
                        </div>
                    }
                />

                <div className="divide-y divide-slate-100">
                    {visible.length === 0 && (
                        <p className="px-5 py-10 text-center text-sm text-slate-500">Tidak ada baris pada filter ini.</p>
                    )}
                    {visible.map((row) => (
                        <RowEditor key={row.id} row={row} importId={originImport.id} schools={schools} canManage={canManage} />
                    ))}
                </div>
            </Card>
        </AppLayout>
    );
}

function RowEditor({ row, importId, schools, canManage }) {
    const { data, setData, patch, processing, errors } = useForm({
        target_school_id: row.target_school_id ?? '',
        applicant_count: row.applicant_count ?? 1,
    });

    const type = TYPES[row.match_type] ?? TYPES.none;
    const dirty = (data.target_school_id ?? '') !== (row.target_school_id ?? '') || Number(data.applicant_count) !== Number(row.applicant_count);

    const save = (event) => {
        event.preventDefault();
        patch(`/ppdb/imports/${importId}/rows/${row.id}`, { preserveScroll: true });
    };

    return (
        <form onSubmit={save} className="grid gap-4 px-5 py-4 sm:grid-cols-12 sm:items-end">
            <div className="sm:col-span-5">
                <p className="text-sm font-medium text-slate-800">{row.raw_name}</p>
                <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                    <Badge tone={type.tone}>{type.label}</Badge>
                    {row.confidence !== null && <span>keyakinan {row.confidence}%</span>}
                    {row.page && <span>halaman {row.page}</span>}
                </p>
            </div>
            <Field label="Sekolah sasaran" error={errors.target_school_id} className="sm:col-span-4">
                <Select
                    value={data.target_school_id}
                    onChange={(event) => setData('target_school_id', event.target.value)}
                    disabled={!canManage}
                >
                    <option value="">Bukan sekolah sasaran</option>
                    {schools.map((school) => (
                        <option key={school.id} value={school.id}>{school.name}</option>
                    ))}
                </Select>
            </Field>
            <Field label="Pendaftar" error={errors.applicant_count} className="sm:col-span-1">
                <Input
                    type="number"
                    min="1"
                    value={data.applicant_count}
                    onChange={(event) => setData('applicant_count', event.target.value)}
                    disabled={!canManage}
                />
            </Field>
            <div className="flex items-center justify-end gap-2 sm:col-span-2">
                {canManage && (
                    <>
                        <button type="submit" disabled={processing || !dirty} className="btn-primary btn-sm">
                            {processing ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : null}
                            Simpan
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/ppdb/imports/${importId}/rows/${row.id}`, 'Hapus baris ini dari impor?')}
                            className="rounded-md p-1.5 text-slate-400 transition-colors hover:bg-rose-50 hover:text-rose-600"
                            title="Hapus baris"
                            aria-label={`Hapus baris ${row.raw_name}`}
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </button>
                    </>
                )}
            </div>
        </form>
    );
}
