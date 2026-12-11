import { Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BookCheck,
    BookOpen,
    BookPlus,
    Boxes,
    CalendarDays,
    Camera,
    CameraOff,
    Loader2,
    RotateCcw,
    ScanLine,
    Search,
    UserRound,
} from 'lucide-react';
import { Suspense, lazy, useEffect, useRef, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, EmptyState, PageHeader, StatusBadge } from '../../Components/ui';
import { formatDate, formatNumber } from '../../lib/format';
import { newIdempotencyKey } from '../../lib/idempotency';

const BarcodeScanner = lazy(() => import('../../Components/BarcodeScanner'));

function isoDate(offsetDays = 0) {
    const date = new Date();
    date.setDate(date.getDate() + offsetDays);

    return date.toISOString().slice(0, 10);
}

export default function Scan({ code, isbn, matched_type: matchedType, books, members, assets, default_due_date: defaultDueDate, canManageBooks, canManageAssets }) {
    const { errors = {} } = usePage().props;
    const [value, setValue] = useState(code ?? '');
    const [scanning, setScanning] = useState(false);
    const [lookupState, setLookupState] = useState({ status: 'idle', data: null });
    const [pickedBook, setPickedBook] = useState(null);
    const [pickedMember, setPickedMember] = useState(null);
    const [dueDate, setDueDate] = useState(() => defaultDueDate ?? isoDate(14));
    const [posting, setPosting] = useState(false);
    const [returningId, setReturningId] = useState(null);
    const issueKey = useRef(newIdempotencyKey());
    const input = useRef(null);

    useEffect(() => {
        input.current?.focus();
    }, []);

    // Keep the other half of the transaction when a book and a member card are
    // scanned one after the other; a scan that matches nothing starts over.
    useEffect(() => {
        if (!code) {
            setPickedBook(null);
            setPickedMember(null);

            return;
        }

        if (matchedType === 'book') {
            setPickedBook(books[0] ?? null);
        } else if (matchedType === 'member') {
            setPickedMember(members[0] ?? null);
        } else {
            setPickedBook(null);
            setPickedMember(null);
        }
        // Arrays are refreshed by Inertia after every circulation action.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [code, matchedType, books, members]);

    // ISBN metadata is fetched after the page renders so a slow provider never
    // blocks the scan result for a book that is already in the catalog.
    useEffect(() => {
        if (!isbn || books.length > 0) {
            setLookupState({ status: 'idle', data: null });

            return undefined;
        }

        const controller = new AbortController();
        setLookupState({ status: 'loading', data: null });

        fetch(`/library/isbn-lookup?isbn=${encodeURIComponent(isbn)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error('ISBN lookup failed'))))
            .then((payload) =>
                setLookupState({
                    status: payload.metadata ? 'found' : 'missing',
                    data: payload.metadata ?? null,
                })
            )
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    setLookupState({ status: 'error', data: null });
                }
            });

        return () => controller.abort();
    }, [isbn, code, books.length]);

    const lookup = (raw) => {
        const next = (raw ?? '').trim();

        router.get('/library/scan', next ? { code: next } : {}, { preserveState: true, preserveScroll: true });
    };

    const submit = (event) => {
        event.preventDefault();
        lookup(value);
    };

    const handleDetected = (detected) => {
        setScanning(false);
        setValue(detected);
        lookup(detected);
    };

    const hasResults = books.length > 0 || assets.length > 0;
    const meta = lookupState.data;

    const matchedBook = pickedBook ?? books[0] ?? null;
    const matchedMember = pickedMember ?? members[0] ?? null;
    const activeLoans = matchedBook?.active_loans ?? [];
    const memberExpired = Boolean(matchedMember?.expires_at && matchedMember.expires_at < isoDate());
    const memberBlocked = Boolean(matchedMember && (matchedMember.status !== 'active' || memberExpired));
    const canIssue = Boolean(
        canManageBooks && matchedBook && matchedMember && !memberBlocked && matchedBook.available_copies > 0
    );

    const clearSelection = () => {
        setPickedBook(null);
        setPickedMember(null);
        setValue('');
        router.get('/library/scan', {}, { preserveState: true, preserveScroll: true, replace: true });
    };

    const issue = () => {
        if (!canIssue || posting) return;

        setPosting(true);
        router.post(
            '/library/loans',
            {
                book_id: matchedBook.id,
                library_member_id: matchedMember.id,
                borrowed_at: isoDate(),
                due_at: dueDate,
                idempotency_key: issueKey.current,
            },
            {
                preserveScroll: true,
                onFinish: () => setPosting(false),
                onSuccess: () => {
                    issueKey.current = newIdempotencyKey();
                },
            }
        );
    };

    const returnLoan = (loan) => {
        if (returningId) return;

        setReturningId(loan.id);
        router.post(`/library/loans/${loan.id}/return`, {}, {
            preserveScroll: true,
            onFinish: () => setReturningId(null),
        });
    };

    return (
        <AppLayout title="Scan & lookup">
            <PageHeader
                title="Scan &amp; lookup"
                description="Scan a book barcode with the camera or a USB scanner, then scan the member card to issue or return it."
            >
                <Link href="/library/books" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Catalog
                </Link>
            </PageHeader>

            <Card>
                <form onSubmit={submit} className="flex flex-col gap-2 p-4 sm:flex-row sm:p-5">
                    <div className="relative flex-1">
                        <ScanLine className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            ref={input}
                            value={value}
                            onChange={(event) => setValue(event.target.value)}
                            placeholder="Scan or type a book, ISBN, member card or asset code"
                            className="input pl-9 font-mono text-sm"
                            autoComplete="off"
                        />
                    </div>
                    <div className="flex gap-2">
                        <button type="submit" className="btn-primary">
                            <Search className="h-4 w-4" /> Look up
                        </button>
                        <button
                            type="button"
                            onClick={() => setScanning((open) => !open)}
                            className="btn-secondary"
                            aria-pressed={scanning}
                        >
                            {scanning ? <CameraOff className="h-4 w-4" /> : <Camera className="h-4 w-4" />}
                            {scanning ? 'Stop camera' : 'Scan with camera'}
                        </button>
                    </div>
                </form>
            </Card>

            {scanning && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader
                        title="Camera scanner"
                        description="Point the rear camera at the book barcode, the library label or a member card."
                    />
                    <Suspense fallback={<p className="p-5 text-xs text-slate-500">Loading camera scanner…</p>}>
                        <BarcodeScanner onDetected={handleDetected} onStop={() => setScanning(false)} />
                    </Suspense>
                </Card>
            )}

            {code !== '' && (
                <div className="mt-4 flex flex-wrap items-center gap-2">
                    <span className="text-xs font-medium text-slate-500">Scanned code</span>
                    <span className="font-mono text-xs text-slate-800">{code}</span>
                    {isbn ? (
                        <Badge tone="violet">ISBN barcode · {isbn}</Badge>
                    ) : members.length > 0 ? (
                        <Badge tone="sky">Member card</Badge>
                    ) : (
                        <Badge tone="slate">Library / asset code</Badge>
                    )}
                </div>
            )}

            {canManageBooks && (matchedBook || matchedMember) && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader
                        title="Circulation desk"
                        description="Repeated submits are safe: the same book and member never create a second loan."
                        action={
                            <button type="button" onClick={clearSelection} className="btn-ghost btn-sm">
                                Clear
                            </button>
                        }
                    />
                    <div className="grid gap-4 p-4 sm:p-5 lg:grid-cols-2">
                        <div className="rounded-xl border border-slate-200 p-3.5">
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Book</p>

                            {matchedBook ? (
                                <>
                                    <p className="mt-1 text-sm font-semibold text-slate-900">{matchedBook.title}</p>
                                    <p className="text-[11px] text-slate-500">
                                        {matchedBook.author ?? 'Unknown author'} · <span className="font-mono">{matchedBook.barcode}</span>
                                    </p>
                                    <div className="mt-2 flex flex-wrap items-center gap-2">
                                        <Badge tone={matchedBook.available_copies > 0 ? 'emerald' : 'rose'}>
                                            {formatNumber(matchedBook.available_copies)} / {formatNumber(matchedBook.total_copies)} available
                                        </Badge>
                                        {matchedBook.shelf_location && <Badge tone="slate">Shelf {matchedBook.shelf_location}</Badge>}
                                    </div>

                                    {books.length > 1 && (
                                        <div className="mt-2 flex flex-wrap gap-1">
                                            {books.map((book) => (
                                                <button
                                                    key={book.id}
                                                    type="button"
                                                    onClick={() => setPickedBook(book)}
                                                    className={`rounded-lg px-2 py-1 text-[10px] font-medium ${
                                                        book.id === matchedBook.id
                                                            ? 'bg-violet-100 text-violet-700'
                                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                                    }`}
                                                >
                                                    {book.title}
                                                </button>
                                            ))}
                                        </div>
                                    )}

                                    <div className="mt-3 border-t border-slate-100 pt-2">
                                        <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                            Currently on loan
                                        </p>
                                        {activeLoans.length === 0 ? (
                                            <p className="mt-1 text-[11px] text-slate-500">No active loan for this title.</p>
                                        ) : (
                                            <ul className="mt-1 divide-y divide-slate-100">
                                                {activeLoans.map((loan) => (
                                                    <li key={loan.id} className="flex items-center justify-between gap-2 py-1.5">
                                                        <div className="min-w-0">
                                                            <p className="truncate text-xs font-medium text-slate-800">{loan.member}</p>
                                                            <p className="truncate text-[10px] text-slate-500">
                                                                {loan.member_code} · due {formatDate(loan.due_at)}
                                                                {loan.overdue ? ' · overdue' : ''}
                                                            </p>
                                                        </div>
                                                        <button
                                                            type="button"
                                                            onClick={() => returnLoan(loan)}
                                                            disabled={returningId === loan.id}
                                                            className="btn-secondary btn-sm shrink-0"
                                                        >
                                                            {returningId === loan.id ? (
                                                                <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                                            ) : (
                                                                <RotateCcw className="h-3.5 w-3.5" />
                                                            )}
                                                            Return
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </>
                            ) : (
                                <p className="mt-2 text-xs text-slate-500">
                                    Scan the barcode on the book or its library label to pick a title.
                                </p>
                            )}
                        </div>

                        <div className="rounded-xl border border-slate-200 p-3.5">
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Member</p>

                            {matchedMember ? (
                                <>
                                    <div className="mt-1 flex items-start justify-between gap-2">
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold text-slate-900">{matchedMember.name}</p>
                                            <p className="font-mono text-[11px] text-slate-500">{matchedMember.member_code}</p>
                                        </div>
                                        <StatusBadge value={matchedMember.status} />
                                    </div>
                                    <div className="mt-2 flex flex-wrap items-center gap-2">
                                        <Badge tone={matchedMember.active_loans >= matchedMember.max_loans ? 'amber' : 'slate'}>
                                            {formatNumber(matchedMember.active_loans)} / {formatNumber(matchedMember.max_loans)} loans used
                                        </Badge>
                                        {matchedMember.classroom && <Badge tone="slate">{matchedMember.classroom}</Badge>}
                                        {matchedMember.expires_at && (
                                            <Badge tone={memberExpired ? 'rose' : 'slate'}>Valid until {formatDate(matchedMember.expires_at)}</Badge>
                                        )}
                                    </div>

                                    {members.length > 1 && (
                                        <div className="mt-2 flex flex-wrap gap-1">
                                            {members.map((member) => (
                                                <button
                                                    key={member.id}
                                                    type="button"
                                                    onClick={() => setPickedMember(member)}
                                                    className={`rounded-lg px-2 py-1 text-[10px] font-medium ${
                                                        member.id === matchedMember.id
                                                            ? 'bg-sky-100 text-sky-700'
                                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                                    }`}
                                                >
                                                    {member.name}
                                                </button>
                                            ))}
                                        </div>
                                    )}

                                    {memberExpired && (
                                        <p className="mt-2 flex items-start gap-1.5 text-[11px] text-rose-600">
                                            <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                            Membership expired — renew it before lending.
                                        </p>
                                    )}
                                    {matchedMember.status !== 'active' && (
                                        <p className="mt-2 flex items-start gap-1.5 text-[11px] text-rose-600">
                                            <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                            Membership is {matchedMember.status} — lending is blocked.
                                        </p>
                                    )}
                                </>
                            ) : (
                                <p className="mt-2 flex items-start gap-1.5 text-xs text-slate-500">
                                    <UserRound className="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                                    Scan the member card QR, the member code (LIB-…) or a student NISN to choose who is borrowing.
                                </p>
                            )}

                            <div className="mt-3 border-t border-slate-100 pt-3">
                                <label htmlFor="due-date" className="label">
                                    Due date
                                </label>
                                <div className="relative">
                                    <CalendarDays className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="due-date"
                                        type="date"
                                        value={dueDate}
                                        onChange={(event) => setDueDate(event.target.value)}
                                        className="input pl-9"
                                    />
                                </div>
                                {errors.due_at && <p className="mt-1 text-[11px] text-rose-600">{errors.due_at}</p>}

                                <button
                                    type="button"
                                    onClick={issue}
                                    disabled={!canIssue || posting}
                                    className="btn-primary mt-3 w-full"
                                >
                                    {posting ? <Loader2 className="h-4 w-4 animate-spin" /> : <BookCheck className="h-4 w-4" />}
                                    Issue loan
                                </button>

                                {matchedBook && matchedBook.available_copies < 1 && (
                                    <p className="mt-2 text-[11px] text-rose-600">No copies available — return one first.</p>
                                )}
                                {errors.book_id && <p className="mt-1 text-[11px] text-rose-600">{errors.book_id}</p>}
                                {errors.library_member_id && <p className="mt-1 text-[11px] text-rose-600">{errors.library_member_id}</p>}
                            </div>
                        </div>
                    </div>
                </Card>
            )}

            {code !== '' && !hasResults && members.length === 0 && lookupState.status === 'loading' && (
                <Card className="mt-4 flex items-center gap-2 p-5 text-xs font-medium text-slate-500">
                    <Loader2 className="h-4 w-4 animate-spin" /> Looking up ISBN {isbn} online…
                </Card>
            )}

            {code !== '' && !hasResults && members.length === 0 && ['idle', 'missing', 'error'].includes(lookupState.status) && (
                <Card className="mt-4">
                    <EmptyState
                        icon={ScanLine}
                        title={`No catalog record matches “${code}”`}
                        description={
                            lookupState.status === 'error'
                                ? 'The online ISBN lookup is unavailable right now. You can still add the book manually.'
                                : isbn
                                  ? 'This ISBN is not in your catalog and no online metadata was found. You can still add it manually.'
                                  : 'Check the code, or search the catalog for the title.'
                        }
                    />
                    {isbn && canManageBooks && (
                        <div className="border-t border-slate-100 p-4">
                            <Link href={`/library/books/create?isbn=${isbn}`} className="btn-primary btn-sm">
                                <BookPlus className="h-4 w-4" /> Add ISBN {isbn} to the catalog
                            </Link>
                        </div>
                    )}
                </Card>
            )}

            {books.length === 0 && meta && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader title="Book details found" description={`${meta.source} · ISBN ${meta.isbn}`} />
                    <div className="flex flex-col gap-4 p-4 sm:flex-row sm:p-5">
                        {meta.cover_url ? (
                            <img
                                src={meta.cover_url}
                                alt={`Cover of ${meta.title}`}
                                className="h-44 w-32 shrink-0 self-start rounded-lg border border-slate-200 bg-slate-50 object-cover"
                                loading="lazy"
                            />
                        ) : (
                            <span className="flex h-44 w-32 shrink-0 items-center justify-center self-start rounded-lg border border-slate-200 bg-slate-50 text-slate-300">
                                <BookOpen className="h-8 w-8" />
                            </span>
                        )}

                        <div className="min-w-0 flex-1">
                            <p className="text-base font-semibold text-slate-900">{meta.title}</p>
                            <p className="mt-0.5 text-xs text-slate-500">{meta.author ?? 'Unknown author'}</p>

                            <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-1.5 text-xs">
                                <Detail label="Publisher" value={meta.publisher} />
                                <Detail label="Year" value={meta.published_year} />
                                <Detail label="Pages" value={meta.pages} />
                                <Detail label="ISBN" value={meta.isbn} mono />
                                {meta.subjects?.length > 0 && (
                                    <Detail label="Subjects" value={meta.subjects.join(', ')} className="col-span-2" />
                                )}
                            </dl>

                            {meta.description && (
                                <p className="mt-3 text-xs leading-relaxed text-slate-500">{meta.description}</p>
                            )}

                            <div className="mt-4 flex flex-wrap gap-2">
                                {canManageBooks && (
                                    <Link href={`/library/books/create?isbn=${meta.isbn}`} className="btn-primary btn-sm">
                                        <BookPlus className="h-4 w-4" /> Add to catalog with these details
                                    </Link>
                                )}
                                <a
                                    href={`https://openlibrary.org/isbn/${meta.isbn}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="btn-secondary btn-sm"
                                >
                                    View source record
                                </a>
                            </div>
                        </div>
                    </div>
                </Card>
            )}

            {books.length > 0 && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader title="Library books" description={`${books.length} match${books.length === 1 ? '' : 'es'} for ${code}`} />
                    <ul className="divide-y divide-slate-100">
                        {books.map((book) => (
                            <li key={book.id} className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <div className="flex min-w-0 items-start gap-2.5">
                                    <span className="flex h-9 w-8 shrink-0 items-center justify-center rounded bg-violet-50 text-violet-500">
                                        <BookOpen className="h-4 w-4" />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-slate-800">{book.title}</p>
                                        <p className="truncate text-[11px] text-slate-500">
                                            {book.author ?? 'Unknown author'} · {book.category ?? 'Uncategorised'} · {book.branch ?? 'No branch'}
                                        </p>
                                        <p className="font-mono text-[10px] text-slate-400">
                                            {book.barcode}
                                            {book.isbn ? ` · ISBN ${book.isbn}` : ''}
                                            {book.shelf_location ? ` · Shelf ${book.shelf_location}` : ''}
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2 pl-11 sm:pl-0">
                                    <Badge tone={book.available_copies > 0 ? 'emerald' : 'rose'}>
                                        {formatNumber(book.available_copies)} / {formatNumber(book.total_copies)} available
                                    </Badge>
                                    <Link href={`/library/books/${book.id}/label`} className="btn-secondary btn-sm">
                                        Label
                                    </Link>
                                    {canManageBooks && (
                                        <Link href={`/library/books/${book.id}/edit`} className="btn-secondary btn-sm">Edit</Link>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {assets.length > 0 && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader title="Assets" description={`${assets.length} match${assets.length === 1 ? '' : 'es'} for ${code}`} />
                    <ul className="divide-y divide-slate-100">
                        {assets.map((asset) => (
                            <li key={asset.id} className="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <div className="flex min-w-0 items-start gap-2.5">
                                    <span className="flex h-9 w-8 shrink-0 items-center justify-center rounded bg-amber-50 text-amber-600">
                                        <Boxes className="h-4 w-4" />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-slate-800">{asset.name}</p>
                                        <p className="truncate text-[11px] text-slate-500">
                                            {asset.category ?? 'Uncategorised'} · {asset.branch ?? 'No branch'} · {formatNumber(asset.quantity)} {asset.unit}
                                        </p>
                                        <p className="font-mono text-[10px] text-slate-400">{asset.asset_code}</p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2 pl-11 sm:pl-0">
                                    <StatusBadge value={asset.condition} />
                                    <StatusBadge value={asset.status} />
                                    <Link href={`/assets/${asset.id}/label`} className="btn-secondary btn-sm">Label</Link>
                                    {canManageAssets && (
                                        <Link href={`/assets/${asset.id}/edit`} className="btn-secondary btn-sm">Edit</Link>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {code === '' && (
                <Card className="mt-4 p-5 text-xs leading-relaxed text-slate-500">
                    Tip: a USB scanner appends Enter, so the field submits automatically and the camera scanner reads the code straight
                    from the book or the member card. Issuing and returning are safe to repeat — a double scan never duplicates a loan.
                    Camera scanning requires HTTPS or localhost.
                </Card>
            )}
        </AppLayout>
    );
}

function Detail({ label, value, mono = false, className = '' }) {
    if (value === null || value === undefined || value === '') return null;

    return (
        <div className={className}>
            <dt className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">{label}</dt>
            <dd className={mono ? 'font-mono text-slate-700' : 'text-slate-700'}>{value}</dd>
        </div>
    );
}
