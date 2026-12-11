import { Link, router } from '@inertiajs/react';
import { FileSpreadsheet, FileText, MapPin, Target } from 'lucide-react';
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
        <AppLayout title="Monitoring PPDB">
            <PageHeader
                title="Sebaran dan efektivitas PPDB"
                description={`Kunjungan lapangan ber-geotag dicocokkan dengan berkas pendaftar. Kunjungan dihitung bila check-in berada dalam ${radius} m dari sekolah.`}
            >
                <Link href="/ppdb/targets" className="btn-secondary">
                    <Target className="h-4 w-4" /> Sekolah sasaran
                </Link>
                <Link href="/ppdb/imports" className="btn-secondary">
                    <FileSpreadsheet className="h-4 w-4" /> Impor pendaftar
                </Link>
                <Link href="/ppdb/reports" className="btn-primary">
                    <FileText className="h-4 w-4" /> Laporan lengkap
                </Link>
            </PageHeader>

            <Card className="mb-4 grid gap-4 p-5 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <p className="text-xs font-medium text-slate-600">Sekolah PPDB</p>
                    <Select value={filters.school_id ?? ''} onChange={(event) => changeFilter('school_id', event.target.value)} className="mt-1.5" aria-label="Sekolah PPDB">
                        <option value="">Semua sekolah</option>
                        {ppdbSchools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                </div>
                <div className="sm:col-span-2">
                    <p className="text-xs font-medium text-slate-600">Berkas pendaftar</p>
                    <Select value={filters.import_id ?? originImport?.id ?? ''} onChange={(event) => changeFilter('import_id', event.target.value)} className="mt-1.5" aria-label="Berkas pendaftar">
                        {imports.length === 0 && <option value="">Belum ada berkas</option>}
                        {imports.map((file) => (
                            <option key={file.id} value={file.id}>
                                {file.period_label} · {file.original_name} ({file.matched_rows}/{file.total_rows} cocok)
                            </option>
                        ))}
                    </Select>
                </div>
                <div>
                    <p className="text-xs font-medium text-slate-600">Kualitas pencocokan</p>
                    <p className="mt-1.5 text-sm font-semibold tabular-nums text-slate-800">
                        {originImport ? `${originImport.match_rate}% baris cocok` : '—'}
                    </p>
                    <p className="mt-0.5 text-xs text-slate-500">
                        {originImport
                            ? `${formatNumber(summary.applicants_unmatched)} pendaftar perlu dipetakan`
                            : 'Unggah berkas PDF atau CSV pendaftar'}
                    </p>
                </div>
            </Card>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <StatCard label="Sekolah sasaran" value={formatNumber(summary.targets)} hint={`${formatNumber(summary.pending)} belum dikunjungi`} />
                <StatCard label="Sudah dikunjungi" value={`${summary.visited} · ${summary.coverage}%`} hint={`${formatNumber(summary.out_of_range)} check-in di luar radius`} />
                <StatCard label="Brosur dibagikan" value={formatNumber(summary.brochures)} hint={`${formatNumber(summary.audience)} siswa ditemui`} />
                <StatCard label="Pendaftar di berkas" value={formatNumber(summary.applicants)} hint={originImport?.period_label ?? 'Belum ada berkas'} />
                <StatCard label="Dari sekolah yang dikunjungi" value={formatNumber(summary.applicants_from_visited)} hint={`${formatNumber(summary.applicants_from_unvisited)} dari sekolah lain`} />
                <StatCard
                    label="Konversi brosur"
                    value={summary.conversion !== null ? `${summary.conversion}%` : '—'}
                    hint={`Efektivitas kunjungan ${summary.effectiveness}%`}
                />
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Pendaftar per sekolah asal" description="Sekolah asal terbanyak dari berkas pendaftar yang diimpor." />
                    <div className="space-y-4 p-5">
                        {topSchools.length === 0 && <p className="text-sm text-slate-500">Belum ada baris pendaftar yang diimpor.</p>}
                        {topSchools.map((school) => (
                            <Bar
                                key={school.id}
                                label={`${school.name}${school.district ? ` · ${school.district}` : ''}`}
                                value={school.applicants}
                                max={maxApplicants}
                                suffix={` · ${school.share}%`}
                                tone={school.state === 'visited' ? 'bg-emerald-600' : 'bg-slate-300'}
                            />
                        ))}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Cakupan kunjungan" description="Hanya kunjungan terverifikasi yang masuk peta dan laporan." />
                    <div className="space-y-4 p-5">
                        <Bar label="Sekolah dikunjungi" value={summary.visited} max={Math.max(1, summary.targets)} suffix={` / ${summary.targets}`} tone="bg-emerald-600" />
                        <Bar label="Kunjungan terverifikasi" value={summary.verified_visits} max={Math.max(1, summary.visits)} suffix={` / ${summary.visits}`} tone="bg-brand-600" />
                        <div className="flex flex-wrap gap-2 pt-1">
                            <Badge tone="emerald">Dikunjungi {summary.visited}</Badge>
                            <Badge tone="slate">Menunggu {summary.pending}</Badge>
                            <Badge tone="amber">Di luar radius {summary.out_of_range}</Badge>
                        </div>
                    </div>
                </Card>

                <Card className="overflow-hidden">
                    <CardHeader title="Kinerja petugas" description="Jumlah kunjungan dan sumbangan pendaftarnya." />
                    <DataTable
                        columns={[
                            { key: 'name', label: 'Petugas' },
                            { key: 'verified', label: 'Terverifikasi', className: 'text-right tabular-nums' },
                            {
                                key: 'applicants',
                                label: 'Pendaftar',
                                className: 'text-right tabular-nums',
                                render: (row) => formatNumber(row.applicants),
                            },
                        ]}
                        rows={petugas}
                        empty={<p className="px-5 py-8 text-center text-sm text-slate-500">Belum ada kunjungan yang tercatat.</p>}
                    />
                </Card>

                <Card className="overflow-hidden lg:col-span-2">
                    <CardHeader
                        title="Check-in terbaru"
                        description="Laporan kunjungan ber-geotag yang paling baru."
                        action={<Link href="/ppdb/visits" className="text-xs font-medium text-brand-700 hover:underline">Buka kunjungan</Link>}
                    />
                    <DataTable
                        columns={[
                            { key: 'school', label: 'Sekolah' },
                            { key: 'officer', label: 'Petugas' },
                            { key: 'visit_date', label: 'Tanggal', render: (row) => formatDate(row.visit_date) },
                            {
                                key: 'is_verified',
                                label: 'Geotag',
                                render: (row) => (
                                    <Badge tone={row.is_verified ? 'emerald' : 'amber'}>
                                        {row.outcome === 'not_reached' ? 'Tidak tercapai' : row.is_verified ? 'Terverifikasi' : `${formatNumber(row.distance_meters)} m`}
                                    </Badge>
                                ),
                            },
                        ]}
                        rows={recentVisits}
                        empty={<p className="px-5 py-8 text-center text-sm text-slate-500">Belum ada kunjungan yang tercatat.</p>}
                    />
                </Card>

                <Card>
                    <CardHeader
                        title="Perlu pemetaan"
                        description="Baris yang belum cocok dengan sekolah sasaran."
                        action={<Link href="/ppdb/imports" className="text-xs font-medium text-brand-700 hover:underline">Periksa</Link>}
                    />
                    <div className="p-5">
                        <p className="text-xs leading-relaxed text-slate-500">
                            {originImport
                                ? `${formatNumber(summary.applicants_unmatched)} pendaftar dari ${formatNumber(originImport.total_rows - originImport.matched_rows)} baris belum terhubung.`
                                : 'Belum ada berkas pendaftar yang diunggah.'}
                        </p>
                        <ul className="mt-3 space-y-1.5">
                            {unmatchedNames.map((name) => (
                                <li key={name} className="truncate rounded-md bg-slate-50 px-2.5 py-1.5 text-xs text-slate-600">{name}</li>
                            ))}
                        </ul>
                        <p className="mt-4 text-xs text-slate-400">
                            Diimpor {originImport ? formatDateTime(originImport.parsed_at) : '—'}
                        </p>
                        <p className="mt-1 flex items-center gap-1.5 text-xs text-slate-500">
                            <MapPin className="h-3.5 w-3.5" /> Radius {radius} m
                        </p>
                    </div>
                </Card>

                <Card className="overflow-hidden lg:col-span-3">
                    <CardHeader title="Peta kunjungan" description="Lokasi sekolah asal menurut status kunjungan." />
                    <div className="p-5">
                        <PpdbMap points={schools} />
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
