import { router, useForm } from '@inertiajs/react';
import { FileText, Inbox, Loader2, Paperclip, Save, Search } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    CardHeader,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Pagination,
    Select,
    StatusBadge,
    Textarea,
} from '../../Components/ui';
import { cx, formatDateTime, titleCase } from '../../lib/format';

const formatSize = (bytes) => {
    if (!bytes) return '0 KB';
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

export default function LaporManage({ reports, counts, filters, openReport, canRespond }) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [selected, setSelected] = useState(openReport ?? null);

    useEffect(() => {
        if (openReport) setSelected(openReport);
    }, [openReport]);

    const apply = (overrides = {}) => {
        router.get(
            '/laporan/kelola',
            { ...filters, search, ...overrides },
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const columns = [
        {
            key: 'reporter',
            label: 'Pelapor',
            render: (report) => (
                <div>
                    <p className="font-medium text-slate-800">{report.reporter?.name ?? '—'}</p>
                    <p className="text-[11px] text-slate-500">
                        {[report.reporter?.role, report.reporter?.school].filter(Boolean).join(' · ') || '—'}
                    </p>
                </div>
            ),
        },
        {
            key: 'content',
            label: 'Laporan',
            render: (report) => (
                <div className="max-w-[22rem]">
                    <p className="truncate text-xs text-slate-500">Kepada: {report.addressee}</p>
                    <p className="truncate text-sm text-slate-700">{report.content}</p>
                    {report.attachments.length > 0 && (
                        <span className="mt-1 inline-flex items-center gap-1 text-[11px] text-slate-400">
                            <Paperclip className="h-3 w-3" /> {report.attachments.length} lampiran
                        </span>
                    )}
                </div>
            ),
        },
        { key: 'urgency', label: 'Urgensi', render: (report) => <StatusBadge value={report.urgency} /> },
        { key: 'status', label: 'Status', render: (report) => <StatusBadge value={report.status} /> },
        {
            key: 'created_at',
            label: 'Waktu laporan',
            render: (report) => <span className="text-xs text-slate-600">{formatDateTime(report.created_at)}</span>,
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (report) => (
                <button type="button" onClick={() => setSelected(report)} className="btn-secondary h-8 text-xs">
                    Buka
                </button>
            ),
        },
    ];

    return (
        <AppLayout title="Kelola laporan">
            <PageHeader
                title="Kelola laporan"
                description={
                    canRespond
                        ? 'Laporan pekerjaan dan kendala teknis dari staf. Beri status tanggapan agar pelapor mengetahuinya.'
                        : 'Laporan pekerjaan dan kendala teknis dari staf di sekolah Anda.'
                }
            />

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Total laporan" value={counts.total} tone="slate" />
                <Tile label="Baru" value={counts.baru} tone="sky" />
                <Tile label="Approval" value={counts.approval} tone="emerald" />
                <Tile label="Ditindaklanjuti" value={counts.ditindaklanjuti} tone="indigo" />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row sm:items-center">
                    <form
                        className="flex flex-1 gap-2 sm:max-w-sm"
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply();
                        }}
                    >
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <Input
                                value={search}
                                onChange={(event) => setSearch(event.target.value)}
                                placeholder="Cari pelapor, isi, atau tujuan…"
                                className="pl-9"
                            />
                        </div>
                        <button type="submit" className="btn-secondary">
                            Cari
                        </button>
                    </form>
                    <Select
                        value={filters.status ?? ''}
                        onChange={(event) => apply({ status: event.target.value })}
                        className="sm:max-w-[12rem]"
                    >
                        <option value="">Semua status</option>
                        <option value="baru">Baru</option>
                        <option value="approval">Approval</option>
                        <option value="ditindaklanjuti">Ditindaklanjuti</option>
                    </Select>
                    <Select
                        value={filters.urgency ?? ''}
                        onChange={(event) => apply({ urgency: event.target.value })}
                        className="sm:max-w-[12rem]"
                    >
                        <option value="">Semua urgensi</option>
                        <option value="darurat">Darurat</option>
                        <option value="segera">Segera</option>
                        <option value="biasa">Biasa</option>
                    </Select>
                    <Input
                        type="date"
                        aria-label="Tanggal mulai"
                        title="Tanggal mulai"
                        value={filters.from ?? ''}
                        max={filters.to ?? undefined}
                        onChange={(event) => apply({ from: event.target.value })}
                        className="sm:max-w-[12rem]"
                    />
                    <Input
                        type="date"
                        aria-label="Tanggal akhir"
                        title="Tanggal akhir"
                        value={filters.to ?? ''}
                        min={filters.from ?? undefined}
                        onChange={(event) => apply({ to: event.target.value })}
                        className="sm:max-w-[12rem]"
                    />
                </div>

                <DataTable
                    columns={columns}
                    rows={reports.data}
                    empty={
                        <EmptyState
                            icon={Inbox}
                            title="Belum ada laporan"
                            description="Laporan dari staf akan muncul di sini beserta status tanggapannya."
                        />
                    }
                />

                <Pagination paginator={reports} />
            </Card>

            {selected && (
                <ReportDetailModal
                    report={selected}
                    canRespond={canRespond}
                    onClose={() => setSelected(null)}
                />
            )}
        </AppLayout>
    );
}

function Tile({ label, value, tone = 'slate' }) {
    const tones = {
        slate: 'text-slate-900',
        sky: 'text-sky-700',
        emerald: 'text-emerald-700',
        indigo: 'text-indigo-700',
    };

    return (
        <div className="card p-3.5">
            <p className={cx('text-lg font-bold leading-tight tabular-nums', tones[tone])}>{value}</p>
            <p className="text-[11px] text-slate-500">{label}</p>
        </div>
    );
}

function ReportDetailModal({ report, canRespond, onClose }) {
    const { data, setData, put, processing, errors } = useForm({
        status: report.status === 'ditindaklanjuti' ? 'ditindaklanjuti' : 'approval',
        response: report.response ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        put(`/laporan/${report.id}/tanggapan`, {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            size="max-w-2xl"
            title="Detail laporan"
            description={`${report.reporter?.name ?? 'Staf'} · ${formatDateTime(report.created_at)}`}
            footer={
                canRespond ? (
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-[11px] text-slate-500">
                            Pelapor mendapat notifikasi saat status atau catatan tanggapan disimpan.
                        </span>
                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={onClose} className="btn-secondary">
                                Tutup
                            </button>
                            <button type="submit" form="report-response-form" disabled={processing} className="btn-primary">
                                {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                                Simpan tanggapan
                            </button>
                        </div>
                    </div>
                ) : (
                    <div className="flex justify-end">
                        <button type="button" onClick={onClose} className="btn-secondary">
                            Tutup
                        </button>
                    </div>
                )
            }
        >
            <div className="space-y-4">
                <div className="flex flex-wrap items-center gap-2">
                    <StatusBadge value={report.urgency} />
                    <StatusBadge value={report.status} />
                    <Badge tone="slate">Kepada: {report.addressee}</Badge>
                </div>

                <div className="grid gap-2 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3 text-xs sm:grid-cols-2">
                    <Info label="Pelapor" value={report.reporter?.name ?? '—'} />
                    <Info label="Peran" value={report.reporter?.role ?? '—'} />
                    <Info label="Sekolah" value={report.reporter?.school ?? '—'} />
                    <Info label="Waktu laporan" value={formatDateTime(report.created_at)} />
                </div>

                <div>
                    <p className="mb-1 text-xs font-semibold uppercase tracking-wide text-slate-400">Isi laporan</p>
                    <p className="whitespace-pre-line text-sm leading-relaxed text-slate-700">{report.content}</p>
                </div>

                {report.attachments.length > 0 && (
                    <div>
                        <p className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-400">Lampiran</p>
                        <div className="flex flex-wrap gap-2">
                            {report.attachments.map((attachment) =>
                                attachment.is_image ? (
                                    <a
                                        key={attachment.id}
                                        href={attachment.download_url}
                                        className="flex items-center gap-2 rounded-lg border border-slate-200 bg-white py-1 pl-1 pr-2.5 text-xs text-slate-600 hover:border-slate-300"
                                        title={`Unduh ${attachment.name}`}
                                    >
                                        <img src={attachment.url} alt={attachment.name} className="h-10 w-10 rounded object-cover" />
                                        <span className="max-w-[10rem] truncate">{attachment.name}</span>
                                    </a>
                                ) : (
                                    <a
                                        key={attachment.id}
                                        href={attachment.download_url}
                                        className="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-600 hover:border-slate-300"
                                        title={`Unduh ${attachment.name}`}
                                    >
                                        <FileText className="h-4 w-4 shrink-0 text-slate-400" />
                                        <span className="max-w-[12rem] truncate">{attachment.name}</span>
                                        <span className="shrink-0 text-[10px] text-slate-400">{formatSize(attachment.size)}</span>
                                    </a>
                                )
                            )}
                        </div>
                    </div>
                )}

                {canRespond ? (
                    <form id="report-response-form" onSubmit={submit} className="space-y-3 rounded-xl border border-slate-200 px-4 py-4">
                        <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Tanggapan super admin</p>
                        {report.responded_at && (
                            <p className="text-[11px] text-slate-500">
                                Terakhir ditanggapi {report.responded_by ? `oleh ${report.responded_by} ` : ''}
                                {formatDateTime(report.responded_at)}
                            </p>
                        )}
                        <Field label="Status tanggapan" required error={errors.status}>
                            <Select value={data.status} onChange={(event) => setData('status', event.target.value)}>
                                <option value="approval">Approval</option>
                                <option value="ditindaklanjuti">Ditindaklanjuti</option>
                            </Select>
                        </Field>
                        <Field label="Catatan tanggapan" error={errors.response} hint={`Terkait laporan: ${titleCase(report.status)}. Catatan boleh kosong.`}>
                            <Textarea
                                rows={3}
                                value={data.response}
                                onChange={(event) => setData('response', event.target.value)}
                                placeholder="Tulis tanggapan atau tindak lanjut…"
                                maxLength={2000}
                            />
                        </Field>
                    </form>
                ) : (
                    <div className="rounded-xl border border-brand-100 bg-brand-50/60 px-4 py-3">
                        <div className="flex flex-wrap items-center gap-2 text-xs">
                            <span className="font-semibold text-brand-800">Tanggapan super admin</span>
                            <StatusBadge value={report.status} />
                            {report.responded_at && (
                                <span className="text-slate-500">{formatDateTime(report.responded_at)}</span>
                            )}
                        </div>
                        <p className="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-700">
                            {report.response || 'Belum ada catatan tambahan.'}
                        </p>
                    </div>
                )}
            </div>
        </Modal>
    );
}

function Info({ label, value }) {
    return (
        <div className="min-w-0">
            <p className="text-[11px] text-slate-500">{label}</p>
            <p className="truncate font-medium text-slate-700">{value}</p>
        </div>
    );
}
