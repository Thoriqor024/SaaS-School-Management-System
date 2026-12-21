import { Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BookMarked,
    CalendarDays,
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

export default function StudentShow({ student, visits, loans }) {
    const can = useCan();
    const record = student.medical_record;

    return (
        <AppLayout title={student.full_name}>
            <PageHeader title="Profil siswa" description="Identitas utama, wali, transportasi, dan ringkasan kesehatan.">
                <Link href="/students" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Siswa
                </Link>
                {can('students.manage') && (
                    <Link href={`/students/${student.id}/edit`} className="btn-primary">
                        <Pencil className="h-4 w-4" /> Ubah
                    </Link>
                )}
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
                        {student.photo_url ? (
                            <img
                                src={student.photo_url}
                                alt={student.full_name}
                                className="h-16 w-16 rounded-2xl object-cover ring-1 ring-slate-200"
                            />
                        ) : (
                            <span className="flex h-16 w-16 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 text-xl font-bold text-white">
                                {student.full_name?.slice(0, 2).toUpperCase()}
                            </span>
                        )}
                        <div className="min-w-0 flex-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="text-lg font-bold text-slate-900">{student.full_name}</h2>
                                <StatusBadge value={student.status} />
                            </div>
                            <p className="mt-0.5 text-sm text-slate-500">
                                {student.school?.name} · {student.branch?.name ?? 'Tanpa cabang'}
                            </p>
                            <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">
                                <span>NISN {student.nisn ?? '—'}</span>
                                <span>NIS {student.nis ?? '—'}</span>
                                <span>{student.grade_level ? `Kelas ${student.grade_level}` : 'Kelas —'} {student.classroom}</span>
                                <span>{student.age ? `${student.age} tahun` : 'Usia —'}</span>
                            </div>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-x-6 gap-y-4 border-t border-slate-100 p-5 sm:grid-cols-2">
                        <Detail icon={UserRound} label="Jenis kelamin" value={enumLabel(student.gender)} />
                        <Detail icon={CalendarDays} label="Kelahiran" value={`${student.birth_place ?? '—'}, ${formatDate(student.birth_date)}`} />
                        <Detail icon={ShieldAlert} label="Golongan darah" value={student.blood_type ?? '—'} />
                        <Detail icon={CalendarDays} label="Terdaftar" value={`${student.enrollment_year ?? '—'} · diterima ${formatDate(student.admission_date)}`} />
                        <Detail icon={Phone} label="Telepon" value={student.phone ?? '—'} />
                        <Detail icon={Mail} label="Email" value={student.email ?? '—'} />
                        <Detail icon={MapPin} label="Alamat" value={student.address ?? '—'} className="sm:col-span-2" />
                    </div>
                </Card>

                <div className="space-y-4">
                    <Card>
                        <CardHeader title="Wali" />
                        <div className="space-y-2.5 px-4 py-4 text-sm sm:px-5">
                            <p className="font-medium text-slate-800">{student.guardian_name ?? 'Belum dicatat'}</p>
                            <p className="text-xs text-slate-500">{enumLabel(student.guardian_relation)}</p>
                            <p className="flex items-center gap-2 text-slate-600"><Phone className="h-3.5 w-3.5 text-slate-400" />{student.guardian_phone ?? '—'}</p>
                            <p className="flex items-center gap-2 text-slate-600"><Mail className="h-3.5 w-3.5 text-slate-400" />{student.guardian_email ?? '—'}</p>
                            <p className="text-xs text-slate-500">{student.guardian_occupation ?? ''}</p>
                        </div>
                    </Card>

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
                </div>
            </div>

            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                {can('clinic.view') && (
                    <Card>
                        <CardHeader title="Kunjungan klinik terbaru" description="Lima kunjungan terbaru di semua cabang." />
                        {visits.length === 0 ? (
                            <EmptyState icon={HeartPulse} title="Belum ada kunjungan klinik" />
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {visits.map((visit) => (
                                    <li key={visit.id} className="flex items-start justify-between gap-3 px-4 py-3 sm:px-5">
                                        <div className="min-w-0">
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

                <Card>
                    <CardHeader title="Riwayat perpustakaan" description="Catatan peminjaman yang terkait dengan siswa ini." />
                    {loans.length === 0 ? (
                        <EmptyState icon={BookMarked} title="Belum ada catatan peminjaman" />
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {loans.map((loan) => (
                                <li key={loan.id} className="flex items-start justify-between gap-3 px-4 py-3 sm:px-5">
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-slate-800">{loan.book}</p>
                                        <p className="text-xs text-slate-500">Dipinjam {formatDate(loan.borrowed_at)} · jatuh tempo {formatDate(loan.due_at)}</p>
                                    </div>
                                    <StatusBadge value={loan.status} />
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            {student.notes && (
                <Card className="mt-4">
                    <CardHeader title="Catatan internal" />
                    <p className="whitespace-pre-line px-4 py-4 text-sm text-slate-600 sm:px-5">{student.notes}</p>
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
