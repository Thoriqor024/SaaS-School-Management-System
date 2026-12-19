import { Link } from '@inertiajs/react';
import { AlertTriangle, CalendarClock, Printer, Wallet } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, EmptyState, PageHeader } from '../../Components/ui';
import { formatCurrency, formatDate, formatNumber } from '../../lib/format';

export default function Tasks({ due_today, overdue, due_soon, fines, counts }) {
    return (
        <AppLayout title="Tugas sirkulasi">
            <PageHeader
                title="Tugas sirkulasi"
                description="Yang perlu ditangani di meja hari ini: pinjaman terlambat, item yang jatuh tempo sekarang, dan denda belum lunas."
            >
                <Link href="/library/tasks/reminders" className="btn-secondary">
                    <Printer className="h-4 w-4" /> Cetak pengingat
                </Link>
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Jatuh tempo hari ini" value={formatNumber(counts.due_today)} icon={CalendarClock} tone="amber" />
                <Tile label="Terlambat" value={formatNumber(counts.overdue)} icon={AlertTriangle} tone="rose" />
                <Tile label="Jatuh tempo 7 hari" value={formatNumber(counts.due_soon)} icon={CalendarClock} tone="sky" />
                <Tile label="Denda belum lunas" value={formatCurrency(counts.fines_total)} icon={Wallet} tone="violet" />
            </div>

            <LoanSection
                title="Terlambat"
                description="Pinjaman yang melewati tanggal jatuh tempo, paling lama dulu."
                loans={overdue}
                empty="Tidak ada pinjaman terlambat. Bagus."
                showFine
            />

            <LoanSection
                title="Jatuh tempo hari ini"
                description="Item yang harus dikembalikan atau diperpanjang hari ini."
                loans={due_today}
                empty="Tidak ada yang jatuh tempo hari ini."
            />

            <LoanSection
                title="Jatuh tempo 7 hari ke depan"
                description="Rencanakan pengingat sebelum menjadi terlambat."
                loans={due_soon}
                empty="Tidak ada yang jatuh tempo minggu ini."
            />

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Denda belum lunas" description="Dicatat pada pinjaman yang dikembalikan atau hilang dan belum ditandai lunas." />
                {fines.length === 0 ? (
                    <EmptyState icon={Wallet} title="Tidak ada denda belum lunas" description="Denda muncul di sini saat pinjaman terlambat atau hilang ditutup." />
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {fines.map((loan) => (
                            <li key={loan.id} className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-slate-800">{loan.member}</p>
                                    <p className="truncate text-[11px] text-slate-500">
                                        {loan.member_code} · {loan.book} · jatuh tempo {formatDate(loan.due_at)}
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Badge tone="rose">{formatCurrency(loan.fine)}</Badge>
                                    <Link href="/library/loans" className="btn-secondary btn-sm">Buka pinjaman</Link>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>
        </AppLayout>
    );
}

function LoanSection({ title, description, loans, empty, showFine = false }) {
    return (
        <Card className="mt-4 overflow-hidden">
            <CardHeader title={title} description={description} />
            {loans.length === 0 ? (
                <EmptyState icon={CalendarClock} title={empty} description="Tidak ada yang perlu dikerjakan saat ini." />
            ) : (
                <ul className="divide-y divide-slate-100">
                    {loans.map((loan) => (
                        <li key={loan.id} className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                            <div className="flex min-w-0 items-start gap-2.5">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-slate-800">{loan.book}</p>
                                    <p className="truncate text-[11px] text-slate-500">
                                        {loan.member} · {loan.member_code}
                                        {loan.classroom ? ` · ${loan.classroom}` : ''}
                                    </p>
                                    <p className="font-mono text-[10px] text-slate-400">{loan.barcode}</p>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2 pl-0 sm:pl-3">
                                <Badge tone={loan.days_late > 0 ? 'rose' : 'amber'}>
                                    {loan.days_late > 0 ? `${loan.days_late} hari terlambat` : 'Jatuh tempo hari ini'}
                                </Badge>
                                <span className="text-[11px] text-slate-500">jatuh tempo {formatDate(loan.due_at)}</span>
                                {showFine && loan.fine_estimate > 0 && (
                                    <Badge tone="slate">{formatCurrency(loan.fine_estimate)} est. denda</Badge>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

function Tile({ label, value, icon: Icon, tone = 'indigo' }) {
    const tones = {
        indigo: 'bg-brand-50 text-brand-600',
        amber: 'bg-amber-50 text-amber-600',
        rose: 'bg-rose-50 text-rose-600',
        sky: 'bg-sky-50 text-sky-600',
        violet: 'bg-violet-50 text-violet-600',
    };

    return (
        <div className="card flex items-center gap-3 p-3.5">
            <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${tones[tone]}`}>
                <Icon className="h-4 w-4" />
            </span>
            <div>
                <p className="text-lg font-bold leading-tight text-slate-900">{value}</p>
                <p className="text-[11px] text-slate-500">{label}</p>
            </div>
        </div>
    );
}
