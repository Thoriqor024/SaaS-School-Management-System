import { Link } from '@inertiajs/react';
import { ArrowLeft, BookOpen } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, EmptyState, PageHeader, StatusBadge } from '../../Components/ui';
import { formatCurrency, formatDate, formatNumber, titleCase } from '../../lib/format';

export default function BookDetail({ book, active_loans, history, can_manage }) {
    return (
        <AppLayout title={book.title}>
            <PageHeader title={book.title} description={`${book.author ?? 'Unknown author'} · ${book.category ?? 'Uncategorised'}`}>
                <Link href="/library/books" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Catalog
                </Link>
                {can_manage && (
                    <Link href={`/library/books/${book.id}/edit`} className="btn-secondary">Edit book</Link>
                )}
                <Link href={`/library/books/${book.id}/label`} className="btn-secondary">Print label</Link>
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <Card>
                    <CardHeader title="Bibliographic details" />
                    <dl className="grid grid-cols-2 gap-x-4 gap-y-3 p-4 text-sm sm:grid-cols-3 sm:p-5">
                        <Detail label="Barcode" value={book.barcode} mono />
                        <Detail label="ISBN" value={book.isbn} mono />
                        <Detail label="Publisher" value={book.publisher} />
                        <Detail label="Published" value={book.published_year} />
                        <Detail label="Language" value={book.language} />
                        <Detail label="Shelf" value={book.shelf_location} />
                        <Detail label="Category" value={book.category} />
                        <Detail label="Branch" value={book.branch} />
                    </dl>
                    {book.description && <p className="px-4 pb-4 text-xs leading-relaxed text-slate-500 sm:px-5">{book.description}</p>}
                </Card>

                <Card>
                    <CardHeader title="Stock" />
                    <div className="space-y-3 p-4 sm:p-5">
                        <div className="flex items-baseline justify-between">
                            <span className="text-xs text-slate-500">Available</span>
                            <span className="text-2xl font-bold text-slate-900">{formatNumber(book.available_copies)}</span>
                        </div>
                        <div className="flex items-baseline justify-between">
                            <span className="text-xs text-slate-500">Total copies</span>
                            <span className="text-sm font-semibold text-slate-700">{formatNumber(book.total_copies)}</span>
                        </div>
                        <div className="h-1.5 overflow-hidden rounded-full bg-slate-100">
                            <div
                                className="h-full rounded-full bg-violet-500"
                                style={{ width: `${book.total_copies ? (book.available_copies / book.total_copies) * 100 : 0}%` }}
                            />
                        </div>
                        {active_loans.length > 0 && <Badge tone="amber">{active_loans.length} on loan</Badge>}
                    </div>
                </Card>
            </div>

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Currently on loan" description="Who is holding this title right now." />
                {active_loans.length === 0 ? (
                    <EmptyState icon={BookOpen} title="No active loans" description="Every copy is on the shelf." />
                ) : (
                    <LoanTable rows={active_loans} showDue />
                )}
            </Card>

            <Card className="mt-4 overflow-hidden">
                <CardHeader title="Loan history" description="Last 50 loans, including condition, fines and the staff member who handled each step." />
                {history.length === 0 ? (
                    <EmptyState icon={BookOpen} title="No loans recorded" description="This title has not been borrowed yet." />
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
                        <th className="px-4 py-2.5 sm:px-5">Member</th>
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
                                <span className="font-medium text-slate-800">{loan.member}</span>
                                <span className="block font-mono text-[10px] text-slate-400">{loan.member_code}</span>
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
