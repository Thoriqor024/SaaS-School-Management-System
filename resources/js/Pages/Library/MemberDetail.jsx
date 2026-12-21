import { Link } from '@inertiajs/react';
import { ArrowLeft, QrCode, UserRound } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, EmptyState, PageHeader, StatusBadge } from '../../Components/ui';
import { enumLabel, formatCurrency, formatDate, formatNumber, initials } from '../../lib/format';

export default function MemberDetail({ member, active_loans, history, outstanding_fine }) {
    return (
        <AppLayout title={member.name}>
            <PageHeader title={member.name} description={`${member.member_code} · ${enumLabel(member.member_type)}`}>
                <Link href="/library/members" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Anggota
                </Link>
                <Link href={`/library/members/${member.id}/card`} className="btn-secondary">
                    <QrCode className="h-4 w-4" /> Kartu anggota
                </Link>
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <Card>
                    <CardHeader title="Keanggotaan" />
                    <div className="flex items-center gap-3 px-4 pt-4 sm:px-5 sm:pt-5">
                        {member.photo_url ? (
                            <img
                                src={member.photo_url}
                                alt={member.name}
                                className="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-slate-200"
                            />
                        ) : (
                            <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-violet-50 text-sm font-bold text-violet-700">
                                {initials(member.name)}
                            </span>
                        )}
                        <div className="min-w-0">
                            <p className="truncate font-semibold text-slate-800">{member.name}</p>
                            <p className="text-[11px] text-slate-500">{enumLabel(member.member_type)}</p>
                        </div>
                    </div>
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-3 p-4 text-sm sm:grid-cols-3 sm:p-5">
                        <Detail label="Kode anggota" value={member.member_code} mono />
                        <Detail label="Identitas" value={member.identity} />
                        <Detail label="Kelas" value={member.classroom} />
                        <Detail label="Cabang" value={member.branch} />
                        <Detail label="Bergabung" value={formatDate(member.joined_at)} />
                        <Detail label="Kedaluwarsa" value={formatDate(member.expires_at)} />
                        <Detail label="Batas pinjaman" value={`${formatNumber(member.max_loans)} bersamaan`} />
                        <Detail label="Status" value={<StatusBadge value={member.status} />} />
                    </dl>
                    {member.notes && <p className="px-4 pb-4 text-xs leading-relaxed text-slate-500 sm:px-5">{member.notes}</p>}
                </Card>

                <Card>
                    <CardHeader title="Ringkasan" />
                    <div className="space-y-3 p-4 sm:p-5">
                        <div className="flex items-baseline justify-between">
                            <span className="text-xs text-slate-500">Pinjaman aktif</span>
                            <span className="text-2xl font-bold text-slate-900">{formatNumber(active_loans.length)}</span>
                        </div>
                        <div className="flex items-baseline justify-between">
                            <span className="text-xs text-slate-500">Denda belum lunas</span>
                            <span className="text-sm font-semibold text-slate-700">{formatCurrency(outstanding_fine)}</span>
                        </div>
                        {outstanding_fine > 0 && <Badge tone="rose">Denda belum lunas</Badge>}
                        {member.status !== 'active' && <Badge tone="amber">Peminjaman diblokir</Badge>}
                    </div>
                </Card>
            </div>

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Sedang dipinjam" description="Item yang masih dipegang anggota ini." />
                {active_loans.length === 0 ? (
                    <EmptyState icon={UserRound} title="Tidak ada pinjaman" description="Anggota ini tidak punya pinjaman aktif." />
                ) : (
                    <LoanTable rows={active_loans} showDue />
                )}
            </Card>

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Riwayat peminjaman" description="50 pinjaman terakhir beserta kondisi, denda, dan petugas yang menanganinya." />
                {history.length === 0 ? (
                    <EmptyState icon={UserRound} title="Belum ada riwayat" description="Anggota ini belum pernah meminjam." />
                ) : (
                    <LoanTable rows={history} showReturned />
                )}
            </Card>
        </AppLayout>
    );
}

function LoanTable({ rows, showDue = false, showReturned = false }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
                <thead>
                    <tr className="border-b border-slate-100 text-[10px] uppercase tracking-wider text-slate-400">
                        <th className="px-4 py-2.5 sm:px-5">Buku</th>
                        <th className="px-3 py-2.5">Dipinjam</th>
                        {showDue && <th className="px-3 py-2.5">Jatuh tempo</th>}
                        {showReturned && <th className="px-3 py-2.5">Dikembalikan</th>}
                        <th className="px-3 py-2.5">Status</th>
                        <th className="px-3 py-2.5">Kondisi</th>
                        <th className="px-3 py-2.5">Denda</th>
                        <th className="px-3 py-2.5">Dicatat oleh</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-100">
                    {rows.map((loan) => (
                        <tr key={loan.id}>
                            <td className="px-4 py-2.5 sm:px-5">
                                <span className="font-medium text-slate-800">{loan.book}</span>
                                <span className="block font-mono text-[10px] text-slate-400">{loan.barcode}</span>
                            </td>
                            <td className="px-3 py-2.5 text-slate-600">{formatDate(loan.borrowed_at)}</td>
                            {showDue && <td className="px-3 py-2.5 text-slate-600">{formatDate(loan.due_at)}</td>}
                            {showReturned && <td className="px-3 py-2.5 text-slate-600">{formatDate(loan.returned_at)}</td>}
                            <td className="px-3 py-2.5"><StatusBadge value={loan.status} /></td>
                            <td className="px-3 py-2.5 text-slate-600">{loan.condition ? enumLabel(loan.condition) : '—'}</td>
                            <td className="px-3 py-2.5">
                                {loan.fine > 0 ? (
                                    <Badge tone={loan.fine_paid ? 'emerald' : 'rose'}>
                                        {formatCurrency(loan.fine)}{loan.fine_paid ? ' lunas' : ''}
                                    </Badge>
                                ) : '—'}
                            </td>
                            <td className="px-3 py-2.5 text-slate-500">{loan.recorded_by ?? '—'}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Detail({ label, value, mono = false }) {
    return (
        <div>
            <dt className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">{label}</dt>
            <dd className={mono ? 'font-mono text-slate-700' : 'text-slate-700'}>{value ?? '—'}</dd>
        </div>
    );
}
