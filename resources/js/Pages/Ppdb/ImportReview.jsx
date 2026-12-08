import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, RefreshCw, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, Field, Input, PageHeader, Select, confirmDelete } from '../../Components/ui';
import { formatDateTime } from '../../lib/format';

const TYPES = {
    exact: { tone: 'emerald', label: 'Exact' },
    alias: { tone: 'emerald', label: 'Alias' },
    fuzzy: { tone: 'amber', label: 'Fuzzy' },
    manual: { tone: 'sky', label: 'Manual' },
    none: { tone: 'rose', label: 'Unmatched' },
};

export default function PpdbImportReview({ import: originImport, rows, schools, canManage }) {
    const [filter, setFilter] = useState('all');

    const visible = rows.filter((row) => {
        if (filter === 'unmatched') return !row.target_school_id;
        if (filter === 'matched') return Boolean(row.target_school_id);
        return true;
    });

    const unmatched = rows.filter((row) => !row.target_school_id).length;

    return (
        <AppLayout title="Review import">
            <PageHeader
                title={originImport.period_label}
                description={`${originImport.original_name} · ${originImport.format.toUpperCase()} · imported ${formatDateTime(originImport.parsed_at)}`}
            >
                <Link href="/ppdb/imports" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Imports
                </Link>
                {canManage && (
                    <button
                        type="button"
                        onClick={() => router.post(`/ppdb/imports/${originImport.id}/rematch`, {}, { preserveScroll: true })}
                        className="btn-primary"
                    >
                        <RefreshCw className="h-4 w-4" /> Re-match
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Rows read</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{originImport.total_rows}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Matched schools</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{originImport.match_rate}%</p>
                </Card>
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Needs mapping</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{unmatched}</p>
                </Card>
            </div>

            <Card className="overflow-hidden">
                <CardHeader
                    title="Parsed rows"
                    description="Map a row to a target school and correct the applicant count. Manual mapping is remembered as an alias for the next import."
                    action={
                        <div className="flex gap-1">
                            {['all', 'unmatched', 'matched'].map((option) => (
                                <button
                                    key={option}
                                    type="button"
                                    onClick={() => setFilter(option)}
                                    className={`rounded-lg px-2.5 py-1 text-xs font-semibold capitalize transition ${
                                        filter === option ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                    }`}
                                >
                                    {option}
                                </button>
                            ))}
                        </div>
                    }
                />

                <div className="divide-y divide-slate-100">
                    {visible.length === 0 && <p className="px-4 py-10 text-center text-sm text-slate-500">No rows in this filter.</p>}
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
        <form onSubmit={save} className="grid gap-3 px-4 py-3 sm:grid-cols-12 sm:items-end">
            <div className="sm:col-span-5">
                <p className="text-sm font-medium text-slate-800">{row.raw_name}</p>
                <p className="mt-1 flex items-center gap-2 text-[11px] text-slate-500">
                    <Badge tone={type.tone}>{type.label}</Badge>
                    {row.confidence !== null && <span>{row.confidence}% confidence</span>}
                    {row.page && <span>page {row.page}</span>}
                </p>
            </div>
            <Field label="Target school" error={errors.target_school_id} className="sm:col-span-4">
                <Select
                    value={data.target_school_id}
                    onChange={(event) => setData('target_school_id', event.target.value)}
                    disabled={!canManage}
                >
                    <option value="">— Not a target school —</option>
                    {schools.map((school) => (
                        <option key={school.id} value={school.id}>{school.name}</option>
                    ))}
                </Select>
            </Field>
            <Field label="Applicants" error={errors.applicant_count} className="sm:col-span-1">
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
                        <button type="submit" disabled={processing || !dirty} className="btn-primary text-xs">
                            {processing ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : null}
                            Save
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/ppdb/imports/${importId}/rows/${row.id}`, 'Remove this row from the import?')}
                            className="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                            title="Delete row"
                        >
                            <Trash2 className="h-3.5 w-3.5" />
                        </button>
                    </>
                )}
            </div>
        </form>
    );
}
