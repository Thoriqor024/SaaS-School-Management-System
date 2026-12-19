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
import { enumLabel, formatDate, formatNumber } from '../../lib/format';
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
        <AppLayout title="Pindai & cari">
            <PageHeader
                title="Pindai &amp; cari"
                description="Pindai barcode buku dengan kamera atau pemindai USB, lalu pindai kartu anggota untuk meminjamkan atau mengembalikan."
            >
                <Link href="/library/books" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Katalog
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
                            placeholder="Pindai atau ketik kode buku, ISBN, kartu anggota, atau aset"
                            className="input pl-9 font-mono text-sm"
                            autoComplete="off"
                        />
                    </div>
                    <div className="flex gap-2">
                        <button type="submit" className="btn-primary">
                            <Search className="h-4 w-4" /> Cari
                        </button>
                        <button
                            type="button"
                            onClick={() => setScanning((open) => !open)}
                            className="btn-secondary"
                            aria-pressed={scanning}
                        >
                            {scanning ? <CameraOff className="h-4 w-4" /> : <Camera className="h-4 w-4" />}
                            {scanning ? 'Hentikan kamera' : 'Pindai dengan kamera'}
                        </button>
                    </div>
                </form>
            </Card>

            {scanning && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader
                        title="Pemindai kamera"
                        description="Arahkan kamera belakang ke barcode buku, label perpustakaan, atau kartu anggota."
                    />
                    <Suspense fallback={<p className="p-5 text-xs text-slate-500">Memuat pemindai kamera…</p>}>
                        <BarcodeScanner onDetected={handleDetected} onStop={() => setScanning(false)} />
                    </Suspense>
                </Card>
            )}

            {code !== '' && (
                <div className="mt-4 flex flex-wrap items-center gap-2">
                    <span className="text-xs font-medium text-slate-500">Kode dipindai</span>
                    <span className="font-mono text-xs text-slate-800">{code}</span>
                    {isbn ? (
                        <Badge tone="violet">Barcode ISBN · {isbn}</Badge>
                    ) : members.length > 0 ? (
                        <Badge tone="sky">Kartu anggota</Badge>
                    ) : (
                        <Badge tone="slate">Kode perpustakaan / aset</Badge>
                    )}
                </div>
            )}

            {canManageBooks && (matchedBook || matchedMember) && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader
                        title="Meja sirkulasi"
                        description="Kirim ulang aman: buku dan anggota yang sama tidak pernah membuat pinjaman kedua."
                        action={
                            <button type="button" onClick={clearSelection} className="btn-ghost btn-sm">
                                Bersihkan
                            </button>
                        }
                    />
                    <div className="grid gap-4 p-4 sm:p-5 lg:grid-cols-2">
                        <div className="rounded-xl border border-slate-200 p-3.5">
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Buku</p>

                            {matchedBook ? (
                                <>
                                    <p className="mt-1 text-sm font-semibold text-slate-900">{matchedBook.title}</p>
                                    <p className="text-[11px] text-slate-500">
                                        {matchedBook.author ?? 'Penulis tidak diketahui'} · <span className="font-mono">{matchedBook.barcode}</span>
                                    </p>
                                    <div className="mt-2 flex flex-wrap items-center gap-2">
                                        <Badge tone={matchedBook.available_copies > 0 ? 'emerald' : 'rose'}>
                                            {formatNumber(matchedBook.available_copies)} / {formatNumber(matchedBook.total_copies)} tersedia
                                        </Badge>
                                        {matchedBook.shelf_location && <Badge tone="slate">Rak {matchedBook.shelf_location}</Badge>}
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
                                            Sedang dipinjam
                                        </p>
                                        {activeLoans.length === 0 ? (
                                            <p className="mt-1 text-[11px] text-slate-500">Tidak ada pinjaman aktif untuk judul ini.</p>
                                        ) : (
                                            <ul className="mt-1 divide-y divide-slate-100">
                                                {activeLoans.map((loan) => (
                                                    <li key={loan.id} className="flex items-center justify-between gap-2 py-1.5">
                                                        <div className="min-w-0">
                                                            <p className="truncate text-xs font-medium text-slate-800">{loan.member}</p>
                                                            <p className="truncate text-[10px] text-slate-500">
                                                                {loan.member_code} · jatuh tempo {formatDate(loan.due_at)}
                                                                {loan.overdue ? ' · terlambat' : ''}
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
                                                            Kembalikan
                                                        </button>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </>
                            ) : (
                                <p className="mt-2 text-xs text-slate-500">
                                    Pindai barcode pada buku atau label perpustakaannya untuk memilih judul.
                                </p>
                            )}
                        </div>

                        <div className="rounded-xl border border-slate-200 p-3.5">
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Anggota</p>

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
                                            {formatNumber(matchedMember.active_loans)} / {formatNumber(matchedMember.max_loans)} pinjaman terpakai
                                        </Badge>
                                        {matchedMember.classroom && <Badge tone="slate">{matchedMember.classroom}</Badge>}
                                        {matchedMember.expires_at && (
                                            <Badge tone={memberExpired ? 'rose' : 'slate'}>Berlaku sampai {formatDate(matchedMember.expires_at)}</Badge>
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
                                            Keanggotaan kedaluwarsa — perpanjang sebelum meminjamkan.
                                        </p>
                                    )}
                                    {matchedMember.status !== 'active' && (
                                        <p className="mt-2 flex items-start gap-1.5 text-[11px] text-rose-600">
                                            <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                            Keanggotaan {enumLabel(matchedMember.status)} — peminjaman diblokir.
                                        </p>
                                    )}
                                </>
                            ) : (
                                <p className="mt-2 flex items-start gap-1.5 text-xs text-slate-500">
                                    <UserRound className="mt-0.5 h-4 w-4 shrink-0 text-slate-400" />
                                    Pindai QR kartu anggota, kode anggota (LIB-…), atau NISN siswa untuk memilih peminjam.
                                </p>
                            )}

                            <div className="mt-3 border-t border-slate-100 pt-3">
                                <label htmlFor="due-date" className="label">
                                    Jatuh tempo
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
                                    Pinjamkan
                                </button>

                                {matchedBook && matchedBook.available_copies < 1 && (
                                    <p className="mt-2 text-[11px] text-rose-600">Tidak ada eksemplar tersedia — kembalikan satu dulu.</p>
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
                    <Loader2 className="h-4 w-4 animate-spin" /> Mencari ISBN {isbn} online…
                </Card>
            )}

            {code !== '' && !hasResults && members.length === 0 && ['idle', 'missing', 'error'].includes(lookupState.status) && (
                <Card className="mt-4">
                    <EmptyState
                        icon={ScanLine}
                        title={`Tidak ada catatan katalog yang cocok dengan “${code}”`}
                        description={
                            lookupState.status === 'error'
                                ? 'Pencarian ISBN online sedang tidak tersedia. Anda tetap bisa menambahkan buku secara manual.'
                                : isbn
                                  ? 'ISBN ini tidak ada di katalog dan tidak ada metadata online yang ditemukan. Anda tetap bisa menambahkannya secara manual.'
                                  : 'Periksa kodenya, atau cari judulnya di katalog.'
                        }
                    />
                    {isbn && canManageBooks && (
                        <div className="border-t border-slate-100 p-4">
                            <Link href={`/library/books/create?isbn=${isbn}`} className="btn-primary btn-sm">
                                <BookPlus className="h-4 w-4" /> Tambahkan ISBN {isbn} ke katalog
                            </Link>
                        </div>
                    )}
                </Card>
            )}

            {books.length === 0 && meta && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader title="Detail buku ditemukan" description={`${meta.source} · ISBN ${meta.isbn}`} />
                    <div className="flex flex-col gap-4 p-4 sm:flex-row sm:p-5">
                        {meta.cover_url ? (
                            <img
                                src={meta.cover_url}
                                alt={`Sampul ${meta.title}`}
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
                            <p className="mt-0.5 text-xs text-slate-500">{meta.author ?? 'Penulis tidak diketahui'}</p>

                            <dl className="mt-3 grid grid-cols-2 gap-x-4 gap-y-1.5 text-xs">
                                <Detail label="Penerbit" value={meta.publisher} />
                                <Detail label="Tahun" value={meta.published_year} />
                                <Detail label="Halaman" value={meta.pages} />
                                <Detail label="ISBN" value={meta.isbn} mono />
                                {meta.subjects?.length > 0 && (
                                    <Detail label="Subjek" value={meta.subjects.join(', ')} className="col-span-2" />
                                )}
                            </dl>

                            {meta.description && (
                                <p className="mt-3 text-xs leading-relaxed text-slate-500">{meta.description}</p>
                            )}

                            <div className="mt-4 flex flex-wrap gap-2">
                                {canManageBooks && (
                                    <Link href={`/library/books/create?isbn=${meta.isbn}`} className="btn-primary btn-sm">
                                        <BookPlus className="h-4 w-4" /> Tambahkan ke katalog dengan detail ini
                                    </Link>
                                )}
                                <a
                                    href={`https://openlibrary.org/isbn/${meta.isbn}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="btn-secondary btn-sm"
                                >
                                    Lihat catatan sumber
                                </a>
                            </div>
                        </div>
                    </div>
                </Card>
            )}

            {books.length > 0 && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader title="Buku perpustakaan" description={`${books.length} kecocokan untuk ${code}`} />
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
                                            {book.author ?? 'Penulis tidak diketahui'} · {book.category ?? 'Tanpa kategori'} · {book.branch ?? 'Tanpa cabang'}
                                        </p>
                                        <p className="font-mono text-[10px] text-slate-400">
                                            {book.barcode}
                                            {book.isbn ? ` · ISBN ${book.isbn}` : ''}
                                            {book.shelf_location ? ` · Rak ${book.shelf_location}` : ''}
                                        </p>
                                    </div>
                                </div>
                                <div className="flex items-center gap-2 pl-11 sm:pl-0">
                                    <Badge tone={book.available_copies > 0 ? 'emerald' : 'rose'}>
                                        {formatNumber(book.available_copies)} / {formatNumber(book.total_copies)} tersedia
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
                    <CardHeader title="Aset" description={`${assets.length} kecocokan untuk ${code}`} />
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
                                            {asset.category ?? 'Tanpa kategori'} · {asset.branch ?? 'Tanpa cabang'} · {formatNumber(asset.quantity)} {asset.unit}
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
                    Tips: aplikasi pemindai USB menambahkan Enter, jadi kolom langsung mengirim dan pemindai kamera membaca kode
                    langsung dari buku atau kartu anggota. Meminjamkan dan mengembalikan aman diulang — pindaian ganda tidak pernah menduplikasi pinjaman.
                    Pemindaian kamera membutuhkan HTTPS atau localhost.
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
