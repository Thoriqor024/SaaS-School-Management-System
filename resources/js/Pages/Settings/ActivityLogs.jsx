import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, DataTable, EmptyState, PageHeader, Pagination } from '../../Components/ui';

export default function ActivityLogs({ logs }) {
    const rows = logs?.data ?? [];

    const columns = [
        { key: 'created_at', label: 'Waktu', render: (row) => <span className="text-xs text-slate-500">{row.created_at}</span> },
        { key: 'user', label: 'Pengguna', render: (row) => <span className="font-medium text-slate-800">{row.user}</span> },
        { key: 'action', label: 'Aksi', render: (row) => <span className="font-mono text-xs text-slate-700">{row.action}</span> },
        { key: 'method', label: 'Metode', render: (row) => <span className="text-xs text-slate-500">{row.method}</span> },
        { key: 'subject_type', label: 'Objek', render: (row) => <span className="text-xs text-slate-500">{row.subject_type ?? '—'} {row.subject_id ? `· ${row.subject_id.slice(0, 8)}` : ''}</span> },
        { key: 'ip_address', label: 'IP', render: (row) => <span className="text-xs text-slate-500">{row.ip_address ?? '—'}</span> },
    ];

    return (
        <AppLayout title="Log aktivitas">
            <PageHeader title="Log aktivitas" description="Riwayat perubahan data yang dilakukan pengguna." />
            <Card className="overflow-hidden">
                <DataTable
                    columns={columns}
                    rows={rows}
                    empty={<EmptyState title="Belum ada aktivitas" description="Perubahan data akan tercatat di sini." />}
                />
                <Pagination paginator={logs} />
            </Card>
        </AppLayout>
    );
}