import { router, useForm } from '@inertiajs/react';
import { Archive, Download, Loader2, Trash2, Upload } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Alert,
    Card,
    DataTable,
    EmptyState,
    Field,
    Input,
    PageHeader,
    confirmDelete,
} from '../../Components/ui';
import { formatDateTime } from '../../lib/format';

const formatBytes = (bytes) => {
    const value = Number(bytes ?? 0);
    if (value < 1024) return `${value} B`;
    if (value < 1024 * 1024) return `${(value / 1024).toFixed(1)} KB`;
    return `${(value / (1024 * 1024)).toFixed(1)} MB`;
};

export default function Backup({ backups = [], retention = 7, canRestore = false }) {
    const { data, setData, post, processing, errors, reset } = useForm({ backup: null });

    const createBackup = () => {
        router.post('/settings/backup', {}, { preserveScroll: true });
    };

    const restore = (event) => {
        event.preventDefault();
        if (!data.backup) return;
        if (!window.confirm('Pulihkan data dari file backup ini? Backup pengaman dibuat otomatis, lalu semua data aplikasi saat ini diganti.')) return;

        post('/settings/backup/restore', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reset('backup'),
        });
    };

    const columns = [
        {
            key: 'name',
            label: 'Nama backup',
            render: (row) => (
                <div className="flex items-center gap-2">
                    <Archive className="h-4 w-4 shrink-0 text-slate-400" />
                    <span className="font-mono text-xs text-slate-700">{row.name}</span>
                </div>
            ),
        },
        { key: 'size', label: 'Ukuran', render: (row) => <span className="text-xs text-slate-500">{formatBytes(row.size)}</span> },
        { key: 'created_at', label: 'Dibuat', render: (row) => <span className="text-xs text-slate-500">{formatDateTime(row.created_at)}</span> },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (row) => (
                <div className="flex items-center justify-end gap-1">
                    <a
                        href={`/settings/backup/${row.name}/download`}
                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700"
                        title="Unduh backup"
                    >
                        <Download className="h-4 w-4" />
                    </a>
                    <button
                        type="button"
                        onClick={() => confirmDelete(`/settings/backup/${row.name}`, `Hapus backup ${row.name}?`)}
                        className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                        title="Hapus backup"
                    >
                        <Trash2 className="h-4 w-4" />
                    </button>
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Backup data">
            <PageHeader title="Backup data" description="Cadangkan database dan foto, lalu unduh atau pulihkan bila diperlukan.">
                <button type="button" onClick={createBackup} className="btn-primary">
                    <Archive className="h-4 w-4" /> Buat backup
                </button>
            </PageHeader>

            <Alert tone="brand">
                Halaman backup hanya dapat diakses oleh super admin. Backup otomatis dibuat setiap hari.
                {retention} backup terbaru disimpan, backup lebih lama dihapus otomatis.
                Pemulihan dibatasi 3 kali per 10 menit dan selalu membuat backup pengaman lebih dulu.
            </Alert>

            <Card className="mt-4 overflow-hidden">
                <DataTable
                    columns={columns}
                    rows={backups}
                    empty={<EmptyState icon={Archive} title="Belum ada backup" description="Klik Buat backup untuk membuat cadangan pertama." />}
                />
            </Card>

            {canRestore && (
                <Card className="mt-4 p-5">
                    <form onSubmit={restore} className="space-y-4">
                        <div>
                            <h2 className="text-sm font-semibold text-slate-900">Pulihkan dari file backup</h2>
                            <p className="mt-1 text-xs text-slate-500">
                                Unggah arsip .zip hasil backup. Data aplikasi saat ini akan diganti dengan isi backup. Sesi login, antrean, dan data migrasi tidak ikut dipulihkan.
                            </p>
                        </div>
                        <Field label="File backup (.zip)" required error={errors.backup}>
                            <Input type="file" accept=".zip,application/zip" onChange={(event) => setData('backup', event.target.files?.[0] ?? null)} />
                        </Field>
                        <div className="flex justify-end">
                            <button type="submit" disabled={processing || !data.backup} className="btn-secondary">
                                {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Upload className="h-4 w-4" />}
                                Pulihkan data
                            </button>
                        </div>
                    </form>
                </Card>
            )}
        </AppLayout>
    );
}
