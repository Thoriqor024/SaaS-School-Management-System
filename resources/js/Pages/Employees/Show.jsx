import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarCheck,
    CalendarDays,
    GraduationCap,
    HeartPulse,
    Mail,
    MapPin,
    Pencil,
    Phone,
    ShieldAlert,
    UserRound,
} from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, EmptyState, PageHeader, StatusBadge } from '../../Components/ui';
import { useCan } from '../../lib/auth';
import { enumLabel, formatDate, formatDateTime } from '../../lib/format';

export default function EmployeeShow({ employee, visits, attendance = [] }) {
    const can = useCan();
    const record = employee.medical_record;

    return (
        <AppLayout title={employee.full_name}>
            <PageHeader title="Profil pegawai" description="Data induk kepegawaian, penugasan operasional, dan riwayat klinik.">
                <Link href="/employees" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Pegawai
                </Link>
                {can('employees.manage') && (
                    <Link href={`/employees/${employee.id}/edit`} className="btn-primary">
                        <Pencil className="h-4 w-4" /> Ubah
                    </Link>
                )}
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                        {employee.photo_url ? (
                            <img
                                src={employee.photo_url}
                                alt={employee.full_name}
                                className="h-16 w-16 rounded-2xl object-cover ring-1 ring-slate-200"
                            />
                        ) : (
                            <span className="flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-sky-500 to-brand-700 text-xl font-bold text-white">
                                {employee.full_name?.slice(0, 2).toUpperCase()}
                            </span>
                        )}
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-lg font-bold text-slate-900">{employee.full_name}</h2>
                                <StatusBadge value={employee.type} />
                                <StatusBadge value={employee.employment_status} />
                                {!employee.is_active && <StatusBadge value="inactive" />}
                            </div>
                            <p className="mt-0.5 text-sm text-slate-500">
                                {employee.position || 'Belum ada jabatan'} · {employee.department || 'Belum ada unit kerja'}
                            </p>
                            <p className="mt-1 text-xs text-slate-500">
                                {employee.school?.name} · {employee.branch?.name ?? 'Tanpa cabang'} · {employee.employee_number}
                            </p>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-x-6 gap-y-4 border-t border-slate-100 p-5 sm:grid-cols-2">
                        <Detail icon={UserRound} label="Jenis kelamin" value={enumLabel(employee.gender)} />
                        <Detail icon={CalendarDays} label="Kelahiran" value={`${employee.birth_place ?? '—'}, ${formatDate(employee.birth_date)}`} />
                        <Detail icon={ShieldAlert} label="Golongan darah" value={employee.blood_type ?? '—'} />
                        <Detail icon={GraduationCap} label="Pendidikan" value={`${employee.education_level ?? '—'} ${employee.major ? `· ${employee.major}` : ''}`} />
                        <Detail icon={Phone} label="Telepon" value={employee.phone ?? '—'} />
                        <Detail icon={Mail} label="Email" value={employee.email ?? '—'} />
                        <Detail icon={CalendarDays} label="Bergabung" value={formatDate(employee.join_date)} />
                        <Detail icon={CalendarDays} label="Kontrak berakhir" value={formatDate(employee.end_date)} />
                        <Detail icon={MapPin} label="Alamat" value={employee.address ?? '—'} className="sm:col-span-2" />
                    </div>
                </Card>

                <div className="space-y-4">
                    {can('clinic.manage') && (
                        <Card>
                            <CardHeader title="Peringatan medis" />
                            <div className="space-y-2 px-4 py-4 text-sm sm:px-5">
                                {record ? (
                                    <>
                                        <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Alergi</p>
                                        <p className="text-slate-700">{record.allergies || 'Tidak ada catatan'}</p>
                                        <p className="mt-2 text-xs font-semibold uppercase tracking-wide text-slate-400">Penyakit kronis</p>
                                        <p className="text-slate-700">{record.chronic_conditions || 'Tidak ada catatan'}</p>
                                        <p className="mt-2 text-[11px] text-slate-400">Pemeriksaan terakhir {formatDate(record.last_checkup_at)}</p>
                                    </>
                                ) : (
                                    <p className="text-xs text-slate-500">Belum ada rekam medis.</p>
                                )}
                            </div>
                        </Card>
                    )}


                    {employee.login_account && (
                        <Card>
                            <CardHeader title="Akun masuk" />
                            <div className="px-4 py-4 text-sm sm:px-5">
                                <p className="font-medium text-slate-800">{employee.login_account.name}</p>
                                <p className="text-xs text-slate-500">{employee.login_account.email}</p>
                            </div>
                        </Card>
                    )}
                </div>
            </div>

            {can('attendance.view') && (
                <Card className="mt-4">
                    <CardHeader title="Riwayat presensi" description="Sepuluh catatan presensi terbaru untuk pegawai ini." />
                    {attendance.length === 0 ? (
                        <EmptyState icon={CalendarCheck} title="Belum ada catatan presensi" />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="min-w-full">
                                <thead className="bg-slate-50/80">
                                    <tr>
                                        <th className="th">Tanggal</th>
                                        <th className="th">Status</th>
                                        <th className="th">Masuk</th>
                                        <th className="th">Pulang</th>
                                        <th className="th">Terlambat</th>
                                        <th className="th">Catatan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {attendance.map((row) => (
                                        <tr key={row.id}>
                                            <td className="td">{formatDate(row.work_date)}</td>
                                            <td className="td"><StatusBadge value={row.status} /></td>
                                            <td className="td tabular-nums">{formatDateTime(row.check_in_at)}</td>
                                            <td className="td tabular-nums">{formatDateTime(row.check_out_at)}</td>
                                            <td className="td tabular-nums">{row.late_minutes ? `${row.late_minutes} mnt` : '—'}</td>
                                            <td className="td">{row.notes || '—'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {can('clinic.view') && (
                <Card className="mt-4">
                    <CardHeader title="Kunjungan klinik terbaru" description="Lima kunjungan terbaru untuk pegawai ini." />
                    {visits.length === 0 ? (
                        <EmptyState icon={HeartPulse} title="Belum ada kunjungan klinik" />
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {visits.map((visit) => (
                                <li key={visit.id} className="flex items-start justify-between gap-3 px-4 py-3 sm:px-5">
                                    <div>
                                        <p className="text-sm font-medium text-slate-800">{visit.complaint || 'Kunjungan klinik'}</p>
                                        {visit.diagnosis && (
                                            <p className="text-xs text-slate-500">{visit.diagnosis}</p>
                                        )}
                                        <p className="mt-0.5 text-[11px] text-slate-400">{formatDateTime(visit.visit_date)}</p>
                                    </div>
                                    <StatusBadge value={visit.disposition} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            )}
        </AppLayout>
    );
}

function Detail({ icon: Icon, label, value, className = '' }) {
    return (
        <div className={className}>
            <p className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                <Icon className="h-3 w-3" /> {label}
            </p>
            <p className="mt-1 text-sm text-slate-700">{value}</p>
        </div>
    );
}
