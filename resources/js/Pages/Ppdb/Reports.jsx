import { Link, router } from '@inertiajs/react';
import { FileDown, FileText, Printer } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Bar, Badge, Card, CardHeader, DataTable, PageHeader, Select, StatCard } from '../../Components/ui';
import { formatDate, formatNumber } from '../../lib/format';

const STATE_TONE = { visited: 'emerald', out_of_range: 'amber', pending: 'slate' };
const STATE_LABEL = { visited: 'Sudah dikunjungi', out_of_range: 'Di luar radius', pending: 'Belum dikunjungi' };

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
        <AppLayout title="Laporan PPDB">
            <PageHeader
                title="Laporan monitoring PPDB"
                description={`Cakupan kunjungan dan asal pendaftar dari berkas yang diimpor. Radius kunjungan ${radius} m.`}
            >
                <Select value={filters.school_id ?? ''} onChange={(event) => changeFilter('school_id', event.target.value)} className="no-print w-full sm:w-48" aria-label="Sekolah PPDB">
                    <option value="">Semua sekolah</option>
                    {ppdbSchools.map((school) => (
                        <option key={school.id} value={school.id}>{school.name}</option>
                    ))}
                </Select>
                <Select value={filters.import_id ?? originImport?.id ?? ''} onChange={(event) => changeFilter('import_id', event.target.value)} className="no-print w-full sm:w-64" aria-label="Berkas pendaftar">
                    {imports.length === 0 && <option value="">Belum ada berkas</option>}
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
                    <Printer className="h-4 w-4" /> Cetak
                </button>
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <StatCard label="Sekolah sasaran" value={formatNumber(summary.targets)} hint={`${summary.pending} belum dikunjungi`} />
                <StatCard label="Sudah dikunjungi" value={`${summary.visited} (${summary.coverage}%)`} hint={`${summary.out_of_range} check-in di luar radius`} />
                <StatCard label="Brosur dibagikan" value={formatNumber(summary.brochures)} hint={`${formatNumber(summary.audience)} siswa ditemui`} />
                <StatCard label="Pendaftar di berkas" value={formatNumber(summary.applicants)} hint={originImport?.original_name ?? 'Belum ada berkas'} />
                <StatCard label="Dari sekolah yang dikunjungi" value={formatNumber(summary.applicants_from_visited)} hint={`${formatNumber(summary.applicants_from_unvisited)} dari sekolah lain`} />
                <StatCard
                    label="Konversi brosur"
                    value={summary.conversion !== null ? `${summary.conversion}%` : '—'}
                    hint={`Efektivitas kunjungan ${summary.effectiveness}%`}
                />
            </div>

            <div className="mb-4 grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Cakupan kunjungan" description="Check-in geotag terverifikasi per sekolah sasaran." />
                    <div className="max-h-80 space-y-4 overflow-y-auto p-5">
                        {schools.length === 0 && <p className="text-sm text-slate-500">Belum ada sekolah sasaran.</p>}
                        {schools.slice(0, 20).map((school) => (
                            <Bar
                                key={school.id}
                                label={`${school.name} · ${STATE_LABEL[school.state] ?? school.state}`}
                                value={school.verified_visits}
                                max={Math.max(1, school.visits || 1)}
                                suffix={` ${school.verified_visits}/${school.visits || 0} terverifikasi`}
                                tone={school.state === 'visited' ? 'bg-emerald-600' : 'bg-slate-300'}
                            />
                        ))}
                        <div className="border-t border-slate-100 pt-4">
                            <Bar label="Total sekolah dikunjungi" value={summary.visited} max={coverageMax} suffix={` / ${summary.targets}`} tone="bg-brand-600" />
                        </div>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Pendaftar per sekolah" description={`Sekolah asal terbanyak. ${formatNumber(summary.applicants_unmatched)} pendaftar belum cocok.`} />
                    <div className="max-h-80 space-y-4 overflow-y-auto p-5">
                        {topSchools.map((school) => (
                            <Bar key={school.id} label={`${school.name} · ${school.share}%`} value={school.applicants} max={maxApplicants} tone="bg-brand-600" />
                        ))}
                        {topSchools.length === 0 && <p className="text-sm text-slate-500">Belum ada baris pendaftar.</p>}
                    </div>
                </Card>
            </div>

            <Card className="mb-4 overflow-hidden">
                <CardHeader title="Asal pendaftar per sekolah sasaran" description="Pendaftar yang cocok dari berkas, dan bagian yang datang setelah kunjungan terverifikasi." />
                <DataTable
                    columns={[
                        {
                            key: 'name',
                            label: 'Sekolah',
                            render: (row) => (
                                <div>
                                    <p className="font-medium text-slate-800">{row.name}</p>
                                    <p className="mt-0.5 text-xs text-slate-500">{row.district ?? 'Kecamatan belum diisi'} · {row.npsn ? `NPSN ${row.npsn}` : 'Tanpa NPSN'}</p>
                                </div>
                            ),
                        },
                        {
                            key: 'state',
                            label: 'Kunjungan',
                            render: (row) => (
                                <div className="space-y-1">
                                    <Badge tone={STATE_TONE[row.state] ?? 'slate'}>{STATE_LABEL[row.state] ?? row.state}</Badge>
                                    {row.last_visit && <p className="text-xs text-slate-500">{formatDate(row.last_visit)}</p>}
                                </div>
                            ),
                        },
                        { key: 'officers', label: 'Petugas', render: (row) => (row.officers?.length ? row.officers.join(', ') : row.pic ?? '—'), hideOnMobile: true },
                        { key: 'brochures', label: 'Brosur', className: 'text-right tabular-nums', render: (row) => formatNumber(row.brochures) },
                        { key: 'applicants', label: 'Pendaftar', className: 'text-right tabular-nums', render: (row) => formatNumber(row.applicants) },
                        { key: 'conversion', label: 'Konversi', className: 'text-right tabular-nums', render: (row) => (row.conversion !== null ? `${row.conversion}%` : '—') },
                        { key: 'penetration', label: 'Cakupan', className: 'text-right tabular-nums', render: (row) => (row.penetration !== null ? `${row.penetration}%` : '—'), hideOnMobile: true },
                    ]}
                    rows={schools}
                    empty={<p className="px-5 py-10 text-center text-sm text-slate-500">Belum ada sekolah sasaran.</p>}
                />
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="overflow-hidden">
                    <CardHeader title="Kinerja petugas" description="Kunjungan terverifikasi dan sumbangan pendaftarnya." />
                    <DataTable
                        columns={[
                            { key: 'name', label: 'Petugas' },
                            { key: 'verified', label: 'Terverifikasi', className: 'text-right tabular-nums', render: (row) => formatNumber(row.verified) },
                            { key: 'out_of_range', label: 'Di luar radius', className: 'text-right tabular-nums', render: (row) => formatNumber(row.out_of_range), hideOnMobile: true },
                            { key: 'brochures', label: 'Brosur', className: 'text-right tabular-nums', render: (row) => formatNumber(row.brochures), hideOnMobile: true },
                            { key: 'applicants', label: 'Pendaftar', className: 'text-right tabular-nums', render: (row) => formatNumber(row.applicants) },
                            { key: 'conversion', label: 'Konversi', className: 'text-right tabular-nums', render: (row) => (row.conversion !== null ? `${row.conversion}%` : '—') },
                        ]}
                        rows={petugas}
                        empty={<p className="px-5 py-10 text-center text-sm text-slate-500">Belum ada kunjungan yang tercatat.</p>}
                    />
                </Card>

                <Card>
                    <CardHeader title="Baris yang perlu dipetakan" description="Pendaftar yang sekolah asalnya belum cocok dengan daftar sasaran." />
                    <div className="p-5">
                        {unmatchedNames.length === 0 && <p className="text-sm text-slate-500">Semua baris sudah cocok.</p>}
                        <ul className="space-y-2">
                            {unmatchedNames.map((name) => (
                                <li key={name} className="flex items-center justify-between gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                    <span className="truncate">{name}</span>
                                </li>
                            ))}
                        </ul>
                        <Link href="/ppdb/imports" className="mt-4 inline-block text-xs font-medium text-brand-700 hover:underline">
                            Perbaiki pemetaan
                        </Link>
                        <p className="mt-3 text-xs text-slate-400">Laporan dibuat {formatDate(generatedAt)}</p>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
