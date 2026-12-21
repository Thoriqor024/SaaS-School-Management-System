import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Archive,
    BarChart3,
    Bell,
    BookMarked,
    BookOpen,
    Boxes,
    Building2,
    Bus,
    CalendarCheck,
    ChevronDown,
    ChevronRight,
    ClipboardCheck,
    ClipboardList,
    Contact,
    FileSpreadsheet,
    FileText,
    GraduationCap,
    HeartPulse,
    History,
    Home,
    Inbox,
    KeyRound,
    LayoutDashboard,
    LogOut,
    MapPin,
    Menu,
    MessageSquareWarning,
    Package,
    Pill,
    Plug,
    ScanLine,
    Search,
    Settings,
    ShieldCheck,
    Stethoscope,
    Syringe,
    Tags,
    Target,
    UsersRound,
    UtensilsCrossed,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { cx, formatDateTime, initials } from '../lib/format';

const NAV = [
    {
        label: 'Ringkasan',
        items: [
            { label: 'Dasbor', href: '/', icon: LayoutDashboard, permission: 'dashboard.view', exact: true, desc: 'Ringkasan data sekolah' },
            { label: 'Presensi saya', href: '/attendance/me', icon: CalendarCheck, requiresAttendance: true, desc: 'Catat masuk, pulang, dan izin' },
        ],
    },
    {
        label: 'Data inti',
        sections: [
            {
                label: 'Identitas',
                items: [
                    { label: 'Siswa', href: '/students', icon: GraduationCap, permission: 'students.view', desc: 'Data siswa dan riwayat' },
                    { label: 'Pegawai', href: '/employees', icon: UsersRound, permission: 'employees.view', desc: 'Data guru dan staf' },
                ],
            },
            {
                label: 'Sekolah & akses',
                items: [
                    { label: 'Sekolah & cabang', href: '/schools', icon: Building2, permission: 'schools.manage', desc: 'Profil sekolah dan cabang' },
                    { label: 'Akun masuk', href: '/access/users', icon: ShieldCheck, permission: 'users.manage', desc: 'Akun pengguna aplikasi' },
                    { label: 'Peran & hak akses', href: '/access/roles', icon: KeyRound, permission: 'users.manage', desc: 'Atur izin tiap peran' },
                ],
            },
        ],
    },
    {
        label: 'Operasional',
        sections: [
            {
                label: 'Aset & kendaraan',
                items: [
                    { label: 'Aset', href: '/assets', icon: Boxes, permission: 'assets.view', desc: 'Daftar aset sekolah' },
                    { label: 'Peminjaman aset', href: '/assets/loans', icon: Boxes, permission: 'assets.view', desc: 'Pinjam dan kembalikan aset' },
                    { label: 'Kategori aset', href: '/assets/categories', icon: Tags, permission: 'assets.view', desc: 'Kelompok aset' },
                    { label: 'Kendaraan', href: '/transport/vehicles', icon: Bus, permission: 'transport.view', desc: 'Data kendaraan operasional' },
                ],
            },
            {
                label: 'Koleksi perpustakaan',
                items: [
                    { label: 'Buku perpustakaan', href: '/library/books', icon: BookOpen, permission: 'library.view', desc: 'Katalog buku' },
                    { label: 'Impor buku', href: '/library/import', icon: FileSpreadsheet, permission: 'library.manage', desc: 'Impor dari Excel atau CSV' },
                    { label: 'Kategori buku', href: '/library/categories', icon: Tags, permission: 'library.view', desc: 'Kelompok buku' },
                    { label: 'Scan ISBN', href: '/library/scan', icon: ScanLine, permission: 'library.view', desc: 'Cari buku lewat barcode' },
                ],
            },
            {
                label: 'Sirkulasi',
                items: [
                    { label: 'Anggota perpustakaan', href: '/library/members', icon: Contact, permission: 'library.view', desc: 'Data anggota' },
                    { label: 'Pinjaman', href: '/library/loans', icon: BookMarked, permission: 'library.view', desc: 'Pinjam dan kembalikan buku' },
                    { label: 'Kunjungan perpustakaan', href: '/library/visits', icon: CalendarCheck, permission: 'library.view', desc: 'Log kunjungan anggota' },
                    { label: 'Tugas perpustakaan', href: '/library/tasks', icon: ClipboardList, permission: 'library.view', exact: true, desc: 'Daftar tugas pustakawan' },
                    { label: 'Pengingat', href: '/library/tasks/reminders', icon: Bell, permission: 'library.view', desc: 'Pengingat jatuh tempo' },
                    { label: 'Kebijakan', href: '/library/policy', icon: FileText, permission: 'library.view', desc: 'Aturan peminjaman' },
                ],
            },
            {
                label: 'Klinik',
                items: [
                    { label: 'Kunjungan klinik', href: '/clinic/visits', icon: Stethoscope, permission: 'clinic.view', desc: 'Catatan kunjungan' },
                    { label: 'Rekam medis', href: '/clinic/records', icon: HeartPulse, permission: 'clinic.view', desc: 'Riwayat kesehatan siswa' },
                    { label: 'Imunisasi', href: '/clinic/immunizations', icon: Syringe, permission: 'clinic.view', desc: 'Catatan vaksinasi' },
                    { label: 'Obat', href: '/clinic/medicines', icon: Pill, permission: 'clinic.view', desc: 'Stok obat klinik' },
                    { label: 'Rujukan RS', href: '/clinic/referrals', icon: FileText, permission: 'clinic.view', desc: 'Surat perintah pemeriksaan' },
                ],
            },
            {
                label: 'Kafetaria',
                items: [
                    { label: 'Menu kafetaria', href: '/cafeteria/menus', icon: UtensilsCrossed, permission: 'cafeteria.view', desc: 'Menu harian' },
                    { label: 'Stok dapur', href: '/cafeteria/inventory', icon: Package, permission: 'cafeteria.view', desc: 'Bahan dan kartu stok' },
                    { label: 'Catatan makan', href: '/cafeteria/meal-logs', icon: ClipboardCheck, permission: 'cafeteria.view', desc: 'Catatan makan siswa' },
                ],
            },
        ],
    },
    {
        label: 'PPDB',
        sections: [
            {
                label: 'Pemantauan',
                items: [
                    { label: 'Monitoring PPDB', href: '/ppdb', icon: MapPin, permission: 'ppdb.view', exact: true, desc: 'Ringkasan pendaftaran' },
                    { label: 'Tugas saya', href: '/ppdb/tasks', icon: ClipboardCheck, permission: 'ppdb.visit', desc: 'Tugas kunjungan' },
                    { label: 'Kunjungan lapangan', href: '/ppdb/visits', icon: ClipboardCheck, permission: 'ppdb.view', desc: 'Hasil kunjungan sekolah' },
                    { label: 'Laporan PPDB', href: '/ppdb/reports', icon: BarChart3, permission: 'ppdb.manage', desc: 'Rekap dan ekspor' },
                ],
            },
            {
                label: 'Target & impor',
                items: [
                    { label: 'Sekolah sasaran', href: '/ppdb/targets', icon: Target, permission: 'ppdb.manage', desc: 'Daftar sekolah target' },
                    { label: 'Cari sekolah sasaran', href: '/ppdb/targets/discover', icon: Search, permission: 'ppdb.manage', desc: 'Cari dari data master' },
                    { label: 'Impor pendaftar', href: '/ppdb/imports', icon: FileSpreadsheet, permission: 'ppdb.manage', desc: 'Impor data pendaftar' },
                ],
            },
        ],
    },
    {
        label: 'Laporan & integrasi',
        items: [
            {
                label: 'Laporan saya',
                href: '/laporan',
                icon: MessageSquareWarning,
                exceptRoles: ['super_admin', 'school_admin'],
                desc: 'Kirim laporan pekerjaan atau kendala teknis',
            },
            {
                label: 'Kelola laporan',
                href: '/laporan/kelola',
                icon: Inbox,
                roles: ['super_admin', 'school_admin'],
                desc: 'Tanggapi laporan dari staf',
            },
            { label: 'Rekap presensi', href: '/attendance', icon: CalendarCheck, permission: 'attendance.view', exact: true, desc: 'Kehadiran seluruh akun' },
            { label: 'Laporan', href: '/reports', icon: BarChart3, permission: 'reports.view', desc: 'Laporan semua modul' },
            { label: 'Integrasi', href: '/settings/integration', icon: Plug, permission: 'integrations.view', desc: 'Koneksi layanan luar' },
            { label: 'Log aktivitas', href: '/settings/activity-logs', icon: History, permission: 'users.manage', desc: 'Riwayat perubahan data' },
            { label: 'Backup data', href: '/settings/backup', icon: Archive, permission: 'users.manage', desc: 'Cadangkan dan pulihkan data' },
            { label: 'Pengaturan sistem', href: '/settings/system', icon: Settings, permission: 'users.manage', desc: 'Logo, SEO, dan tahun ajaran' },
        ],
    },
];

const groupSections = (group) => group.sections ?? [{ label: null, items: group.items }];

const matchesItem = (item, url) =>
    item.exact ? url === item.href : url === item.href || url.startsWith(item.href + '/');

const DATA_ICONS = { student: GraduationCap, employee: UsersRound, book: BookOpen };
const DATA_LABELS = { student: 'Siswa', employee: 'Pegawai', book: 'Buku' };

function NotificationBell({ data }) {
    const [open, setOpen] = useState(false);
    const items = data?.items ?? [];
    const unread = data?.unread ?? 0;

    return (
        <div className="relative">
            <button
                type="button"
                onClick={() => setOpen((value) => !value)}
                className="relative rounded-lg p-2 text-slate-600 transition hover:bg-slate-100"
                aria-label={unread > 0 ? `Notifikasi, ${unread} belum dibaca` : 'Notifikasi'}
            >
                <Bell className="h-5 w-5" />
                {unread > 0 && (
                    <span className="absolute right-0.5 top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-bold text-white">
                        {unread > 9 ? '9+' : unread}
                    </span>
                )}
            </button>

            {open && (
                <>
                    <div className="fixed inset-0 z-10" onClick={() => setOpen(false)} />
                    <div className="absolute right-0 z-20 mt-2 w-72 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl sm:w-80">
                        <div className="flex items-center justify-between gap-2 border-b border-slate-100 px-4 py-2.5">
                            <p className="text-sm font-semibold text-slate-900">Notifikasi</p>
                            {unread > 0 && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setOpen(false);
                                        router.post('/notifications/read-all', {}, { preserveScroll: true });
                                    }}
                                    className="text-[11px] font-medium text-brand-700 hover:underline"
                                >
                                    Tandai semua dibaca
                                </button>
                            )}
                        </div>
                        <ul className="max-h-80 divide-y divide-slate-100 overflow-y-auto">
                            {items.length === 0 && (
                                <li className="px-4 py-6 text-center text-xs text-slate-500">Belum ada notifikasi.</li>
                            )}
                            {items.map((item) => (
                                <li key={item.id}>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setOpen(false);
                                            router.post(`/notifications/${item.id}/read`);
                                        }}
                                        className={cx(
                                            'block w-full px-4 py-2.5 text-left transition hover:bg-slate-50',
                                            !item.read && 'bg-brand-50/40'
                                        )}
                                    >
                                        <span className="flex items-start gap-2 text-xs font-semibold text-slate-800">
                                            {!item.read && <span className="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-brand-600" />}
                                            <span className="min-w-0">{item.title}</span>
                                        </span>
                                        {item.body && <span className="mt-0.5 line-clamp-2 block text-xs text-slate-500">{item.body}</span>}
                                        <span className="mt-1 block text-[10px] text-slate-400">{formatDateTime(item.created_at)}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </div>
                </>
            )}
        </div>
    );
}

function GlobalSearch({ entries, inputRef, autoFocus = false, onNavigate, className }) {
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [index, setIndex] = useState(0);
    const [dataResults, setDataResults] = useState([]);
    const [loading, setLoading] = useState(false);
    const containerRef = useRef(null);

    const menuResults = useMemo(() => {
        const tokens = query.toLowerCase().trim().split(/\s+/).filter(Boolean);
        if (tokens.length === 0) return [];
        return entries
            .filter((entry) => {
                const haystack = `${entry.label} ${entry.group} ${entry.section ?? ''} ${entry.desc ?? ''}`.toLowerCase();
                return tokens.every((token) => haystack.includes(token));
            })
            .slice(0, 5);
    }, [entries, query]);

    const results = useMemo(
        () => [
            ...menuResults,
            ...dataResults.map((item) => ({
                ...item,
                icon: DATA_ICONS[item.type] ?? Search,
                group: DATA_LABELS[item.type] ?? 'Data',
                section: null,
                sublabel: item.sublabel,
            })),
        ],
        [menuResults, dataResults]
    );

    // Search school data on the server after the user stops typing.
    useEffect(() => {
        const term = query.trim();
        if (term.length < 2) {
            setDataResults([]);
            setLoading(false);
            return undefined;
        }
        const controller = new AbortController();
        setLoading(true);
        const timer = setTimeout(() => {
            fetch(`/search?q=${encodeURIComponent(term)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: controller.signal,
            })
                .then((response) => (response.ok ? response.json() : { results: [] }))
                .then((data) => {
                    setDataResults(Array.isArray(data.results) ? data.results : []);
                    setLoading(false);
                })
                .catch((error) => {
                    if (error.name !== 'AbortError') {
                        setDataResults([]);
                        setLoading(false);
                    }
                });
        }, 200);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query]);

    useEffect(() => {
        setIndex(0);
    }, [query, dataResults]);

    useEffect(() => {
        if (!open) return undefined;
        const onPointerDown = (event) => {
            if (containerRef.current && !containerRef.current.contains(event.target)) setOpen(false);
        };
        document.addEventListener('mousedown', onPointerDown);
        return () => document.removeEventListener('mousedown', onPointerDown);
    }, [open]);

    const go = (entry) => {
        if (!entry) return;
        setOpen(false);
        setQuery('');
        onNavigate?.();
        router.visit(entry.href);
    };

    const onKeyDown = (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setIndex((current) => Math.min(current + 1, Math.max(results.length - 1, 0)));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setIndex((current) => Math.max(current - 1, 0));
        } else if (event.key === 'Enter') {
            event.preventDefault();
            go(results[index]);
        } else if (event.key === 'Escape') {
            setOpen(false);
            event.currentTarget.blur();
        }
    };

    return (
        <div ref={containerRef} className={cx('relative', className)}>
            <div className="relative">
                <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input
                    ref={inputRef}
                    type="search"
                    value={query}
                    autoFocus={autoFocus}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setOpen(true);
                    }}
                    onFocus={() => setOpen(true)}
                    onKeyDown={onKeyDown}
                    placeholder="Cari menu, siswa, pegawai, buku…"
                    aria-label="Cari menu, siswa, pegawai, atau buku"
                    className="input h-9 w-full pl-9 pr-12"
                />
                <kbd className="pointer-events-none absolute right-2.5 top-1/2 hidden -translate-y-1/2 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-400 lg:block">
                    Ctrl K
                </kbd>
            </div>

            {open && query.trim() !== '' && (
                <div className="absolute left-0 right-0 z-50 mt-2 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                    {results.length === 0 ? (
                        <p className="px-4 py-3 text-sm text-slate-500">
                            {loading ? 'Mencari data…' : 'Tidak ada hasil yang cocok.'}
                        </p>
                    ) : (
                        <ul className="max-h-96 overflow-y-auto py-1">
                            {results.map((entry, position) => {
                                const Icon = entry.icon;
                                return (
                                    <li key={`${entry.type ?? 'menu'}-${entry.id ?? entry.href}`}>
                                        <button
                                            type="button"
                                            onMouseEnter={() => setIndex(position)}
                                            onClick={() => go(entry)}
                                            className={cx(
                                                'flex w-full items-center gap-3 px-3 py-2 text-left',
                                                position === index ? 'bg-slate-100' : 'hover:bg-slate-50'
                                            )}
                                        >
                                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-600">
                                                <Icon className="h-4 w-4" />
                                            </span>
                                            <span className="min-w-0 flex-1">
                                                <span className="block truncate text-sm font-medium text-slate-800">{entry.label}</span>
                                                <span className="block truncate text-xs text-slate-500">
                                                    {entry.group}
                                                    {entry.section ? ` · ${entry.section}` : ''}
                                                    {entry.sublabel ? ` · ${entry.sublabel}` : ''}
                                                </span>
                                            </span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}

export default function AppLayout({ title, children }) {
    const page = usePage();
    const { auth, flash, appName, systemSettings, attendanceRequired, notifications } = page.props;
    const user = auth?.user;
    const currentUrl = page.url.split('?')[0];

    // Favicon and SEO values come from system settings. The version query makes
    // the browser fetch the new favicon after an upload.
    const faviconVersion = systemSettings?.updated_at ? new Date(systemSettings.updated_at).getTime() : null;
    const faviconHref = systemSettings?.favicon_url
        ? `${systemSettings.favicon_url}${faviconVersion ? `?v=${faviconVersion}` : ''}`
        : null;
    const headTitle = systemSettings?.seo_title ? `${title} · ${systemSettings.seo_title}` : title;

    const [mobileOpen, setMobileOpen] = useState(false);
    const [mobileSearchOpen, setMobileSearchOpen] = useState(false);
    const [mobileGroup, setMobileGroup] = useState(null);
    const [userMenuOpen, setUserMenuOpen] = useState(false);
    const [openGroup, setOpenGroup] = useState(null);
    const [toast, setToast] = useState(null);
    const headerRef = useRef(null);
    const desktopSearchRef = useRef(null);
    const mobileSearchRef = useRef(null);
    const openTimer = useRef(null);
    const closeTimer = useRef(null);

    const permissions = user?.permissions ?? [];
    const roleSlugs = (user?.roles ?? []).map((role) => role.slug);
    // A super admin can open every module, even when an older database does not
    // have the newer permission rows attached to the role yet.
    const can = (permission) => Boolean(user?.is_super_admin) || permissions.includes(permission);
    // Some menu items are limited to certain roles (for example staff reports).
    const canSeeItem = (item) => {
        if (item.roles && !item.roles.some((slug) => roleSlugs.includes(slug))) return false;
        if (item.exceptRoles && item.exceptRoles.some((slug) => roleSlugs.includes(slug))) return false;
        return true;
    };

    const navGroups = useMemo(
        () =>
            NAV.map((group) => ({
                ...group,
                sections: groupSections(group)
                    .map((section) => ({
                        ...section,
                        items: section.items.filter(
                            (item) =>
                                canSeeItem(item) &&
                                (!item.requiresAttendance || attendanceRequired) &&
                                (item.permission == null || can(item.permission))
                        ),
                    }))
                    .filter((section) => section.items.length > 0),
            })).filter((group) => group.sections.length > 0),
        [attendanceRequired, user?.is_super_admin, permissions.join('|'), roleSlugs.join('|')]
    );

    const allItems = useMemo(
        () =>
            navGroups.flatMap((group) =>
                group.sections.flatMap((section) =>
                    section.items.map((item) => ({ ...item, group: group.label, section: section.label }))
                )
            ),
        [navGroups]
    );

    // Pick the most specific match so /assets/categories wins over /assets.
    const activeEntry = useMemo(
        () =>
            allItems
                .filter((item) => matchesItem(item, currentUrl))
                .sort((a, b) => b.href.length - a.href.length)[0] ?? null,
        [allItems, currentUrl]
    );
    const activeGroupLabel = activeEntry?.group ?? null;

    useEffect(() => {
        setMobileOpen(false);
        setMobileSearchOpen(false);
        setUserMenuOpen(false);
        setOpenGroup(null);
    }, [page.url]);

    useEffect(() => {
        if (flash?.success) setToast({ type: 'success', message: flash.success });
        else if (flash?.error) setToast({ type: 'error', message: flash.error });
    }, [flash?.success, flash?.error]);

    useEffect(() => {
        if (!toast) return undefined;
        const timer = setTimeout(() => setToast(null), 5000);
        return () => clearTimeout(timer);
    }, [toast]);

    useEffect(() => {
        if (!openGroup) return undefined;
        const onPointerDown = (event) => {
            if (headerRef.current && !headerRef.current.contains(event.target)) setOpenGroup(null);
        };
        document.addEventListener('mousedown', onPointerDown);
        return () => document.removeEventListener('mousedown', onPointerDown);
    }, [openGroup]);

    useEffect(() => {
        const onKeyDown = (event) => {
            if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                if (desktopSearchRef.current && desktopSearchRef.current.offsetParent !== null) {
                    desktopSearchRef.current.focus();
                } else {
                    setMobileSearchOpen(true);
                    setTimeout(() => mobileSearchRef.current?.focus(), 0);
                }
            } else if (event.key === 'Escape') {
                setOpenGroup(null);
                setUserMenuOpen(false);
                setMobileOpen(false);
                setMobileSearchOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    useEffect(() => {
        if (mobileOpen) setMobileGroup(activeGroupLabel ?? navGroups[0]?.label ?? null);
    }, [mobileOpen]);

    useEffect(
        () => () => {
            clearTimeout(openTimer.current);
            clearTimeout(closeTimer.current);
        },
        []
    );

    const openMega = (label) => {
        clearTimeout(closeTimer.current);
        clearTimeout(openTimer.current);
        openTimer.current = setTimeout(() => setOpenGroup(label), 60);
    };

    const scheduleCloseMega = () => {
        clearTimeout(openTimer.current);
        clearTimeout(closeTimer.current);
        closeTimer.current = setTimeout(() => setOpenGroup(null), 140);
    };

    const brand = (
        <Link href="/" className="flex min-w-0 items-center gap-2.5">
            {systemSettings?.logo_url ? (
                <img src={systemSettings.logo_url} alt="Logo" className="h-9 w-9 shrink-0 rounded-lg object-cover" />
            ) : (
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-600 text-white">
                    <GraduationCap className="h-5 w-5" />
                </span>
            )}
            <span className="min-w-0">
                <span className="block truncate text-sm font-semibold tracking-tight text-slate-900">{appName ?? 'SiswaHub'}</span>
                <span className="hidden truncate text-xs text-slate-500 sm:block">Basis data sekolah</span>
            </span>
        </Link>
    );

    const userCard = (
        <div className="flex items-center gap-2.5 rounded-xl bg-slate-50 p-2.5">
            {user?.photo_url ? (
                <img src={user.photo_url} alt={user?.name ?? 'Pengguna'} className="h-8 w-8 shrink-0 rounded-lg object-cover ring-1 ring-slate-200/70" />
            ) : (
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-600 text-xs font-bold text-white">
                    {user?.initials ?? 'U'}
                </span>
            )}
            <div className="min-w-0 flex-1">
                <p className="truncate text-xs font-semibold text-slate-800">{user?.name}</p>
                <p className="truncate text-xs text-slate-500">{user?.roles?.[0]?.name ?? 'Tanpa peran'}</p>
            </div>
            <button
                type="button"
                onClick={() => router.post('/logout')}
                className="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-white hover:text-rose-600"
                title="Keluar"
            >
                <LogOut className="h-4 w-4" />
            </button>
        </div>
    );

    const breadcrumb = (
        <nav aria-label="Jejak halaman" className="mb-4 flex flex-wrap items-center gap-1.5 text-xs text-slate-500">
            <Link href="/" className="flex items-center gap-1 rounded px-1 py-0.5 transition-colors hover:bg-slate-100 hover:text-slate-800">
                <Home className="h-3.5 w-3.5" />
                <span>Beranda</span>
            </Link>
            {activeEntry && activeEntry.href !== '/' && (
                <>
                    <ChevronRight className="h-3.5 w-3.5 text-slate-300" />
                    <span>{activeEntry.group}</span>
                    {activeEntry.section && (
                        <>
                            <ChevronRight className="h-3.5 w-3.5 text-slate-300" />
                            <span>{activeEntry.section}</span>
                        </>
                    )}
                    <ChevronRight className="h-3.5 w-3.5 text-slate-300" />
                    <span className="font-medium text-slate-800">{activeEntry.label}</span>
                </>
            )}
            {(!activeEntry || activeEntry.href === '/') && (
                <>
                    <ChevronRight className="h-3.5 w-3.5 text-slate-300" />
                    <span className="font-medium text-slate-800">Dasbor</span>
                </>
            )}
        </nav>
    );

    return (
        <div className="min-h-screen bg-slate-50">
            <Head title={headTitle}>
                {faviconHref && <link rel="icon" href={faviconHref} />}
                {systemSettings?.seo_description && <meta name="description" content={systemSettings.seo_description} />}
                {systemSettings?.seo_keywords && <meta name="keywords" content={systemSettings.seo_keywords} />}
            </Head>

            <header ref={headerRef} className="sticky top-0 z-40 border-b border-slate-200 bg-white">
                {/* Row 1: brand, search, user */}
                <div className="mx-auto flex h-14 w-full max-w-[1600px] items-center gap-3 px-4 sm:px-6 lg:px-8">
                    <button
                        type="button"
                        onClick={() => setMobileOpen(true)}
                        className="rounded-lg p-2 text-slate-600 transition hover:bg-slate-100 lg:hidden"
                        aria-label="Buka menu"
                    >
                        <Menu className="h-5 w-5" />
                    </button>

                    {brand}

                    <div className="ml-auto hidden w-full max-w-md md:block">
                        <GlobalSearch entries={allItems} inputRef={desktopSearchRef} />
                    </div>

                    <button
                        type="button"
                        onClick={() => {
                            setMobileSearchOpen((open) => !open);
                            setTimeout(() => mobileSearchRef.current?.focus(), 0);
                        }}
                        className="ml-auto rounded-lg p-2 text-slate-600 transition hover:bg-slate-100 md:hidden"
                        aria-label="Cari menu"
                    >
                        <Search className="h-5 w-5" />
                    </button>

                    <NotificationBell data={notifications} key={page.url} />

                    {user?.is_super_admin && (
                        <span className="hidden rounded-full bg-brand-50 px-2.5 py-1 text-[11px] font-semibold text-brand-700 sm:inline-flex">
                            Super admin
                        </span>
                    )}

                    <div className="relative">
                        <button
                            type="button"
                            onClick={() => setUserMenuOpen((open) => !open)}
                            className="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2 py-1.5 text-left transition hover:bg-slate-50"
                        >
                            {user?.photo_url ? (
                                <img src={user.photo_url} alt={user?.name ?? 'Pengguna'} className="h-7 w-7 shrink-0 rounded-lg object-cover ring-1 ring-slate-200/70" />
                            ) : (
                                <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-brand-600 text-[11px] font-bold text-white">
                                    {user?.initials ?? 'U'}
                                </span>
                            )}
                            <span className="hidden text-xs font-semibold text-slate-700 sm:block">{user?.name}</span>
                            <ChevronDown className="h-3.5 w-3.5 text-slate-400" />
                        </button>

                        {userMenuOpen && (
                            <>
                                <div className="fixed inset-0 z-10" onClick={() => setUserMenuOpen(false)} />
                                <div className="absolute right-0 z-20 mt-2 w-64 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                                    <div className="border-b border-slate-100 px-4 py-3">
                                        <p className="text-sm font-semibold text-slate-900">{user?.name}</p>
                                        <p className="truncate text-xs text-slate-500">{user?.email}</p>
                                        <p className="mt-2 text-[11px] font-medium text-brand-700">
                                            {(user?.roles ?? []).map((role) => role.name).join(', ')}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/logout')}
                                        className="flex w-full items-center gap-2 px-4 py-2.5 text-left text-sm text-slate-700 transition-colors hover:bg-slate-50"
                                    >
                                        <LogOut className="h-4 w-4 text-slate-400" />
                                        Keluar
                                    </button>
                                </div>
                            </>
                        )}
                    </div>
                </div>

                {/* Mobile search panel */}
                {mobileSearchOpen && (
                    <div className="border-t border-slate-100 px-4 py-3 md:hidden">
                        <GlobalSearch
                            entries={allItems}
                            inputRef={mobileSearchRef}
                            autoFocus
                            onNavigate={() => setMobileSearchOpen(false)}
                        />
                    </div>
                )}

                {/* Row 2: desktop mega menu */}
                <div className="hidden border-t border-slate-100 lg:block" onMouseLeave={scheduleCloseMega}>
                    <div className="mx-auto flex h-11 w-full max-w-[1600px] items-center gap-1 px-4 sm:px-6 lg:px-8">
                        {navGroups.map((group) => {
                            const isOpen = openGroup === group.label;
                            const isActive = activeGroupLabel === group.label;
                            return (
                                <button
                                    key={group.label}
                                    type="button"
                                    onMouseEnter={() => openMega(group.label)}
                                    onFocus={() => openMega(group.label)}
                                    onClick={() => setOpenGroup(isOpen ? null : group.label)}
                                    aria-expanded={isOpen}
                                    aria-haspopup="true"
                                    className={cx(
                                        'flex h-8 items-center gap-1.5 rounded-lg px-3 text-sm font-medium transition-colors',
                                        isOpen || isActive
                                            ? 'bg-brand-50 text-brand-700'
                                            : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                                    )}
                                >
                                    {group.label}
                                    <ChevronDown className={cx('h-3.5 w-3.5 transition-transform', isOpen && 'rotate-180')} />
                                </button>
                            );
                        })}
                    </div>

                    {openGroup && (
                        <div
                            className="absolute inset-x-0 top-full border-b border-slate-200 bg-white shadow-xl"
                            onMouseEnter={() => clearTimeout(closeTimer.current)}
                        >
                            {navGroups
                                .filter((group) => group.label === openGroup)
                                .map((group) => (
                                    <div key={group.label} className="mx-auto w-full max-w-[1600px] px-4 py-5 sm:px-6 lg:px-8">
                                        <div className="flex flex-wrap gap-x-8 gap-y-6">
                                            {group.sections.map((section, sectionIndex) => (
                                                <div key={section.label ?? sectionIndex} className="min-w-[220px] flex-1 basis-56">
                                                    {section.label && (
                                                        <p className="mb-2 px-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                                                            {section.label}
                                                        </p>
                                                    )}
                                                    <ul className="space-y-0.5">
                                                        {section.items.map((item) => {
                                                            const Icon = item.icon;
                                                            const active = activeEntry?.href === item.href;
                                                            return (
                                                                <li key={item.href}>
                                                                    <Link
                                                                        href={item.href}
                                                                        className={cx(
                                                                            'flex items-start gap-3 rounded-lg px-2 py-2 transition-colors',
                                                                            active ? 'bg-brand-50' : 'hover:bg-slate-50'
                                                                        )}
                                                                    >
                                                                        <span
                                                                            className={cx(
                                                                                'mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
                                                                                active ? 'bg-brand-100 text-brand-700' : 'bg-slate-100 text-slate-600'
                                                                            )}
                                                                        >
                                                                            <Icon className="h-4 w-4" />
                                                                        </span>
                                                                        <span className="min-w-0">
                                                                            <span
                                                                                className={cx(
                                                                                    'block truncate text-sm font-medium',
                                                                                    active ? 'text-brand-700' : 'text-slate-800'
                                                                                )}
                                                                            >
                                                                                {item.label}
                                                                            </span>
                                                                            {item.desc && (
                                                                                <span className="block truncate text-xs text-slate-500">{item.desc}</span>
                                                                            )}
                                                                        </span>
                                                                    </Link>
                                                                </li>
                                                            );
                                                        })}
                                                    </ul>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ))}
                        </div>
                    )}
                </div>
            </header>

            {/* Mobile drawer */}
            {mobileOpen && (
                <div className="fixed inset-0 z-50 lg:hidden">
                    <div className="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" onClick={() => setMobileOpen(false)} />
                    <aside className="relative flex h-full w-80 max-w-[88%] flex-col bg-white shadow-2xl">
                        <div className="flex items-center justify-between border-b border-slate-100 px-4 py-4">
                            {brand}
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100"
                                aria-label="Tutup menu"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>

                        <div className="border-b border-slate-100 px-4 py-3">
                            <GlobalSearch
                                entries={allItems}
                                onNavigate={() => setMobileOpen(false)}
                            />
                        </div>

                        <nav className="flex-1 space-y-1 overflow-y-auto px-3 py-4">
                            {navGroups.map((group) => {
                                const expanded = mobileGroup === group.label;
                                return (
                                    <div key={group.label}>
                                        <button
                                            type="button"
                                            onClick={() => setMobileGroup(expanded ? null : group.label)}
                                            aria-expanded={expanded}
                                            className={cx(
                                                'flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-semibold',
                                                activeGroupLabel === group.label ? 'text-brand-700' : 'text-slate-700'
                                            )}
                                        >
                                            {group.label}
                                            <ChevronDown className={cx('h-4 w-4 text-slate-400 transition-transform', expanded && 'rotate-180')} />
                                        </button>
                                        {expanded && (
                                            <div className="mt-1 space-y-3 pb-2">
                                                {group.sections.map((section, sectionIndex) => (
                                                    <div key={section.label ?? sectionIndex}>
                                                        {section.label && (
                                                            <p className="px-3 pb-1 text-[11px] font-medium text-slate-400">{section.label}</p>
                                                        )}
                                                        <ul className="space-y-0.5">
                                                            {section.items.map((item) => {
                                                                const Icon = item.icon;
                                                                const active = activeEntry?.href === item.href;
                                                                return (
                                                                    <li key={item.href}>
                                                                        <Link
                                                                            href={item.href}
                                                                            className={cx('nav-link h-9', active && 'nav-link-active')}
                                                                        >
                                                                            <Icon className="h-4 w-4 shrink-0" />
                                                                            <span className="truncate">{item.label}</span>
                                                                        </Link>
                                                                    </li>
                                                                );
                                                            })}
                                                        </ul>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                );
                            })}
                        </nav>

                        <div className="border-t border-slate-200 p-3">{userCard}</div>
                    </aside>
                </div>
            )}

            <div className="flex min-h-screen flex-col">
                <main className="mx-auto w-full max-w-[1600px] flex-1 px-4 py-6 sm:px-6 lg:px-8">
                    {breadcrumb}
                    {children}
                </main>

                <footer className="border-t border-slate-200 bg-white px-4 py-4 sm:px-6 lg:px-8">
                    <p className="mx-auto max-w-[1600px] text-center text-xs text-slate-400">
                        {appName ?? 'SiswaHub'}{systemSettings?.academic_year ? ` · Tahun ajaran ${systemSettings.academic_year}` : ''} · Basis data siswa, pegawai, dan operasional sekolah
                    </p>
                </footer>
            </div>

            {toast && (
                <div className="fixed bottom-4 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-md -translate-x-1/2 sm:left-auto sm:right-6 sm:translate-x-0">
                    <div
                        className={cx(
                            'flex items-start gap-2.5 rounded-lg border bg-white px-4 py-3 shadow-card',
                            toast.type === 'error' ? 'border-rose-200 text-slate-800' : 'border-slate-200 text-slate-800'
                        )}
                    >
                        <span
                            className={cx(
                                'mt-1 h-2 w-2 shrink-0 rounded-full',
                                toast.type === 'error' ? 'bg-rose-500' : 'bg-emerald-500'
                            )}
                        />
                        <p className="flex-1 text-sm">{toast.message}</p>
                        <button
                            type="button"
                            onClick={() => setToast(null)}
                            className="rounded p-0.5 text-slate-400 hover:text-slate-600"
                            aria-label="Tutup notifikasi"
                        >
                            <X className="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
