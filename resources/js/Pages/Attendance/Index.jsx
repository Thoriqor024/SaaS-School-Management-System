import { router } from '@inertiajs/react';
import { CalendarCheck } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, DataTable, EmptyState, Input, PageHeader, Select, StatusBadge } from '../../Components/ui';
import { formatNumber, titleCase } from '../../lib/format';

const timeOf = (iso) =>
    iso ? new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '—';

export default function AttendanceIndex({ rows, filters, date, branches, statuses, counts }) {
    const apply = (overrides = {}) => {
        router.get('/attendance', { date, ...filters, ...overrides }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const columns = [
        {
            key: 'name',
            label: 'Akun',
            render: (row) => (
                <div className="min-w-0">
                    <p className="truncate font-medium text-slate-800">{row.name ?? '—'}</p>
                    <p className="truncate text-[11px] text-slate-500">{row.job_title || row.position || ''}</p>
                </div>
            ),
        },
        {
            key: 'employee_type',
            label: 'Tipe',
            render: (row) => <span className="text-xs text-slate-600">{row.employee_type ? titleCase(row.employee_type) : '—'}</span>,
        },
        { key: 'branch', label: 'Cabang', render: (row) => <span className="text-xs text-slate-600">{row.branch ?? '—'}</span> },
        { key: 'status', label: 'Status', render: (row) => <StatusBadge value={row.status} /> },
        { key: 'check_in_at', label: 'Masuk', render: (row) => <span className="tabular-nums">{timeOf(row.check_in_at)}</span> },
        {
            key: 'check_out_at',
            label: 'Pulang',
            render: (row) => (
                <span className="tabular-nums">
                    {row.check_out_at ? timeOf(row.check_out_at) : <span className="text-xs text-amber-600">Belum lengkap</span>}
                </span>
            ),
        },
        { key: 'notes', label: 'Catatan', render: (row) => <span className="text-xs text-slate-500">{row.notes || '—'}</span> },
    ];

    return (
        <AppLayout title="Rekap presensi">
            <PageHeader
                title="Rekap presensi"
                description="Baca saja. Presensi hanya diisi oleh pemilik akun. Hari tanpa catatan tidak dihitung alpa."
            />

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Tile label="Hadir" value={counts.present} />
                <Tile label="Terlambat" value={counts.late} />
                <Tile label="Sakit" value={counts.sick} />
                <Tile label="Izin" value={counts.leave} />
                <Tile label="Belum lengkap" value={counts.incomplete} />
            </div>

            <Card className="overflow-hidden">
                <div className="border-b border-slate-100 p-4">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <Input type="date" value={filters.date ?? date} onChange={(event) => apply({ date: event.target.value })} />
                        <Select value={filters.branch_id ?? ''} onChange={(event) => apply({ branch_id: event.target.value })}>
                            <option value="">Semua cabang</option>
                            {branches.map((branch) => (
                                <option key={branch.id} value={branch.id}>{branch.name}</option>
                            ))}
                        </Select>
                        <Select value={filters.status ?? ''} onChange={(event) => apply({ status: event.target.value })}>
                            <option value="">Semua status</option>
                            {statuses.map((status) => (
                                <option key={status} value={status}>{titleCase(status)}</option>
                            ))}
                        </Select>
                    </div>
                </div>

                <DataTable
                    columns={columns}
                    rows={rows}
                    empty={
                        <EmptyState
                            icon={CalendarCheck}
                            title="Belum ada presensi"
                            description="Tidak ada catatan presensi pada tanggal ini. Hari tanpa catatan bukan alpa."
                        />
                    }
                />
            </Card>
        </AppLayout>
    );
}

function Tile({ label, value }) {
    return (
        <div className="card p-3.5">
            <p className="text-lg font-bold leading-tight text-slate-900">{formatNumber(value)}</p>
            <p className="text-[11px] text-slate-500">{label}</p>
        </div>
    );
}
