import { router } from '@inertiajs/react';
import { Download, Eye, History } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    DataTable,
    EmptyState,
    Input,
    Modal,
    PageHeader,
    Pagination,
    SearchInput,
    Select,
} from '../../Components/ui';
import { formatDateTime } from '../../lib/format';

export default function ActivityLogs({ logs, filters = {}, users = [], methods = [] }) {
    const rows = logs?.data ?? [];
    const [search, setSearch] = useState(filters.search ?? '');
    const [detail, setDetail] = useState(null);

    const apply = (overrides = {}) => {
        const merged = { ...filters, search, ...overrides };
        const params = Object.fromEntries(
            Object.entries(merged).filter(([, value]) => value !== '' && value !== null && value !== undefined)
        );
        router.get('/settings/activity-logs', params, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        const timer = setTimeout(() => {
            if ((filters.search ?? '') !== search) apply({ search });
        }, 350);

        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const exportQuery = new URLSearchParams(
        Object.entries({ ...filters, search }).filter(([, value]) => value !== '' && value !== null && value !== undefined)
    ).toString();
    const exportHref = `/settings/activity-logs/export${exportQuery ? `?${exportQuery}` : ''}`;

    const columns = [
        { key: 'created_at', label: 'Waktu', render: (row) => <span className="text-xs text-slate-500">{formatDateTime(row.created_at)}</span> },
        {
            key: 'user',
            label: 'Pengguna',
            render: (row) => (
                <div>
                    <p className="font-medium text-slate-800">{row.user}</p>
                    {row.user_email && <p className="text-[11px] text-slate-500">{row.user_email}</p>}
                </div>
            ),
        },
        { key: 'action', label: 'Aksi', render: (row) => <span className="font-mono text-xs text-slate-700">{row.action}</span> },
        { key: 'method', label: 'Metode', render: (row) => <Badge tone="slate">{row.method}</Badge> },
        { key: 'subject_type', label: 'Objek', render: (row) => <span className="text-xs text-slate-500">{row.subject_type ?? '—'} {row.subject_id ? `· ${row.subject_id.slice(0, 8)}` : ''}</span> },
        { key: 'ip_address', label: 'IP', render: (row) => <span className="text-xs text-slate-500">{row.ip_address ?? '—'}</span> },
        {
            key: 'actions',
            label: 'Detail',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (row) => (
                <button
                    type="button"
                    onClick={() => setDetail(row)}
                    className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700"
                    title="Lihat detail perubahan"
                >
                    <Eye className="h-4 w-4" />
                </button>
            ),
        },
    ];

    return (
        <AppLayout title="Log aktivitas">
            <PageHeader title="Log aktivitas" description="Riwayat perubahan data yang dilakukan pengguna.">
                <a href={exportHref} className="btn-secondary">
                    <Download className="h-4 w-4" /> Ekspor CSV
                </a>
            </PageHeader>

            <Card className="overflow-hidden">
                <div className="border-b border-slate-100 p-4">
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <SearchInput value={search} onChange={setSearch} placeholder="Cari aksi, URL, pengguna, IP…" className="lg:col-span-2" />
                        <Select value={filters.user_id ?? ''} onChange={(event) => apply({ user_id: event.target.value })}>
                            <option value="">Semua pengguna</option>
                            {users.map((user) => (
                                <option key={user.id} value={user.id}>{user.name}</option>
                            ))}
                        </Select>
                        <Select value={filters.method ?? ''} onChange={(event) => apply({ method: event.target.value })}>
                            <option value="">Semua metode</option>
                            {methods.map((method) => (
                                <option key={method} value={method}>{method}</option>
                            ))}
                        </Select>
                        <div className="grid grid-cols-2 gap-2">
                            <Input type="date" value={filters.from ?? ''} onChange={(event) => apply({ from: event.target.value })} aria-label="Dari tanggal" />
                            <Input type="date" value={filters.to ?? ''} onChange={(event) => apply({ to: event.target.value })} aria-label="Sampai tanggal" />
                        </div>
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    rows={rows}
                    empty={<EmptyState icon={History} title="Belum ada aktivitas" description="Perubahan data akan tercatat di sini." />}
                />
                <Pagination paginator={logs} />
            </Card>

            {detail && (
                <Modal open onClose={() => setDetail(null)} title="Detail aktivitas" description={`${detail.action} · ${formatDateTime(detail.created_at)}`}>
                    <dl className="grid gap-3 text-sm sm:grid-cols-2">
                        <DetailItem label="Pengguna" value={detail.user_email ? `${detail.user} (${detail.user_email})` : detail.user} />
                        <DetailItem label="Metode" value={detail.method} />
                        <DetailItem label="Aksi" value={detail.action} />
                        <DetailItem label="IP" value={detail.ip_address ?? '—'} />
                        <DetailItem label="URL" value={detail.url ?? '—'} className="sm:col-span-2" />
                        <DetailItem label="Objek" value={detail.subject_type ? `${detail.subject_type} · ${detail.subject_id ?? '—'}` : '—'} className="sm:col-span-2" />
                    </dl>
                    <div className="mt-4">
                        <p className="mb-1.5 text-xs font-medium text-slate-600">Data perubahan</p>
                        <pre className="max-h-72 overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                            {detail.properties && Object.keys(detail.properties).length > 0
                                ? JSON.stringify(detail.properties, null, 2)
                                : 'Tidak ada data perubahan.'}
                        </pre>
                    </div>
                </Modal>
            )}
        </AppLayout>
    );
}

function DetailItem({ label, value, className = '' }) {
    return (
        <div className={className}>
            <dt className="text-xs text-slate-500">{label}</dt>
            <dd className="mt-0.5 break-words text-sm text-slate-800">{value}</dd>
        </div>
    );
}
