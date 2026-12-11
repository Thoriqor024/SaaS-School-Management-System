import { Link } from '@inertiajs/react';
import { ArrowLeft, QrCode, UserRound } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, EmptyState, PageHeader, StatusBadge } from '../../Components/ui';
import { formatCurrency, formatDate, formatNumber, titleCase } from '../../lib/format';

export default function MemberDetail({ member, active_loans, history, outstanding_fine }) {
    return (
        <AppLayout title={member.name}>
            <PageHeader title={member.name} description={`${member.member_code} · ${titleCase(member.member_type)}`}>
                <Link href="/library/members" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Members
                </Link>
                <Link href={`/library/members/${member.id}/card`} className="btn-secondary">
                    <QrCode className="h-4 w-4" /> Member card
                </Link>
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <Card>
                    <CardHeader title="Membership" />
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-3 p-4 text-sm sm:grid-cols-3 sm:p-5">
                        <Detail label="Member code" value={member.member_code} mono />
                        <Detail label="Identity" value={member.identity} />
                        <Detail label="Class" value={member.classroom} />
                        <Detail label="Branch" value={member.branch} />
                        <Detail label="Joined" value={formatDate(member.joined_at)} />
                        <Detail label="Expires" value={formatDate(member.expires_at)} />
                        <Detail label="Loan limit" value={`${formatNumber(member.max_loans)} concurrent`} />
                        <Detail label="Status" value={<StatusBadge value={member.status} />} />
                    </dl>
                    {member.notes && <p className="px-4 pb-4 text-xs leading-relaxed text-slate-500 sm:px-5">{member.notes}</p>}
                </Card>

                <Card>
                    <CardHeader title="At a glance" />
                    <div className="space-y-3 p-4 sm:p-5">
                        <div className="flex items-baseline justify-between">
                            <span className="text-xs text-slate-500">Active loans</span>
                            <span className="text-2xl font-bold text-slate-900">{formatNumber(active_loans.length)}</span>
                        </div>
                        <div className="flex items-baseline justify-between">
                            <span className="text-xs text-slate-500">Outstanding fine</span>
                            <span className="text-sm font-semibold text-slate-700">{formatCurrency(outstanding_fine)}</span>
                        </div>
                        {outstanding_fine > 0 && <Badge tone="rose">Fine unpaid</Badge>}
                        {member.status !== 'active' && <Badge tone="amber">Lending blocked</Badge>}
                    </div>
                </Card>
            </div>

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Currently borrowed" description="Items this member still holds." />
                {active_loans.length === 0 ? (
                    <EmptyState icon={UserRound} title="Nothing on loan" description="This member has no active loans." />
                ) : (
                    <LoanTable rows={active_loans} showDue />
                )}
            </Card>

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Borrowing history" description="Last 50 loans with condition, fines and the staff member who handled them." />
                {history.length === 0 ? (
                    <EmptyState icon={UserRound} title="No history yet" description="This member has not borrowed anything." />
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
                        <th className="px-4 py-2.5 sm:px-5">Book</th>
                        <th className="px-3 py-2.5">Borrowed</th>
                        {showDue && <th className="px-3 py-2.5">Due</th>}
                        {showReturned && <th className="px-3 py-2.5">Returned</th>}
                        <th className="px-3 py-2.5">Status</th>
                        <th className="px-3 py-2.5">Condition</th>
                        <th className="px-3 py-2.5">Fine</th>
                        <th className="px-3 py-2.5">Recorded by</th>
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
                            <td className="px-3 py-2.5 text-slate-600">{loan.condition ? titleCase(loan.condition) : '—'}</td>
                            <td className="px-3 py-2.5">
                                {loan.fine > 0 ? (
                                    <Badge tone={loan.fine_paid ? 'emerald' : 'rose'}>
                                        {formatCurrency(loan.fine)}{loan.fine_paid ? ' paid' : ''}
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
