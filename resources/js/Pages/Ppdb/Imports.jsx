import { Link, useForm } from '@inertiajs/react';
import { FileSpreadsheet, Loader2, Upload } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, DataTable, Field, Input, PageHeader, Select, confirmDelete } from '../../Components/ui';
import { formatDateTime, formatNumber } from '../../lib/format';

export default function PpdbImports({ imports, schools, canManage }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        school_id: schools[0]?.id ?? '',
        period_label: `PPDB ${new Date().getFullYear()}/${new Date().getFullYear() + 1}`,
        file: null,
    });

    const submit = (event) => {
        event.preventDefault();
        post('/ppdb/imports', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reset('file'),
        });
    };

    return (
        <AppLayout title="PPDB import data">
            <PageHeader
                title="Applicant origin data"
                description="Upload the applicant soft file (text PDF or CSV). The system extracts origin schools and matches them with the target school list."
            >
                <Link href="/ppdb/targets" className="btn-secondary">Target schools</Link>
                <Link href="/ppdb/reports" className="btn-primary">Report</Link>
            </PageHeader>

            {canManage && (
                <Card className="mb-4">
                    <CardHeader title="Upload applicant file" description="PDF must have a text layer; scanned PDFs cannot be read. CSV columns: Asal Sekolah, Jumlah (optional)." />
                    <form onSubmit={submit} className="grid gap-3 p-4 sm:grid-cols-3">
                        <Field label="PPDB school" error={errors.school_id} required>
                            <Select value={data.school_id} onChange={(event) => setData('school_id', event.target.value)}>
                                {schools.map((school) => (
                                    <option key={school.id} value={school.id}>{school.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Period" error={errors.period_label} required>
                            <Input value={data.period_label} onChange={(event) => setData('period_label', event.target.value)} />
                        </Field>
                        <Field label="File (PDF or CSV)" error={errors.file} required>
                            <input
                                type="file"
                                accept=".pdf,.csv,text/csv,application/pdf"
                                onChange={(event) => setData('file', event.target.files?.[0] ?? null)}
                                className="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200"
                            />
                        </Field>
                        <div className="sm:col-span-3">
                            <button type="submit" disabled={processing || !data.file} className="btn-primary">
                                {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Upload className="h-4 w-4" />}
                                Upload & match
                            </button>
                        </div>
                    </form>
                </Card>
            )}

            <Card className="overflow-hidden">
                <CardHeader title="Imported files" description="Open a file to map rows that did not match automatically." />
                <DataTable
                    columns={[
                        {
                            key: 'original_name',
                            label: 'File',
                            render: (row) => (
                                <div>
                                    <Link href={`/ppdb/imports/${row.id}`} className="font-medium text-brand-700 hover:underline">
                                        {row.period_label}
                                    </Link>
                                    <p className="text-[11px] text-slate-500">{row.original_name} · {row.format.toUpperCase()} · {row.school}</p>
                                </div>
                            ),
                        },
                        {
                            key: 'match_rate',
                            label: 'Matched',
                            render: (row) => (
                                <Badge tone={row.match_rate >= 90 ? 'emerald' : row.match_rate >= 60 ? 'amber' : 'rose'}>
                                    {row.matched_rows}/{row.total_rows} · {row.match_rate}%
                                </Badge>
                            ),
                        },
                        {
                            key: 'unmatched_rows',
                            label: 'Needs mapping',
                            render: (row) => (row.unmatched_rows > 0 ? <span className="text-rose-600">{formatNumber(row.unmatched_rows)} rows</span> : '—'),
                        },
                        { key: 'parsed_at', label: 'Imported', render: (row) => formatDateTime(row.parsed_at), hideOnMobile: true },
                        {
                            key: 'actions',
                            label: '',
                            render: (row) => (
                                <div className="flex justify-end gap-2">
                                    <Link href={`/ppdb/imports/${row.id}`} className="btn-secondary text-xs">Review</Link>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() => confirmDelete(`/ppdb/imports/${row.id}`, 'Delete this import and all its rows?')}
                                            className="text-xs font-semibold text-rose-600 hover:underline"
                                        >
                                            Delete
                                        </button>
                                    )}
                                </div>
                            ),
                        },
                    ]}
                    rows={imports}
                    empty={<p className="px-4 py-10 text-center text-sm text-slate-500">No applicant file uploaded yet.</p>}
                />
                <div className="border-t border-slate-100 p-4 text-[11px] text-slate-500">
                    <FileSpreadsheet className="mr-1 inline h-3.5 w-3.5" />
                    Only origin-school names are stored from the file; the uploaded document stays on private storage and is removed when you delete the import.
                </div>
            </Card>
        </AppLayout>
    );
}
