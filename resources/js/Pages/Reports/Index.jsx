import { router } from '@inertiajs/react';
import { BookOpen, Boxes, CalendarCheck, FileDown, FileText, GraduationCap, HeartPulse, Printer, UsersRound, UtensilsCrossed } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Bar, Card, CardHeader, Input, PageHeader, Select } from '../../Components/ui';
import { formatDate, formatDateTime, formatNumber } from '../../lib/format';

export default function Reports({
    schools,
    filters,
    summary,
    schoolRows,
    byGrade,
    studentsBySchool,
    employeesByType,
    assetsByCondition,
    assetsByCategory,
    libraryByCategory,
    clinicByDisposition,
    topComplaints,
    canViewClinic = false,
    canManageClinic = false,
    mealTrend,
    attendanceTrend,
    attendanceByStatus,
    cafeteriaStock,
    staffReports,
    generatedAt,
}) {
    const maxGrade = Math.max(1, ...byGrade.map((item) => item.value));
    const maxMeal = Math.max(1, ...mealTrend.map((day) => Math.max(day.students, day.staff)));
    const maxAttendance = Math.max(1, ...attendanceTrend.map((day) => Math.max(day.present, day.late)));

    const changeFilter = (key, value) => {
        const next = { school_id: filters.school_id ?? '', from: filters.from ?? '', to: filters.to ?? '', [key]: value };
        const params = Object.fromEntries(Object.entries(next).filter(([, entry]) => entry));
        router.get('/reports', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const exportQuery = filters.school_id ? `&school_id=${filters.school_id}` : '';
    const maxStaffStatus = Math.max(1, ...(staffReports?.by_status ?? []).map((item) => item.value));
    const maxStaffUrgency = Math.max(1, ...(staffReports?.by_urgency ?? []).map((item) => item.value));

    return (
        <AppLayout title="Laporan">
            <PageHeader
                title="Laporan lintas modul"
                description="Jumlah orang, kesehatan inventaris, utilisasi transportasi, dan aktivitas layanan dalam satu tempat."
            >
                <Select value={filters.school_id ?? ''} onChange={(event) => changeFilter('school_id', event.target.value)} className="no-print w-full sm:w-56">
                    <option value="">Semua sekolah</option>
                    {schools.map((school) => (
                        <option key={school.id} value={school.id}>{school.name}</option>
                    ))}
                </Select>
                {staffReports && (
                    <>
                        <Input
                            type="date"
                            aria-label="Tanggal mulai"
                            title="Tanggal mulai"
                            value={filters.from ?? ''}
                            max={filters.to ?? undefined}
                            onChange={(event) => changeFilter('from', event.target.value)}
                            className="no-print w-full sm:w-40"
                        />
                        <Input
                            type="date"
                            aria-label="Tanggal akhir"
                            title="Tanggal akhir"
                            value={filters.to ?? ''}
                            min={filters.from ?? undefined}
                            onChange={(event) => changeFilter('to', event.target.value)}
                            className="no-print w-full sm:w-40"
                        />
                    </>
                )}
                <a href={`/reports/export?format=csv${exportQuery}`} className="btn-secondary no-print">
                    <FileDown className="h-4 w-4" /> CSV
                </a>
                <a href={`/reports/export?format=pdf${exportQuery}`} className="btn-secondary no-print">
                    <FileText className="h-4 w-4" /> PDF
                </a>
                <button type="button" onClick={() => window.print()} className="btn-secondary no-print">
                    <Printer className="h-4 w-4" /> Cetak
                </button>
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Metric icon={GraduationCap} label="Siswa aktif" value={summary.students} tone="brand" />
                <Metric icon={UsersRound} label="Pegawai aktif" value={summary.employees} tone="sky" />
                <Metric icon={Boxes} label="Unit aset" value={summary.asset_units} tone="amber" />
                <Metric icon={BookOpen} label="Eksemplar buku" value={summary.book_copies} hint={`${summary.active_loans} sedang dipinjam`} tone="violet" />
                <Metric icon={CalendarCheck} label="Kunjungan perpustakaan" value={summary.library_visits_this_month} hint="bulan ini" tone="amber" />
                <Metric icon={Boxes} label="Pinjaman aset" value={summary.active_asset_loans} hint="sedang dipinjam" tone="amber" />
            </div>

            <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div className="card p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Kunjungan klinik · 30 hari</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(summary.clinic_visits_30d)}</p>
                </div>
                <div className="card p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Porsi disajikan · 30 hari</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(summary.meals_served_30d)}</p>
                </div>
                <div className="card p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Laporan dibuat</p>
                    <p className="mt-1 text-sm font-semibold text-slate-800">{formatDateTime(generatedAt)}</p>
                    <p className="text-[11px] text-slate-500">Cuplikan data, muat ulang untuk memperbarui</p>
                </div>
            </div>

            {staffReports && (
                <Card className="mb-4">
                    <CardHeader
                        title="Laporan staf"
                        description={`Jumlah laporan pekerjaan dan kendala teknis per status dan urgensi${filters.from || filters.to ? ` · ${filters.from || 'awal'} s.d. ${filters.to || 'sekarang'}` : ' · semua tanggal'}.`}
                        action={
                            <span className="text-xs font-semibold text-slate-600">
                                Total: <span className="tabular-nums text-slate-900">{formatNumber(staffReports.total)}</span>
                            </span>
                        }
                    />
                    <div className="grid gap-5 px-4 py-4 sm:grid-cols-2 sm:px-5">
                        <div>
                            <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Per status</p>
                            <div className="space-y-3">
                                {staffReports.by_status.map((item) => (
                                    <Bar
                                        key={item.status}
                                        label={item.label}
                                        value={item.value}
                                        max={maxStaffStatus}
                                        tone={item.status === 'ditindaklanjuti' ? 'bg-emerald-500' : item.status === 'approval' ? 'bg-sky-500' : 'bg-slate-400'}
                                    />
                                ))}
                            </div>
                        </div>
                        <div>
                            <p className="mb-2 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Per urgensi</p>
                            <div className="space-y-3">
                                {staffReports.by_urgency.map((item) => (
                                    <Bar
                                        key={item.urgency}
                                        label={item.label}
                                        value={item.value}
                                        max={maxStaffUrgency}
                                        tone={item.urgency === 'darurat' ? 'bg-rose-500' : item.urgency === 'segera' ? 'bg-amber-500' : 'bg-sky-500'}
                                    />
                                ))}
                            </div>
                        </div>
                    </div>
                </Card>
            )}

            <Card className="mb-4 overflow-hidden">
                <CardHeader title="Ringkasan sekolah" description="Jumlah aktif dan jejak operasional per sekolah." />
                <div className="overflow-x-auto">
                    <table className="min-w-full">
                        <thead className="bg-slate-50/80">
                            <tr>
                                <th className="th">Sekolah</th>
                                <th className="th">Siswa</th>
                                <th className="th">Pegawai</th>
                                <th className="th">Unit aset</th>
                                <th className="th">Eksemplar buku</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {schoolRows.map((school) => (
                                <tr key={school.id} className="hover:bg-slate-50/60">
                                    <td className="td">
                                        <p className="font-medium text-slate-800">{school.name}</p>
                                        <p className="text-[11px] text-slate-500">{school.code}</p>
                                    </td>
                                    <td className="td tabular-nums">{formatNumber(school.students)}</td>
                                    <td className="td tabular-nums">{formatNumber(school.employees)}</td>
                                    <td className="td tabular-nums">{formatNumber(school.assets)}</td>
                                    <td className="td tabular-nums">{formatNumber(school.books)}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Siswa per kelas" />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {byGrade.map((item) => (
                            <Bar key={item.label} label={item.label} value={item.value} max={maxGrade} tone="bg-brand-500" />
                        ))}
                        {byGrade.length === 0 && <p className="text-xs text-slate-500">Belum ada data siswa.</p>}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Siswa per sekolah & gender" />
                    <div className="divide-y divide-slate-100">
                        {studentsBySchool.map((row) => (
                            <div key={row.school} className="px-4 py-3 sm:px-5">
                                <div className="flex items-center justify-between text-sm">
                                    <span className="font-medium text-slate-700">{row.school}</span>
                                    <span className="tabular-nums text-slate-500">{formatNumber(row.total)}</span>
                                </div>
                                <div className="mt-1.5 flex h-2 overflow-hidden rounded-full bg-slate-100">
                                    <div className="h-full bg-brand-500" style={{ width: `${(row.male / Math.max(1, row.total)) * 100}%` }} />
                                    <div className="h-full bg-rose-400" style={{ width: `${(row.female / Math.max(1, row.total)) * 100}%` }} />
                                </div>
                                <p className="mt-1 text-[11px] text-slate-500">
                                    {formatNumber(row.male)} laki-laki · {formatNumber(row.female)} perempuan
                                </p>
                            </div>
                        ))}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Komposisi pegawai" />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {employeesByType.map((item) => (
                            <Bar
                                key={item.type ?? item.label}
                                label={item.label}
                                value={item.value}
                                max={Math.max(1, ...employeesByType.map((entry) => entry.value))}
                                tone="bg-sky-500"
                            />
                        ))}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Kondisi aset" description="Data dan unit fisik per kondisi." />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {assetsByCondition.map((item) => (
                            <Bar
                                key={item.label}
                                label={`${item.label} · ${item.units} unit`}
                                value={item.value}
                                max={Math.max(1, ...assetsByCondition.map((entry) => entry.value))}
                                tone={item.label === 'Rusak' ? 'bg-rose-500' : item.label === 'Baik' ? 'bg-emerald-500' : 'bg-amber-500'}
                            />
                        ))}
                    </div>
                </Card>


                {canViewClinic && (
                    <Card>
                        <CardHeader title={canManageClinic ? 'Disposisi klinik & keluhan terbanyak' : 'Disposisi klinik'} />
                        <div className={`grid gap-4 px-4 py-4 sm:px-5 ${canManageClinic ? 'sm:grid-cols-2' : ''}`}>
                            <div className="space-y-2.5">
                                {clinicByDisposition.map((item) => (
                                    <div key={item.label} className="flex items-center justify-between text-xs">
                                        <span className="text-slate-600">{item.label}</span>
                                        <span className="font-semibold tabular-nums text-slate-800">{item.value}</span>
                                    </div>
                                ))}
                            </div>
                            {canManageClinic && (
                                <div className="space-y-2.5">
                                    {topComplaints.map((item) => (
                                        <div key={item.label} className="flex items-center justify-between gap-2 text-xs">
                                            <span className="truncate text-slate-600">{item.label}</span>
                                            <span className="font-semibold tabular-nums text-slate-800">{item.value}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </Card>
                )}

                <Card>
                    <CardHeader title="Presensi · 7 hari terakhir" description="Presensi mandiri yang tercatat per hari." />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {attendanceTrend.map((day) => (
                            <div key={day.date} className="grid grid-cols-[2.5rem_1fr] items-center gap-2">
                                <span className="text-[11px] font-medium text-slate-500">{day.label}</span>
                                <div className="space-y-1">
                                    <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div className="h-full rounded-full bg-emerald-500" style={{ width: `${(day.present / maxAttendance) * 100}%` }} />
                                    </div>
                                    <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div className="h-full rounded-full bg-amber-500" style={{ width: `${(day.late / maxAttendance) * 100}%` }} />
                                    </div>
                                </div>
                            </div>
                        ))}
                        <p className="text-[11px] text-slate-400">Hijau: hadir / daring · kuning: terlambat</p>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Presensi per status · 30 hari" />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {attendanceByStatus.map((item) => (
                            <Bar
                                key={item.status}
                                label={item.label}
                                value={item.value}
                                max={Math.max(1, ...attendanceByStatus.map((entry) => entry.value))}
                                tone="bg-teal-500"
                            />
                        ))}
                        {attendanceByStatus.length === 0 && <p className="text-xs text-slate-500">Belum ada data presensi.</p>}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Kafetaria · mutasi stok dapur" description="Semua stok masuk, stok keluar, dan selisih opname yang tercatat." />
                    <div className="grid grid-cols-3 gap-3 px-4 py-4 sm:px-5">
                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Stok masuk</p>
                            <p className="mt-1 text-xl font-bold tabular-nums text-emerald-700">{formatNumber(cafeteriaStock.stock_in)}</p>
                        </div>
                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Stok keluar</p>
                            <p className="mt-1 text-xl font-bold tabular-nums text-rose-700">{formatNumber(cafeteriaStock.stock_out)}</p>
                        </div>
                        <div>
                            <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Selisih opname</p>
                            <p className={`mt-1 text-xl font-bold tabular-nums ${cafeteriaStock.opname_variance < 0 ? 'text-rose-700' : cafeteriaStock.opname_variance > 0 ? 'text-emerald-700' : 'text-slate-900'}`}>
                                {cafeteriaStock.opname_variance > 0 ? '+' : ''}{formatNumber(cafeteriaStock.opname_variance)}
                            </p>
                            <p className="text-[11px] text-slate-400">{formatNumber(cafeteriaStock.opname_count)} opname</p>
                        </div>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Kafetaria · porsi 7 hari terakhir" />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {mealTrend.map((day) => (
                            <div key={day.date} className="grid grid-cols-[2.5rem_1fr] items-center gap-2">
                                <span className="text-[11px] font-medium text-slate-500">{day.label}</span>
                                <div className="space-y-1">
                                    <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div className="h-full rounded-full bg-emerald-500" style={{ width: `${(day.students / maxMeal) * 100}%` }} />
                                    </div>
                                    <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                                        <div className="h-full rounded-full bg-sky-400" style={{ width: `${(day.staff / maxMeal) * 100}%` }} />
                                    </div>
                                </div>
                            </div>
                        ))}
                        <p className="text-[11px] text-slate-400">Hijau: siswa · biru: pegawai</p>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Koleksi perpustakaan per kategori" />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {libraryByCategory.map((item) => (
                            <Bar
                                key={item.label}
                                label={item.label}
                                value={item.value}
                                max={Math.max(1, ...libraryByCategory.map((entry) => entry.value))}
                                tone="bg-violet-500"
                            />
                        ))}
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Aset per kategori" />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        {assetsByCategory.map((item) => (
                            <Bar
                                key={item.label}
                                label={item.label}
                                value={item.value}
                                max={Math.max(1, ...assetsByCategory.map((entry) => entry.value))}
                                tone="bg-amber-500"
                            />
                        ))}
                    </div>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader title="Ringkasan aktivitas modul" />
                    <div className="grid gap-4 px-4 py-4 sm:grid-cols-2 sm:px-5 lg:grid-cols-4">
                        <Activity icon={HeartPulse} label="Kunjungan klinik (30 hari)" value={formatNumber(summary.clinic_visits_30d)} />
                        <Activity icon={BookOpen} label="Pinjaman perpustakaan aktif" value={formatNumber(summary.active_loans)} />
                        <Activity icon={UtensilsCrossed} label="Porsi (30 hari)" value={formatNumber(summary.meals_served_30d)} />
                    </div>
                    <p className="border-t border-slate-100 px-4 py-3 text-[11px] text-slate-400 sm:px-5">
                        Dibuat {formatDate(generatedAt)}. Modul keuangan dan asrama sengaja tidak disertakan dan
                        disediakan oleh sistem lama melalui API integrasi.
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}

function Metric({ icon: Icon, label, value, hint, tone = 'brand' }) {
    const tones = {
        brand: 'bg-brand-50 text-brand-600',
        sky: 'bg-sky-50 text-sky-600',
        amber: 'bg-amber-50 text-amber-600',
        teal: 'bg-teal-50 text-teal-600',
        violet: 'bg-violet-50 text-violet-600',
    };

    return (
        <div className="card flex items-start gap-3 p-3.5">
            <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl ${tones[tone]}`}>
                <Icon className="h-4 w-4" />
            </span>
            <div className="min-w-0">
                <p className="text-lg font-bold leading-tight text-slate-900">{formatNumber(value)}</p>
                <p className="text-[11px] text-slate-500">{label}</p>
                {hint && <p className="text-[10px] text-slate-400">{hint}</p>}
            </div>
        </div>
    );
}

function Activity({ icon: Icon, label, value }) {
    return (
        <div className="flex items-center gap-2.5">
            <Icon className="h-4 w-4 text-slate-400" />
            <div>
                <p className="text-sm font-bold text-slate-900">{value}</p>
                <p className="text-[11px] text-slate-500">{label}</p>
            </div>
        </div>
    );
}
