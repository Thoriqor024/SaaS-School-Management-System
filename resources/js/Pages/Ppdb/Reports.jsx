import { Link, router } from '@inertiajs/react';
import { FileDown, FileText, Printer } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Bar, Badge, Card, CardHeader, DataTable, PageHeader, Select } from '../../Components/ui';
import { formatDate, formatNumber, titleCase } from '../../lib/format';

const STATE_TONE = { visited: 'emerald', out_of_range: 'amber', pending: 'slate' };

export default function PpdbReports({ summary, schools, petugas, topSchools, unmatchedNames, import: originImport, imports, ppdbSchools, filters, generatedAt, radius }) {
    const maxApplicants = Math.max(1, ...schools.map((school) => school.applicants));
    const coverageMax = Math.max(1, summary.targets);

    const changeFilter = (key, value) => {
        router.get('/ppdb/reports', { ...filters, [key]: value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const query = new URLSearchParams();
    if (filters.school_id) query.set('school_id', filters.school_id);
    if (filters.import_id) query.set('import_id', filters.import_id);
    const suffix = query.toString() ? `&${query.toString()}` : '';

    return (
        <AppLayout title="PPDB report">
            <PageHeader
                title="PPDB monitoring report"
                description={`Visit coverage and applicant return rate from the imported soft file. Visit radius ${radius} m.`}
            >
                <Select value={filters.school_id ?? ''} onChange={(event) => changeFilter('school_id', event.target.value)} className="no-print w-full sm:w-48">
                    <option value="">All schools</option>
                    {ppdbSchools.map((school) => (
                        <option key={school.id} value={school.id}>{school.name}</option>
                    ))}
                </Select>
                <Select value={filters.import_id ?? originImport?.id ?? ''} onChange={(event) => changeFilter('import_id', event.target.value)} className="no-print w-full sm:w-64">
                    {imports.length === 0 && <option value="">No file</option>}
                    {imports.map((file) => (
                        <option key={file.id} value={file.id}>{file.period_label} · {file.original_name}</option>
                    ))}
                </Select>
                <a href={`/ppdb/reports/export?format=csv${suffix}`} className="btn-secondary no-print">
                    <FileDown className="h-4 w-4" /> CSV
                </a>
                <a href={`/ppdb/reports/export?format=pdf${suffix}`} className="btn-secondary no-print">
                    <FileText className="h-4 w-4" /> PDF
                </a>
                <button type="button" onClick={() => window.print()} className="btn-secondary no-print">
                    <Printer className="h-4 w-4" /> Print
                </button>
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <Metric label="Target schools" value={formatNumber(summary.targets)} hint={`${summary.pending} pending`} />
                <Metric label="Visited" value={`${summary.visited} (${summary.coverage}%)`} hint={`${summary.out_of_range} out-of-radius`} />
                <Metric label="Brochures distributed" value={formatNumber(summary.brochures)} hint={`${formatNumber(summary.audience)} students addressed`} />
                <Metric label="Applicants in file" value={formatNumber(summary.applicants)} hint={originImport?.original_name ?? 'No file'} />
                <Metric label="From visited schools" value={formatNumber(summary.applicants_from_visited)} hint={`${formatNumber(summary.applicants_from_unvisited)} other`} />
                <Metric
                    label="Brochure conversion"
                    value={summary.conversion !== null ? `${summary.conversion}%` : '—'}
                    hint={`Visit effectiveness ${summary.effectiveness}%`}
                />
            </div>

            <div className="mb-4 grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Visit coverage" description="Verified geotag check-ins per target school." />
                    <div className="max-h-80 space-y-3 overflow-y-auto p-4">
                        {schools.length === 0 && <p className="text-sm text-slate-500">No target schools.</p>}
                        {schools.slice(0, 20).map((school) => (
                            <Bar
                                key={school.id}
                                label={`${school.name} · ${titleCase(school.state)}`}
                                value={school.verified_visits}
                                max={Math.max(1, school.visits || 1)}
                                suffix={` ${school.verified_visits}/${school.visits || 0} verified`}
                                tone={school.state === 'visited' ? 'bg-emerald-500' : 'bg-slate-300'}
                            />
                        ))}
                        <div className="pt-2">
                            <Bar label="Schools visited overall" value={summary.visited} max={coverageMax} suffix={` / ${summary.targets}`} tone="bg-brand-500" />
                        </div>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Applicants per school" description={`Top feeder schools. ${formatNumber(summary.applicants_unmatched)} applicants unmatched.`} />
                    <div className="max-h-80 space-y-3 overflow-y-auto p-4">
                        {topSchools.map((school) => (
                            <Bar key={school.id} label={`${school.name} · ${school.share}%`} value={school.applicants} max={maxApplicants} />
                        ))}
                        {topSchools.length === 0 && <p className="text-sm text-slate-500">No applicant rows yet.</p>}
                    </div>
                </Card>
            </div>

            <Card className="mb-4 overflow-hidden">
                <CardHeader title="Return rate per target school" description="Applicants matched from the imported file, and the share that comes from a verified visit." />
                <DataTable
                    columns={[
                        {
                            key: 'name',
                            label: 'School',
                            render: (row) => (
                                <div>
                                    <p className="font-medium text-slate-800">{row.name}</p>
                                    <p className="text-[11px] text-slate-500">{row.district ?? '—'} · {row.npsn ? `NPSN ${row.npsn}` : 'No NPSN'}</p>
                                </div>
                            ),
                        },
                        {
                            key: 'state',
                            label: 'Visit',
                            render: (row) => (
                                <div className="space-y-1">
                                    <Badge tone={STATE_TONE[row.state] ?? 'slate'}>{titleCase(row.state)}</Badge>
                                    {row.last_visit && <p className="text-[11px] text-slate-500">{formatDate(row.last_visit)}</p>}
                                </div>
                            ),
                        },
                        { key: 'officers', label: 'Officer', render: (row) => (row.officers?.length ? row.officers.join(', ') : row.pic ?? '—'), hideOnMobile: true },
                        { key: 'brochures', label: 'Brochures', render: (row) => formatNumber(row.brochures) },
                        { key: 'applicants', label: 'Applicants', render: (row) => formatNumber(row.applicants) },
                        { key: 'conversion', label: 'Conversion', render: (row) => (row.conversion !== null ? `${row.conversion}%` : '—') },
                        { key: 'penetration', label: 'Coverage', render: (row) => (row.penetration !== null ? `${row.penetration}%` : '—'), hideOnMobile: true },
                    ]}
                    rows={schools}
                    empty={<p className="px-4 py-8 text-center text-sm text-slate-500">No target schools yet.</p>}
                />
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="overflow-hidden">
                    <CardHeader title="Officer performance" description="Verified visits and their applicant contribution." />
                    <DataTable
                        columns={[
                            { key: 'name', label: 'Officer' },
                            { key: 'verified', label: 'Verified', render: (row) => formatNumber(row.verified) },
                            { key: 'out_of_range', label: 'Out of radius', render: (row) => formatNumber(row.out_of_range), hideOnMobile: true },
                            { key: 'brochures', label: 'Brochures', render: (row) => formatNumber(row.brochures), hideOnMobile: true },
                            { key: 'applicants', label: 'Applicants', render: (row) => formatNumber(row.applicants) },
                            { key: 'conversion', label: 'Conversion', render: (row) => (row.conversion !== null ? `${row.conversion}%` : '—') },
                        ]}
                        rows={petugas}
                        empty={<p className="px-4 py-8 text-center text-sm text-slate-500">No visits recorded.</p>}
                    />
                </Card>

                <Card>
                    <CardHeader title="Rows that need mapping" description="Applicants whose origin school could not be matched to the target list." />
                    <div className="p-4">
                        {unmatchedNames.length === 0 && <p className="text-sm text-slate-500">Every row is matched.</p>}
                        <ul className="space-y-2">
                            {unmatchedNames.map((name) => (
                                <li key={name} className="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                    <span className="truncate">{name}</span>
                                </li>
                            ))}
                        </ul>
                        <Link href="/ppdb/imports" className="mt-3 inline-block text-xs font-semibold text-brand-700 hover:underline">
                            Fix mappings
                        </Link>
                        <p className="mt-3 text-[11px] text-slate-400">Report generated {formatDate(generatedAt)}</p>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}

function Metric({ label, value, hint }) {
    return (
        <div className="card p-4">
            <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{label}</p>
            <p className="mt-1 text-2xl font-bold tracking-tight text-slate-900">{value}</p>
            {hint && <p className="mt-1 truncate text-xs text-slate-500">{hint}</p>}
        </div>
    );
}
