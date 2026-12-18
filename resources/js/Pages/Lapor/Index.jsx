import { useForm } from '@inertiajs/react';
import {
    Camera,
    FileText,
    Loader2,
    MessageSquareWarning,
    Paperclip,
    Pencil,
    Plus,
    Save,
    Send,
    X,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    CardHeader,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Select,
    StatusBadge,
    Textarea,
} from '../../Components/ui';
import { cx, formatDateTime } from '../../lib/format';

const URGENCIES = [
    { value: 'biasa', label: 'Biasa', hint: 'Bisa ditangani sesuai jadwal.' },
    { value: 'segera', label: 'Segera', hint: 'Perlu ditangani dalam waktu dekat.' },
    { value: 'darurat', label: 'Darurat', hint: 'Menghentikan pekerjaan atau berbahaya.' },
];

const MAX_ATTACHMENTS = 3;
const MAX_SIZE_MB = 5;

const formatSize = (bytes) => {
    if (!bytes) return '0 KB';
    if (bytes < 1024 * 1024) return `${Math.max(1, Math.round(bytes / 1024))} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

export default function LaporIndex({ reports }) {
    const [formOpen, setFormOpen] = useState(false);
    const [editing, setEditing] = useState(null);

    const counts = useMemo(() => {
        const base = { total: reports.length, baru: 0, approval: 0, ditindaklanjuti: 0 };
        reports.forEach((report) => {
            if (base[report.status] !== undefined) base[report.status] += 1;
        });
        return base;
    }, [reports]);

    const openCreate = () => {
        setEditing(null);
        setFormOpen(true);
    };

    const openEdit = (report) => {
        setEditing(report);
        setFormOpen(true);
    };

    const closeForm = () => {
        setFormOpen(false);
        setEditing(null);
    };

    return (
        <AppLayout title="Laporan saya">
            <PageHeader
                title="Laporan saya"
                description="Kirim laporan pekerjaan atau kendala teknis. Semua laporan dikumpulkan ke super admin dan dipakai untuk pengembangan serta perbaikan kebijakan."
            >
                <button type="button" onClick={openCreate} className="btn-primary">
                    <Plus className="h-4 w-4" /> Buat laporan
                </button>
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Total laporan" value={counts.total} />
                <Tile label="Baru" value={counts.baru} tone="sky" />
                <Tile label="Approval" value={counts.approval} tone="emerald" />
                <Tile label="Ditindaklanjuti" value={counts.ditindaklanjuti} tone="indigo" />
            </div>

            {reports.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={MessageSquareWarning}
                        title="Belum ada laporan"
                        description="Klik “Buat laporan” untuk mengirim laporan pekerjaan atau kendala teknis."
                        action={
                            <button type="button" onClick={openCreate} className="btn-primary">
                                <Plus className="h-4 w-4" /> Buat laporan
                            </button>
                        }
                    />
                </Card>
            ) : (
                <div className="space-y-3">
                    {reports.map((report) => (
                        <Card key={report.id}>
                            <CardHeader
                                title={report.addressee}
                                description={`Ditujukan ke: ${report.addressee}`}
                                action={
                                    <div className="flex flex-wrap items-center justify-end gap-1.5">
                                        <StatusBadge value={report.urgency} />
                                        <StatusBadge value={report.status} />
                                    </div>
                                }
                            />
                            <div className="space-y-3 px-5 py-4">
                                <p className="whitespace-pre-line text-sm leading-relaxed text-slate-700">{report.content}</p>

                                {report.attachments.length > 0 && (
                                    <div className="flex flex-wrap gap-2">
                                        {report.attachments.map((attachment) =>
                                            attachment.is_image ? (
                                                <a
                                                    key={attachment.id}
                                                    href={attachment.download_url}
                                                    className="group flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 py-1 pl-1 pr-2.5 text-xs text-slate-600 hover:border-slate-300"
                                                    title={`Unduh ${attachment.name}`}
                                                >
                                                    <img
                                                        src={attachment.url}
                                                        alt={attachment.name}
                                                        className="h-8 w-8 rounded object-cover"
                                                    />
                                                    <span className="max-w-[10rem] truncate">{attachment.name}</span>
                                                </a>
                                            ) : (
                                                <a
                                                    key={attachment.id}
                                                    href={attachment.download_url}
                                                    className="flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-2 text-xs text-slate-600 hover:border-slate-300"
                                                    title={`Unduh ${attachment.name}`}
                                                >
                                                    <Paperclip className="h-3.5 w-3.5 text-slate-400" />
                                                    <span className="max-w-[12rem] truncate">{attachment.name}</span>
                                                </a>
                                            )
                                        )}
                                    </div>
                                )}

                                {(report.responded_at || report.response || report.status !== 'baru') && (
                                    <div className="rounded-xl border border-brand-100 bg-brand-50/60 px-4 py-3">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <span className="font-semibold text-brand-800">Tanggapan super admin</span>
                                            <StatusBadge value={report.status} />
                                            {report.responded_by && (
                                                <span className="text-brand-700">oleh {report.responded_by}</span>
                                            )}
                                            {report.responded_at && (
                                                <span className="text-slate-500">· {formatDateTime(report.responded_at)}</span>
                                            )}
                                        </div>
                                        <p className="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-700">
                                            {report.response || 'Belum ada catatan tambahan.'}
                                        </p>
                                    </div>
                                )}

                                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 text-[11px] text-slate-500">
                                    <span>
                                        Dilaporkan {formatDateTime(report.created_at)}
                                        {report.updated_at && report.updated_at !== report.created_at && (
                                            <> · Diperbarui {formatDateTime(report.updated_at)}</>
                                        )}
                                    </span>
                                    <button type="button" onClick={() => openEdit(report)} className="btn-secondary h-8 text-xs">
                                        <Pencil className="h-3.5 w-3.5" /> Edit laporan
                                    </button>
                                </div>
                            </div>
                        </Card>
                    ))}
                </div>
            )}

            {formOpen && <ReportFormModal report={editing} onClose={closeForm} />}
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

function ReportFormModal({ report, onClose }) {
    const isEdit = Boolean(report);
    const fileInputRef = useRef(null);
    const cameraInputRef = useRef(null);
    const [removed, setRemoved] = useState([]);
    const [notice, setNotice] = useState('');

    const { data, setData, post, transform, processing, errors } = useForm({
        addressee: report?.addressee ?? '',
        urgency: report?.urgency ?? 'biasa',
        content: report?.content ?? '',
        attachments: [],
    });

    const keptExisting = (report?.attachments ?? []).filter((attachment) => !removed.includes(attachment.id));
    const totalAttachments = keptExisting.length + data.attachments.length;
    const attachmentError =
        errors.attachments ??
        Object.entries(errors).find(([key]) => key.startsWith('attachments.'))?.[1] ??
        null;

    const addFiles = (fileList) => {
        const files = Array.from(fileList ?? []);
        if (files.length === 0) return;

        const room = MAX_ATTACHMENTS - totalAttachments;
        if (room <= 0) {
            setNotice(`Maksimal ${MAX_ATTACHMENTS} lampiran.`);
            return;
        }

        const accepted = files.slice(0, room);
        setNotice(files.length > room ? `Hanya ${accepted.length} file yang ditambahkan karena batas ${MAX_ATTACHMENTS} lampiran.` : '');
        setData('attachments', [...data.attachments, ...accepted]);
    };

    const removePending = (index) => {
        setData(
            'attachments',
            data.attachments.filter((_, position) => position !== index)
        );
    };

    const toggleExisting = (id) => {
        setRemoved((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));
        setNotice('');
    };

    const submit = (event) => {
        event.preventDefault();
        transform((current) => ({
            ...current,
            ...(isEdit ? { _method: 'put', remove_attachments: removed } : {}),
        }));
        post(isEdit ? `/laporan/${report.id}` : '/laporan', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            size="max-w-2xl"
            title={isEdit ? 'Edit laporan' : 'Buat laporan'}
            description={
                isEdit
                    ? 'Perbarui data laporan yang salah tanpa membuat laporan baru.'
                    : 'Laporan dikirim atas nama akun Anda dan dikumpulkan ke super admin.'
            }
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">
                        Batal
                    </button>
                    <button type="submit" form="report-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : isEdit ? <Save className="h-4 w-4" /> : <Send className="h-4 w-4" />}
                        {isEdit ? 'Simpan perubahan' : 'Kirim laporan'}
                    </button>
                </div>
            }
        >
            <form id="report-form" onSubmit={submit} className="space-y-4">
                <Field label="Ditujukan ke" required error={errors.addressee} hint="Boleh nama perorangan atau bidang, contoh: Bagian Keuangan.">
                    <Input
                        value={data.addressee}
                        onChange={(event) => setData('addressee', event.target.value)}
                        placeholder="nama atau bidang yang dituju"
                        maxLength={150}
                        required
                    />
                </Field>

                <Field label="Tingkat urgensi" required error={errors.urgency} hint={URGENCIES.find((item) => item.value === data.urgency)?.hint}>
                    <Select value={data.urgency} onChange={(event) => setData('urgency', event.target.value)}>
                        {URGENCIES.map((urgency) => (
                            <option key={urgency.value} value={urgency.value}>
                                {urgency.label}
                            </option>
                        ))}
                    </Select>
                </Field>

                <Field label="Isi laporan" required error={errors.content} hint="Jelaskan laporan pekerjaan atau kendala teknis secara singkat dan jelas.">
                    <Textarea
                        rows={5}
                        value={data.content}
                        onChange={(event) => setData('content', event.target.value)}
                        placeholder="Tulis laporan pekerjaan atau kendala teknis…"
                        maxLength={5000}
                        required
                    />
                </Field>

                <Field
                    label="Lampiran (opsional)"
                    error={attachmentError}
                    hint={`Foto atau dokumen, maksimal ${MAX_ATTACHMENTS} file, ${MAX_SIZE_MB} MB per file.`}
                >
                    <div className="space-y-3">
                        {(keptExisting.length > 0 || removed.length > 0) && (report?.attachments?.length ?? 0) > 0 && (
                            <ul className="space-y-1.5">
                                {report.attachments.map((attachment) => {
                                    const isRemoved = removed.includes(attachment.id);
                                    return (
                                        <li
                                            key={attachment.id}
                                            className={cx(
                                                'flex items-center gap-2 rounded-lg border px-2.5 py-2 text-xs',
                                                isRemoved ? 'border-rose-200 bg-rose-50 text-slate-400 line-through' : 'border-slate-200 bg-slate-50 text-slate-700'
                                            )}
                                        >
                                            {attachment.is_image ? (
                                                <img src={attachment.url} alt={attachment.name} className="h-8 w-8 rounded object-cover" />
                                            ) : (
                                                <FileText className="h-4 w-4 shrink-0 text-slate-400" />
                                            )}
                                            <span className="min-w-0 flex-1 truncate">{attachment.name}</span>
                                            <span className="shrink-0 text-[10px] text-slate-400">{formatSize(attachment.size)}</span>
                                            <button
                                                type="button"
                                                onClick={() => toggleExisting(attachment.id)}
                                                className={cx(
                                                    'shrink-0 rounded-md px-2 py-1 text-[11px] font-medium',
                                                    isRemoved ? 'bg-white text-slate-600 hover:bg-slate-100' : 'text-rose-600 hover:bg-rose-50'
                                                )}
                                            >
                                                {isRemoved ? 'Batalkan' : 'Hapus'}
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}

                        {data.attachments.length > 0 && (
                            <ul className="space-y-1.5">
                                {data.attachments.map((file, index) => (
                                    <li
                                        key={`${file.name}-${index}`}
                                        className="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-700"
                                    >
                                        <Paperclip className="h-4 w-4 shrink-0 text-slate-400" />
                                        <span className="min-w-0 flex-1 truncate">{file.name}</span>
                                        <span className="shrink-0 text-[10px] text-slate-400">{formatSize(file.size)}</span>
                                        <button
                                            type="button"
                                            onClick={() => removePending(index)}
                                            className="shrink-0 rounded-md p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                            title="Buang file"
                                        >
                                            <X className="h-3.5 w-3.5" />
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}

                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={() => fileInputRef.current?.click()}
                                className="btn-secondary h-9 text-xs"
                                disabled={totalAttachments >= MAX_ATTACHMENTS}
                            >
                                <Paperclip className="h-3.5 w-3.5" /> Pilih file
                            </button>
                            <button
                                type="button"
                                onClick={() => cameraInputRef.current?.click()}
                                className="btn-secondary h-9 text-xs"
                                disabled={totalAttachments >= MAX_ATTACHMENTS}
                            >
                                <Camera className="h-3.5 w-3.5" /> Ambil gambar
                            </button>
                            <span className="self-center text-[11px] text-slate-400">
                                {totalAttachments}/{MAX_ATTACHMENTS} lampiran
                            </span>
                        </div>

                        <input
                            ref={fileInputRef}
                            type="file"
                            multiple
                            accept="image/jpeg,image/png,image/webp,application/pdf,.doc,.docx,.xls,.xlsx,.txt"
                            className="hidden"
                            onChange={(event) => {
                                addFiles(event.target.files);
                                event.target.value = '';
                            }}
                        />
                        <input
                            ref={cameraInputRef}
                            type="file"
                            accept="image/*"
                            capture="environment"
                            className="hidden"
                            onChange={(event) => {
                                addFiles(event.target.files);
                                event.target.value = '';
                            }}
                        />

                        {notice && <p className="text-[11px] font-medium text-amber-700">{notice}</p>}
                    </div>
                </Field>

                {!isEdit && (
                    <p className="flex items-start gap-2 rounded-lg bg-slate-50 px-3 py-2 text-[11px] leading-relaxed text-slate-500">
                        <Badge tone="slate">Info</Badge>
                        Nama pelapor, tanggal, dan waktu laporan dicatat otomatis. Status tanggapan diisi oleh super admin
                        (approval atau ditindaklanjuti).
                    </p>
                )}
            </form>
        </Modal>
    );
}
