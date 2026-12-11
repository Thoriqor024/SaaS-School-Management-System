import { Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, EmptyState, PageHeader } from '../../Components/ui';
import { formatCurrency, formatDate } from '../../lib/format';

export default function Reminders({ groups, generated_at }) {
    return (
        <AppLayout title="Overdue reminders">
            <PageHeader
                title="Overdue reminders"
                description={`Generated ${generated_at}. Print one sheet per class and hand it to the class teacher.`}
            >
                <Link href="/library/tasks" className="btn-secondary no-print">
                    <ArrowLeft className="h-4 w-4" /> Tasks
                </Link>
                <button type="button" onClick={() => window.print()} className="btn-primary no-print">
                    <Printer className="h-4 w-4" /> Print
                </button>
            </PageHeader>

            {groups.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={Printer}
                        title="No overdue loans"
                        description="There is nothing to remind anyone about right now."
                    />
                </Card>
            ) : (
                groups.map((group) => (
                    <Card key={group.classroom} className="mb-4 p-5 print:break-inside-avoid print:border-0 print:shadow-none">
                        <h2 className="text-sm font-semibold text-slate-900">{group.classroom}</h2>
                        <table className="mt-3 w-full text-left text-xs">
                            <thead>
                                <tr className="text-[10px] uppercase tracking-wider text-slate-400">
                                    <th className="py-1.5 pr-3">Member</th>
                                    <th className="py-1.5 pr-3">Book</th>
                                    <th className="py-1.5 pr-3">Due</th>
                                    <th className="py-1.5 pr-3">Days late</th>
                                    <th className="py-1.5">Fine</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {group.loans.map((loan) => (
                                    <tr key={loan.id}>
                                        <td className="py-2 pr-3">
                                            <span className="font-medium text-slate-800">{loan.member}</span>
                                            <span className="block font-mono text-[10px] text-slate-400">{loan.member_code}</span>
                                        </td>
                                        <td className="py-2 pr-3 text-slate-600">
                                            {loan.book}
                                            <span className="block font-mono text-[10px] text-slate-400">{loan.barcode}</span>
                                        </td>
                                        <td className="py-2 pr-3 text-slate-600">{formatDate(loan.due_at)}</td>
                                        <td className="py-2 pr-3 text-rose-600">{loan.days_late}</td>
                                        <td className="py-2 text-slate-600">{formatCurrency(loan.fine_estimate)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Card>
                ))
            )}
        </AppLayout>
    );
}
