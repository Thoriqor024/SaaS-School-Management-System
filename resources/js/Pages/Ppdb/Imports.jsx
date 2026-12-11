import { Link, useForm } from '@inertiajs/react';
import { FileSpreadsheet, Loader2, Upload } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, DataTable, Field, Input, PageHeader, Select, confirmDelete } from '../../Components/ui';
import { formatDateTime, formatNumber } from '../../lib/format';

export default function PpdbImports({ imports, schools, canManage }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        school_id: schools[0]?.id ?? '',
        period_label: `PPDB ${new Date().getFullYear()}/${new Date().getFullYear() + 1}`,
        file: null,
    });

    const submit = (event) => {
        event.preventDefault();
        post('/ppdb/imports', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reset('file'),
        });
    };

    return (
        <AppLayout title="Impor data pendaftar">
            <PageHeader
                title="Data asal pendaftar"
                description="Unggah berkas pendaftar (PDF berteks atau CSV). Sistem membaca nama sekolah asal, lalu mencocokkannya dengan daftar sekolah sasaran."
            >
                <Link href="/ppdb/targets" className="btn-secondary">Sekolah sasaran</Link>
                <Link href="/ppdb/reports" className="btn-primary">Laporan</Link>
            </PageHeader>

            {canManage && (
                <Card className="mb-4">
                    <CardHeader
                        title="Unggah berkas pendaftar"
                        description="PDF harus punya lapisan teks; hasil pindai tidak terbaca. Kolom CSV: Asal Sekolah dan Jumlah (opsional)."
                    />
                    <form onSubmit={submit} className="grid gap-4 p-5 sm:grid-cols-3">
                        <Field label="Sekolah PPDB" error={errors.school_id} required>
                            <Select value={data.school_id} onChange={(event) => setData('school_id', event.target.value)}>
                                {schools.map((school) => (
                                    <option key={school.id} value={school.id}>{school.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Periode" error={errors.period_label} required>
                            <Input value={data.period_label} onChange={(event) => setData('period_label', event.target.value)} />
                        </Field>
                        <Field label="Berkas (PDF atau CSV)" error={errors.file} required>
                            <input
                                type="file"
                                accept=".pdf,.csv,text/csv,application/pdf"
                                onChange={(event) => setData('file', event.target.files?.[0] ?? null)}
                                className="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200"
                            />
                        </Field>
                        <div className="sm:col-span-3">
                            <button type="submit" disabled={processing || !data.file} className="btn-primary">
                                {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Upload className="h-4 w-4" />}
                                Unggah dan cocokkan
                            </button>
                        </div>
                    </form>
                </Card>
            )}

            <Card className="overflow-hidden">
                <CardHeader title="Berkas yang sudah diimpor" description="Buka salah satu berkas untuk memetakan baris yang belum cocok otomatis." />
                <DataTable
                    columns={[
                        {
                            key: 'original_name',
                            label: 'Berkas',
                            render: (row) => (
                                <div>
                                    <Link href={`/ppdb/imports/${row.id}`} className="font-medium text-brand-700 hover:underline">
                                        {row.period_label}
                                    </Link>
                                    <p className="mt-0.5 text-xs text-slate-500">{row.original_name} · {row.format.toUpperCase()} · {row.school}</p>
                                </div>
                            ),
                        },
                        {
                            key: 'match_rate',
                            label: 'Cocok',
                            render: (row) => (
                                <Badge tone={row.match_rate >= 90 ? 'emerald' : row.match_rate >= 60 ? 'amber' : 'rose'}>
                                    {row.matched_rows}/{row.total_rows} · {row.match_rate}%
                                </Badge>
                            ),
                        },
                        {
                            key: 'unmatched_rows',
                            label: 'Perlu dipetakan',
                            render: (row) => (row.unmatched_rows > 0
                                ? <span className="text-xs font-medium text-rose-600">{formatNumber(row.unmatched_rows)} baris</span>
                                : <span className="text-xs text-slate-400">Tidak ada</span>),
                        },
                        { key: 'parsed_at', label: 'Diimpor', render: (row) => formatDateTime(row.parsed_at), hideOnMobile: true },
                        {
                            key: 'actions',
                            label: '',
                            render: (row) => (
                                <div className="flex justify-end gap-3">
                                    <Link href={`/ppdb/imports/${row.id}`} className="btn-secondary btn-sm">Periksa</Link>
                                    {canManage && (
                                        <button
                                            type="button"
                                            onClick={() => confirmDelete(`/ppdb/imports/${row.id}`, 'Hapus impor ini beserta seluruh barisnya?')}
                                            className="text-xs font-medium text-rose-600 hover:underline"
                                        >
                                            Hapus
                                        </button>
                                    )}
                                </div>
                            ),
                        },
                    ]}
                    rows={imports}
                    empty={<p className="px-5 py-10 text-center text-sm text-slate-500">Belum ada berkas pendaftar yang diunggah.</p>}
                />
                <div className="border-t border-slate-100 px-5 py-4 text-xs leading-relaxed text-slate-500">
                    <FileSpreadsheet className="mr-1.5 inline h-3.5 w-3.5 align-[-2px]" />
                    Hanya nama sekolah asal yang disimpan. Berkas asli dihapus dari penyimpanan setelah dibaca, jadi data siswa tidak menumpuk.
                </div>
            </Card>
        </AppLayout>
    );
}
