import { Link, router } from '@inertiajs/react';
import { CalendarCheck, FileSpreadsheet, FileText, MapPin, Radar, Target, TrendingUp } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import PpdbMap from '../../Components/PpdbMap';
import { Bar, Badge, Card, CardHeader, DataTable, PageHeader, Select, StatCard } from '../../Components/ui';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format';

export default function PpdbDashboard({ summary, topSchools, petugas, recentVisits, unmatchedNames, import: originImport, imports, schools, ppdbSchools, filters, radius }) {
    const maxApplicants = Math.max(1, ...topSchools.map((school) => school.applicants));

    const changeFilter = (key, value) => {
        router.get('/ppdb', { ...filters, [key]: value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <AppLayout title="PPDB monitoring">
            <PageHeader
                title="PPDB spread & effectiveness"
                description={`Geotagged field visits matched against the applicant file. A visit counts only when the check-in is within ${radius} m of the school.`}
            >
                <Link href="/ppdb/targets" className="btn-secondary">
                    <Target className="h-4 w-4" /> Target schools
                </Link>
                <Link href="/ppdb/imports" className="btn-secondary">
                    <FileSpreadsheet className="h-4 w-4" /> Import data
                </Link>
                <Link href="/ppdb/reports" className="btn-primary">
                    <FileText className="h-4 w-4" /> Full report
                </Link>
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div className="card p-3">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">PPDB school</p>
                    <Select value={filters.school_id ?? ''} onChange={(event) => changeFilter('school_id', event.target.value)} className="mt-1.5">
                        <option value="">All schools</option>
                        {ppdbSchools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                </div>
                <div className="card p-3 sm:col-span-2">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Applicant file</p>
                    <Select value={filters.import_id ?? originImport?.id ?? ''} onChange={(event) => changeFilter('import_id', event.target.value)} className="mt-1.5">
                        {imports.length === 0 && <option value="">No file uploaded yet</option>}
                        {imports.map((file) => (
                            <option key={file.id} value={file.id}>
                                {file.period_label} · {file.original_name} ({file.matched_rows}/{file.total_rows} matched)
                            </option>
                        ))}
                    </Select>
                </div>
                <div className="card p-3">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Match quality</p>
                    <p className="mt-1.5 text-sm font-semibold text-slate-800">
                        {originImport ? `${originImport.match_rate}% rows matched` : '—'}
                    </p>
                    <p className="text-[11px] text-slate-500">
                        {originImport ? `${formatNumber(summary.applicants_unmatched)} applicants need mapping` : 'Upload the applicant PDF/CSV'}
                    </p>
                </div>
            </div>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <StatCard label="Target schools" value={formatNumber(summary.targets)} icon={Target} tone="indigo" hint={`${formatNumber(summary.pending)} not visited yet`} />
                <StatCard label="Visited" value={`${summary.visited} · ${summary.coverage}%`} icon={MapPin} tone="emerald" hint={`${formatNumber(summary.out_of_range)} out-of-radius visits`} />
                <StatCard label="Brochures distributed" value={formatNumber(summary.brochures)} icon={FileSpreadsheet} tone="amber" hint={`${formatNumber(summary.audience)} students addressed`} />
                <StatCard label="Applicants in file" value={formatNumber(summary.applicants)} icon={FileSpreadsheet} tone="sky" hint={originImport?.period_label ?? 'No file imported'} />
                <StatCard label="From visited schools" value={formatNumber(summary.applicants_from_visited)} icon={TrendingUp} tone="teal" hint={`${formatNumber(summary.applicants_from_unvisited)} from other schools`} />
                <StatCard
                    label="Brochure conversion"
                    value={summary.conversion !== null ? `${summary.conversion}%` : '—'}
                    icon={Radar}
                    tone="violet"
                    hint={`Visit effectiveness ${summary.effectiveness}%`}
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Applicants by feeder school" description="Top schools from the imported applicant file." />
                    <div className="space-y-3 p-4">
                        {topSchools.length === 0 && <p className="text-sm text-slate-500">No applicant rows imported yet.</p>}
                        {topSchools.map((school) => (
                            <div key={school.id}>
                                <Bar
                                    label={`${school.name}${school.district ? ` · ${school.district}` : ''}`}
                                    value={school.applicants}
                                    max={maxApplicants}
                                    suffix={` · ${school.share}%`}
                                    tone={school.state === 'visited' ? 'bg-emerald-500' : 'bg-slate-300'}
                                />
                            </div>
                        ))}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Visit coverage" description="Verified visits only count on the map and the report." />
                    <div className="space-y-3 p-4">
                        <Bar label="Schools visited" value={summary.visited} max={Math.max(1, summary.targets)} suffix={` / ${summary.targets}`} tone="bg-emerald-500" />
                        <Bar label="Visits verified" value={summary.verified_visits} max={Math.max(1, summary.visits)} suffix={` / ${summary.visits}`} tone="bg-brand-500" />
                        <div className="flex flex-wrap gap-2 pt-1">
                            <Badge tone="emerald">Visited {summary.visited}</Badge>
                            <Badge tone="slate">Pending {summary.pending}</Badge>
                            <Badge tone="amber">Out of radius {summary.out_of_range}</Badge>
                        </div>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Officer performance" description="Visits and their applicant contribution." />
                    <DataTable
                        columns={[
                            { key: 'name', label: 'Officer' },
                            { key: 'verified', label: 'Verified', className: 'text-right' },
                            {
                                key: 'applicants',
                                label: 'Applicants',
                                className: 'text-right',
                                render: (row) => formatNumber(row.applicants),
                            },
                        ]}
                        rows={petugas}
                        empty={<p className="px-4 py-6 text-sm text-slate-500">No visits recorded yet.</p>}
                    />
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader title="Recent check-ins" description="Newest geotagged visit reports." action={<Link href="/ppdb/visits" className="text-xs font-semibold text-brand-700 hover:underline">Open visits</Link>} />
                    <DataTable
                        columns={[
                            { key: 'school', label: 'School' },
                            { key: 'officer', label: 'Officer' },
                            { key: 'visit_date', label: 'Date', render: (row) => formatDate(row.visit_date) },
                            {
                                key: 'is_verified',
                                label: 'Geotag',
                                render: (row) => (
                                    <Badge tone={row.is_verified ? 'emerald' : 'amber'}>
                                        {row.outcome === 'not_reached' ? 'Not reached' : row.is_verified ? 'Verified' : `${formatNumber(row.distance_meters)} m`}
                                    </Badge>
                                ),
                            },
                        ]}
                        rows={recentVisits}
                        empty={<p className="px-4 py-6 text-sm text-slate-500">No visits recorded yet.</p>}
                    />
                </Card>

                <Card>
                    <CardHeader title="Mapping needed" description="Rows that did not match a target school." action={<Link href="/ppdb/imports" className="text-xs font-semibold text-brand-700 hover:underline">Review</Link>} />
                    <div className="p-4">
                        <p className="text-xs text-slate-500">
                            {originImport ? `${formatNumber(summary.applicants_unmatched)} applicants from ${formatNumber(originImport.total_rows - originImport.matched_rows)} rows are not linked yet.` : 'No applicant file uploaded.'}
                        </p>
                        <ul className="mt-2 space-y-1.5">
                            {unmatchedNames.map((name) => (
                                <li key={name} className="truncate rounded-lg bg-slate-50 px-2 py-1 text-xs text-slate-600">{name}</li>
                            ))}
                        </ul>
                        <p className="mt-3 text-[11px] text-slate-400">
                            Imported {originImport ? formatDateTime(originImport.parsed_at) : '—'}
                        </p>
                        <div className="mt-3 flex items-center gap-2 text-[11px] text-slate-500">
                            <CalendarCheck className="h-3.5 w-3.5" /> Radius {radius} m
                        </div>
                    </div>
                </Card>

                <Card className="lg:col-span-3">
                    <CardHeader title="Visit map" description="Feeder school locations, coloured by visit status. Red not visited, amber out-of-radius, green verified." />
                    <div className="p-3">
                        <PpdbMap points={schools} />
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
