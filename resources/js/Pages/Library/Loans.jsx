import { router, useForm } from '@inertiajs/react';
import { AlertTriangle, Ban, BookMarked, CheckCircle2, Loader2, Plus, RotateCw, ScanLine, Trash2, Wallet } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Pagination,
    SearchInput,
    Select,
    StatusBadge,
    confirmDelete,
} from '../../Components/ui';
import { useCan } from '../../lib/auth';
import { enumLabel, formatCurrency, formatDate, formatNumber } from '../../lib/format';
import { newIdempotencyKey } from '../../lib/idempotency';

export default function Loans({ loans, books, members, filters, statuses, counts, default_due_date }) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [overdueOnly, setOverdueOnly] = useState(Boolean(filters.overdue));
    const [issuing, setIssuing] = useState(false);
    const [returning, setReturning] = useState(null);
    const [losing, setLosing] = useState(null);
    const renewKey = useRef(newIdempotencyKey());

    const renew = (loan) => {
        router.post(
            `/library/loans/${loan.id}/renew`,
            { idempotency_key: renewKey.current },
            {
                preserveScroll: true,
                onSuccess: () => {
                    renewKey.current = newIdempotencyKey();
                },
            }
        );
    };

    const apply = (overrides = {}) => {
        router.get(
            '/library/loans',
            { ...filters, search, status, overdue: overdueOnly ? 1 : '', ...overrides },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const columns = [
        {
            key: 'book',
            label: 'Buku',
            render: (loan) => (
                <div className="min-w-0">
                    <p className="truncate font-medium text-slate-800">{loan.book}</p>
                    <p className="flex items-center gap-1 text-[11px] text-slate-500">
                        <ScanLine className="h-3 w-3" /> {loan.barcode}
                    </p>
                </div>
            ),
        },
        {
            key: 'member',
            label: 'Anggota',
            render: (loan) => (
                <div>
                    <p className="text-slate-700">{loan.member}</p>
                    <p className="text-[11px] text-slate-500">{loan.member_code} · {enumLabel(loan.member_type)}</p>
                </div>
            ),
        },
        { key: 'borrowed_at', label: 'Dipinjam', render: (loan) => <span className="text-xs text-slate-600">{formatDate(loan.borrowed_at)}</span> },
        {
            key: 'due_at',
            label: 'Jatuh tempo',
            render: (loan) => (
                <span className={`text-xs ${loan.status === 'overdue' ? 'font-semibold text-rose-600' : 'text-slate-600'}`}>
                    {formatDate(loan.due_at)}
                </span>
            ),
        },
        {
            key: 'returned_at',
            label: 'Dikembalikan',
            render: (loan) => <span className="text-xs text-slate-500">{loan.returned_at ? formatDate(loan.returned_at) : '—'}</span>,
        },
        { key: 'status', label: 'Status', render: (loan) => <StatusBadge value={loan.status} /> },
        {
            key: 'fine',
            label: 'Denda',
            render: (loan) =>
                loan.fine > 0 ? (
                    <Badge tone={loan.fine_paid ? 'emerald' : 'rose'}>
                        {formatCurrency(loan.fine)}{loan.fine_paid ? ' lunas' : ''}
                    </Badge>
                ) : (
                    <span className="text-xs text-slate-400">—</span>
                ),
        },
        {
            key: 'recorded_by',
            label: 'Dicatat oleh',
            render: (loan) => <span className="text-xs text-slate-500">{loan.recorded_by ?? '—'}</span>,
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (loan) => (
                <div className="flex items-center justify-end gap-1">
                    {can('library.manage') && ['borrowed', 'overdue'].includes(loan.status) && (
                        <>
                            <button
                                type="button"
                                onClick={() => setReturning(loan)}
                                className="inline-flex items-center gap-1 rounded-lg bg-emerald-50 px-2 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-100"
                            >
                                <CheckCircle2 className="h-3.5 w-3.5" /> Kembalikan
                            </button>
                            {loan.renewable && (
                                <button
                                    type="button"
                                    onClick={() => renew(loan)}
                                    title="Perpanjang pinjaman"
                                    className="rounded-lg p-1.5 text-slate-500 hover:bg-sky-50 hover:text-sky-700"
                                >
                                    <RotateCw className="h-4 w-4" />
                                </button>
                            )}
                            <button
                                type="button"
                                onClick={() => setLosing(loan)}
                                title="Tandai hilang"
                                className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                            >
                                <Ban className="h-4 w-4" />
                            </button>
                        </>
                    )}
                    {can('library.manage') && loan.fine > 0 && !loan.fine_paid && (
                        <button
                            type="button"
                            onClick={() => router.post(`/library/loans/${loan.id}/fine`, {}, { preserveScroll: true })}
                            title="Tandai denda lunas"
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-emerald-50 hover:text-emerald-700"
                        >
                            <Wallet className="h-4 w-4" />
                        </button>
                    )}
                    {can('library.manage') && (
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/library/loans/${loan.id}`, 'Hapus catatan pinjaman ini?')}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Pinjaman">
            <PageHeader title="Peminjaman & pengembalian" description="Pinjamkan buku, pantau jatuh tempo, dan kembalikan eksemplar ke rak.">
                {can('library.manage') && (
                    <button type="button" onClick={() => setIssuing(true)} className="btn-primary">
                        <Plus className="h-4 w-4" /> Pinjamkan buku
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Pinjaman aktif" value={counts.active} icon={BookMarked} />
                <Tile label="Terlambat" value={counts.overdue} icon={AlertTriangle} tone="rose" />
                <Tile label="Dikembalikan bulan ini" value={counts.returned_this_month} icon={CheckCircle2} tone="emerald" />
                <Tile label="Total catatan" value={counts.total} icon={BookMarked} tone="violet" />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <SearchInput value={search} onChange={setSearch} placeholder="Cari buku, anggota, kode…" className="sm:max-w-xs" />
                    <Select
                        value={status}
                        onChange={(event) => {
                            setStatus(event.target.value);
                            apply({ status: event.target.value });
                        }}
                        className="sm:max-w-[12rem]"
                    >
                        <option value="">Semua status</option>
                        {statuses.map((item) => (
                            <option key={item} value={item}>{enumLabel(item)}</option>
                        ))}
                    </Select>
                    <button
                        type="button"
                        onClick={() => {
                            setOverdueOnly(!overdueOnly);
                            apply({ overdue: !overdueOnly ? 1 : '' });
                        }}
                        className={`btn-sm inline-flex items-center gap-1.5 rounded-lg border px-3 py-2 text-xs font-medium ${
                            overdueOnly ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-slate-300 bg-white text-slate-600'
                        }`}
                    >
                        <AlertTriangle className="h-3.5 w-3.5" /> Hanya terlambat
                    </button>
                </div>

                <DataTable
                    columns={columns}
                    rows={loans.data}
                    empty={<EmptyState icon={BookMarked} title="Belum ada pinjaman" description="Pinjamkan buku ke anggota untuk memulai sirkulasi." />}
                />

                <Pagination paginator={loans} />
            </Card>

            {issuing && <IssueModal books={books} members={members} defaultDue={default_due_date} onClose={() => setIssuing(false)} />}
            {returning && <ReturnModal loan={returning} onClose={() => setReturning(null)} />}
            {losing && <LostModal loan={losing} onClose={() => setLosing(null)} />}
        </AppLayout>
    );
}

function Tile({ label, value, icon: Icon, tone = 'indigo' }) {
    const tones = {
        indigo: 'bg-brand-50 text-brand-600',
        rose: 'bg-rose-50 text-rose-600',
        emerald: 'bg-emerald-50 text-emerald-600',
        violet: 'bg-violet-50 text-violet-600',
    };

    return (
        <div className="card flex items-center gap-3 p-3.5">
            <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${tones[tone]}`}>
                <Icon className="h-4 w-4" />
            </span>
            <div>
                <p className="text-lg font-bold leading-tight text-slate-900">{formatNumber(value)}</p>
                <p className="text-[11px] text-slate-500">{label}</p>
            </div>
        </div>
    );
}

function IssueModal({ books, members, defaultDue, onClose }) {
    const today = new Date().toISOString().slice(0, 10);
    const due = defaultDue || new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10);
    const key = useRef(newIdempotencyKey());

    const { data, setData, post, processing, errors } = useForm({
        book_id: '',
        library_member_id: '',
        borrowed_at: today,
        due_at: due,
        notes: '',
        idempotency_key: key.current,
    });

    const selectedMember = useMemo(() => members.find((member) => member.id === data.library_member_id), [members, data.library_member_id]);

    const submit = (event) => {
        event.preventDefault();
        post('/library/loans', {
            onSuccess: () => {
                key.current = newIdempotencyKey();
                onClose();
            },
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title="Pinjamkan buku"
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="issue-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <BookMarked className="h-4 w-4" />}
                        Pinjamkan buku
                    </button>
                </div>
            }
        >
            <form id="issue-form" onSubmit={submit} className="space-y-4">
                <Field label="Buku" required error={errors.book_id}>
                    <Select value={data.book_id} onChange={(e) => setData('book_id', e.target.value)} required>
                        <option value="">Pilih buku yang tersedia</option>
                        {books.map((book) => (
                            <option key={book.id} value={book.id}>
                                {book.title} · {book.available_copies} tersedia
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    label="Anggota"
                    required
                    error={errors.library_member_id}
                    hint={selectedMember ? `${selectedMember.active_loans} dari ${selectedMember.max_loans} pinjaman bersamaan terpakai.` : undefined}
                >
                    <Select value={data.library_member_id} onChange={(e) => setData('library_member_id', e.target.value)} required>
                        <option value="">Pilih anggota</option>
                        {members.map((member) => (
                            <option key={member.id} value={member.id}>{member.label}</option>
                        ))}
                    </Select>
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Dipinjam" required error={errors.borrowed_at}>
                        <Input type="date" value={data.borrowed_at} onChange={(e) => setData('borrowed_at', e.target.value)} />
                    </Field>
                    <Field label="Jatuh tempo" required error={errors.due_at}>
                        <Input type="date" value={data.due_at} onChange={(e) => setData('due_at', e.target.value)} />
                    </Field>
                </div>
                <Field label="Catatan" error={errors.notes}>
                    <Input value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </Field>
                <Badge tone="violet">Tips: pindai barcode buku di meja sirkulasi untuk memilih judul dengan cepat.</Badge>
                <p className="text-[11px] leading-relaxed text-slate-500">
                    Meminjamkan eksemplar kedua dari judul yang sama? Kirim lagi dengan percobaan baru — duplikat hanya digabung saat
                    percobaan yang sama diulang.
                </p>
            </form>
        </Modal>
    );
}

function ReturnModal({ loan, onClose }) {
    const { data, setData, post, processing, errors } = useForm({ condition: 'good' });

    const submit = (event) => {
        event.preventDefault();
        post(`/library/loans/${loan.id}/return`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={`Kembalikan “${loan.book}”`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="return-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <CheckCircle2 className="h-4 w-4" />}
                        Tandai dikembalikan
                    </button>
                </div>
            }
        >
            <form id="return-form" onSubmit={submit} className="space-y-4">
                <p className="text-xs text-slate-500">
                    Jatuh tempo {formatDate(loan.due_at)}. Denda keterlambatan dihitung dari kebijakan pinjaman dan dicatat pada pinjaman.
                </p>
                <Field label="Kondisi saat kembali" error={errors.condition}>
                    <Select value={data.condition} onChange={(event) => setData('condition', event.target.value)}>
                        <option value="good">Baik — kembali ke rak</option>
                        <option value="damaged">Rusak — catat kondisinya</option>
                    </Select>
                </Field>
                {loan.days_late > 0 && <Badge tone="rose">{loan.days_late} hari terlambat</Badge>}
            </form>
        </Modal>
    );
}

function LostModal({ loan, onClose }) {
    const { data, setData, post, processing, errors } = useForm({ replacement_cost: '', notes: '' });

    const submit = (event) => {
        event.preventDefault();
        post(`/library/loans/${loan.id}/lost`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={`Tandai “${loan.book}” hilang`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="lost-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Ban className="h-4 w-4" />}
                        Tandai hilang
                    </button>
                </div>
            }
        >
            <form id="lost-form" onSubmit={submit} className="space-y-4">
                <p className="text-xs text-slate-500">
                    Eksemplar tidak kembali ke stok. Biaya penggantian dicatat sebagai denda belum lunas untuk {loan.member}.
                </p>
                <Field label="Biaya penggantian" required error={errors.replacement_cost}>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.replacement_cost}
                        onChange={(event) => setData('replacement_cost', event.target.value)}
                        placeholder="mis. 75000"
                    />
                </Field>
                <Field label="Catatan" error={errors.notes}>
                    <Input value={data.notes} onChange={(event) => setData('notes', event.target.value)} placeholder="Opsional" />
                </Field>
            </form>
        </Modal>
    );
}
