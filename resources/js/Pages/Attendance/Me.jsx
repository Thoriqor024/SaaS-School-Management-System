import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, CheckCircle2, Clock, Loader2, LogIn, LogOut, Pencil, Save, Stethoscope } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Card,
    CardHeader,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Select,
    StatusBadge,
    Textarea,
} from '../../Components/ui';
import { formatDate, formatNumber, titleCase } from '../../lib/format';

const timeOf = (iso) =>
    iso ? new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '—';

const localInput = (iso) => {
    if (!iso) return '';
    const date = new Date(iso);
    return new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
};

export default function AttendanceMe({ today, history, workHours, summary }) {
    const row = today.row;
    const [leaveOpen, setLeaveOpen] = useState(false);
    const [editOpen, setEditOpen] = useState(false);

    const post = (url, data = {}) => router.post(url, data, { preserveScroll: true });

    const columns = [
        { key: 'work_date', label: 'Date', render: (item) => <span className="text-slate-700">{formatDate(item.work_date)}</span> },
        { key: 'status', label: 'Status', render: (item) => <StatusBadge value={item.status} /> },
        { key: 'check_in_at', label: 'Masuk', render: (item) => <span className="tabular-nums">{timeOf(item.check_in_at)}</span> },
        { key: 'check_out_at', label: 'Pulang', render: (item) => <span className="tabular-nums">{timeOf(item.check_out_at)}</span> },
        {
            key: 'notes',
            label: 'Catatan',
            render: (item) => <span className="text-xs text-slate-500">{item.notes || '—'}</span>,
        },
    ];

    return (
        <AppLayout title="Presensi saya">
            <PageHeader
                title="Presensi saya"
                description={`Jam kerja ${workHours.start}–${workHours.end}. Jam masuk dan jam pulang wajib diisi.`}
            />

            <Card className="mb-4">
                <CardHeader
                    title={`Hari ini · ${formatDate(today.date)}`}
                    description="Presensi hanya bisa diisi oleh pemilik akun ini."
                    action={row ? <StatusBadge value={row.status} /> : <span className="chip bg-slate-100 text-slate-600">Belum presensi</span>}
                />
                <div className="grid gap-4 px-4 py-4 sm:px-5 lg:grid-cols-[1fr_auto] lg:items-center">
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <Stat label="Jam masuk" value={timeOf(row?.check_in_at)} icon={LogIn} />
                        <Stat label="Jam pulang" value={timeOf(row?.check_out_at)} icon={LogOut} />
                        <Stat
                            label="Keterlambatan"
                            value={row?.late_minutes ? `${formatNumber(row.late_minutes)} menit` : '—'}
                            icon={Clock}
                        />
                    </div>

                    <div className="flex flex-wrap gap-2 lg:justify-end">
                        {!row && (
                            <>
                                <button type="button" onClick={() => post('/attendance/check-in')} className="btn-primary">
                                    <LogIn className="h-4 w-4" /> Presensi masuk
                                </button>
                                <button
                                    type="button"
                                    onClick={() => post('/attendance/check-in', { mode: 'remote' })}
                                    className="btn-secondary"
                                >
                                    Masuk (remote)
                                </button>
                                <button type="button" onClick={() => setLeaveOpen(true)} className="btn-secondary">
                                    <Stethoscope className="h-4 w-4" /> Sakit / izin
                                </button>
                            </>
                        )}

                        {row?.can_check_out && (
                            <button type="button" onClick={() => post('/attendance/check-out')} className="btn-primary">
                                <LogOut className="h-4 w-4" /> Presensi pulang
                            </button>
                        )}

                        {row?.can_edit && row?.check_in_at && (
                            <button type="button" onClick={() => setEditOpen(true)} className="btn-secondary">
                                <Pencil className="h-4 w-4" /> Perbaiki jam
                            </button>
                        )}
                    </div>
                </div>

                {row?.is_complete && (
                    <p className="flex items-center gap-2 border-t border-slate-100 px-4 py-3 text-sm text-emerald-700 sm:px-5">
                        <CheckCircle2 className="h-4 w-4" /> Presensi hari ini lengkap.
                    </p>
                )}

                {row && !row.is_complete && !row.can_check_out && row.check_in_at && (
                    <p className="border-t border-slate-100 px-4 py-3 text-sm text-amber-700 sm:px-5">
                        Batas 24 jam presensi pulang sudah lewat. Data ini tetap tersimpan, tetapi belum lengkap dan tidak
                        dihitung sebagai alpa.
                    </p>
                )}

                {row?.notes && (
                    <p className="border-t border-slate-100 px-4 py-3 text-sm text-slate-600 sm:px-5">
                        Catatan: {row.notes}
                    </p>
                )}
            </Card>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <Tile label="Hadir bulan ini" value={summary.present} />
                <Tile label="Terlambat" value={summary.late} />
                <Tile label="Sakit" value={summary.sick} />
                <Tile label="Izin" value={summary.leave} />
                <Tile label="Belum lengkap" value={summary.incomplete} />
            </div>

            <Card className="overflow-hidden">
                <CardHeader title="Riwayat 30 presensi terakhir" description="Hari tanpa catatan tidak dihitung alpa." />
                <DataTable
                    columns={columns}
                    rows={history}
                    empty={<EmptyState icon={CalendarCheck} title="Belum ada presensi" description="Presensi hari ini akan muncul di sini." />}
                />
            </Card>

            {leaveOpen && <LeaveModal onClose={() => setLeaveOpen(false)} />}
            {editOpen && row && <EditModal row={row} onClose={() => setEditOpen(false)} />}
        </AppLayout>
    );
}

function Stat({ label, value, icon: Icon }) {
    return (
        <div className="rounded-xl border border-slate-200/70 bg-slate-50/60 p-3">
            <Icon className="h-4 w-4 text-slate-400" />
            <p className="mt-1.5 text-lg font-bold tabular-nums tracking-tight text-slate-900">{value}</p>
            <p className="text-[11px] text-slate-500">{label}</p>
        </div>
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

function LeaveModal({ onClose }) {
    const { data, setData, post, processing, errors } = useForm({
        status: 'sick',
        notes: '',
    });

    const submit = (event) => {
        event.preventDefault();
        post('/attendance/leave', { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title="Catat sakit atau izin"
            description="Status ini tidak memakai jam masuk dan jam pulang. Catatan wajib diisi."
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">
                        Batal
                    </button>
                    <button type="submit" form="leave-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                        Simpan
                    </button>
                </div>
            }
        >
            <form id="leave-form" onSubmit={submit} className="space-y-4">
                <Field label="Status" required error={errors.status}>
                    <Select value={data.status} onChange={(event) => setData('status', event.target.value)}>
                        <option value="sick">Sakit</option>
                        <option value="leave">Izin</option>
                    </Select>
                </Field>
                <Field label="Catatan" required error={errors.notes} hint="Contoh: demam, atau izin keperluan keluarga.">
                    <Textarea value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}

function EditModal({ row, onClose }) {
    const { data, setData, put, processing, errors } = useForm({
        check_in_at: localInput(row.check_in_at),
        check_out_at: localInput(row.check_out_at),
    });

    const submit = (event) => {
        event.preventDefault();
        put(`/attendance/${row.id}`, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title="Perbaiki jam presensi"
            description={`Status saat ini: ${titleCase(row.status)}. Perbaikan hanya bisa dalam 24 jam.`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">
                        Batal
                    </button>
                    <button type="submit" form="edit-attendance-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                        Simpan
                    </button>
                </div>
            }
        >
            <form id="edit-attendance-form" onSubmit={submit} className="space-y-4">
                <Field label="Jam masuk" required error={errors.check_in_at}>
                    <Input type="datetime-local" value={data.check_in_at} onChange={(event) => setData('check_in_at', event.target.value)} />
                </Field>
                <Field label="Jam pulang" error={errors.check_out_at} hint="Kosongkan jika belum pulang.">
                    <Input type="datetime-local" value={data.check_out_at} onChange={(event) => setData('check_out_at', event.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
