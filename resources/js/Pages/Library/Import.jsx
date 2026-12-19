import { useForm, usePage } from '@inertiajs/react';
import { Download, FileUp, Loader2, Upload } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, Field, Input, PageHeader, Select, Textarea } from '../../Components/ui';

export default function Import({ schools, branches }) {
    const { errors = {} } = usePage().props;

    const csv = useForm({
        school_id: schools[0]?.id ?? '',
        branch_id: '',
        file: null,
    });

    const isbnForm = useForm({
        school_id: schools[0]?.id ?? '',
        branch_id: '',
        isbns: '',
        total_copies: 1,
    });

    const branchesFor = (schoolId) => branches.filter((branch) => branch.school_id === schoolId);

    const submitCsv = (event) => {
        event.preventDefault();
        csv.post('/library/import', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => csv.reset('file'),
        });
    };

    const submitIsbns = (event) => {
        event.preventDefault();
        isbnForm.post('/library/import/isbns', { preserveScroll: true });
    };

    return (
        <AppLayout title="Impor buku">
            <PageHeader
                title="Impor buku"
                description="Impor katalog yang sudah ada dari file Excel atau CSV, atau tambahkan judul dari daftar ISBN. Menjalankan ulang impor hanya menambahkan data yang belum ada."
            >
                <a href="/library/import/template" className="btn-secondary">
                    <Download className="h-4 w-4" /> Template
                </a>
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Dari file Excel atau CSV"
                        description="Sheet pertama Excel (.xlsx) atau CSV. Kolom wajib: title. Opsional: author, publisher, published_year, isbn, barcode, category, shelf_location, language, total_copies, available_copies."
                    />
                    <form onSubmit={submitCsv} className="space-y-4 p-4 sm:p-5">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Sekolah" required error={csv.errors.school_id}>
                                <Select
                                    value={csv.data.school_id}
                                    onChange={(event) => csv.setData((values) => ({ ...values, school_id: event.target.value, branch_id: '' }))}
                                >
                                    {schools.map((school) => (
                                        <option key={school.id} value={school.id}>{school.name}</option>
                                    ))}
                                </Select>
                            </Field>
                            <Field label="Cabang" error={csv.errors.branch_id}>
                                <Select value={csv.data.branch_id} onChange={(event) => csv.setData('branch_id', event.target.value)}>
                                    <option value="">Tanpa cabang tertentu</option>
                                    {branchesFor(csv.data.school_id).map((branch) => (
                                        <option key={branch.id} value={branch.id}>{branch.name}</option>
                                    ))}
                                </Select>
                            </Field>
                        </div>

                        <Field label="File Excel atau CSV" required error={csv.errors.file} hint="Excel (.xlsx) atau CSV (UTF-8, pemisah koma), maksimal 2 MB.">
                            <input
                                type="file"
                                accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                                onChange={(event) => csv.setData('file', event.target.files?.[0] ?? null)}
                                className="input file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold"
                            />
                        </Field>

                        <div className="flex items-center justify-between gap-3">
                            <p className="text-[11px] leading-relaxed text-slate-500">
                                Baris dengan barcode atau ISBN yang sama dilewati, jadi mengunggah file yang sama dua kali aman.
                            </p>
                            <button type="submit" disabled={csv.processing || !csv.data.file} className="btn-primary shrink-0">
                                {csv.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <FileUp className="h-4 w-4" />}
                                Impor file
                            </button>
                        </div>
                    </form>
                </Card>

                <Card>
                    <CardHeader
                        title="Dari daftar ISBN"
                        description="Tempel atau pindai satu ISBN per baris (maksimal 50). Detail diambil dari pencarian ISBN online."
                    />
                    <form onSubmit={submitIsbns} className="space-y-4 p-4 sm:p-5">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="Sekolah" required error={isbnForm.errors.school_id}>
                                <Select
                                    value={isbnForm.data.school_id}
                                    onChange={(event) => isbnForm.setData((values) => ({ ...values, school_id: event.target.value, branch_id: '' }))}
                                >
                                    {schools.map((school) => (
                                        <option key={school.id} value={school.id}>{school.name}</option>
                                    ))}
                                </Select>
                            </Field>
                            <Field label="Cabang" error={isbnForm.errors.branch_id}>
                                <Select value={isbnForm.data.branch_id} onChange={(event) => isbnForm.setData('branch_id', event.target.value)}>
                                    <option value="">Tanpa cabang tertentu</option>
                                    {branchesFor(isbnForm.data.school_id).map((branch) => (
                                        <option key={branch.id} value={branch.id}>{branch.name}</option>
                                    ))}
                                </Select>
                            </Field>
                        </div>

                        <Field label="Daftar ISBN" required error={isbnForm.errors.isbns}>
                            <Textarea
                                rows={6}
                                value={isbnForm.data.isbns}
                                onChange={(event) => isbnForm.setData('isbns', event.target.value)}
                                className="font-mono text-xs"
                                placeholder={'9780140328721\n9786020000111'}
                            />
                        </Field>

                        <Field label="Eksemplar per judul" required error={isbnForm.errors.total_copies}>
                            <Input
                                type="number"
                                min="1"
                                max="9999"
                                value={isbnForm.data.total_copies}
                                onChange={(event) => isbnForm.setData('total_copies', event.target.value)}
                            />
                        </Field>

                        <div className="flex items-center justify-between gap-3">
                            <p className="text-[11px] leading-relaxed text-slate-500">
                                ISBN yang sudah ada di katalog dilewati. Judul yang tidak ditemukan dilaporkan, tidak dibuat.
                            </p>
                            <button type="submit" disabled={isbnForm.processing} className="btn-primary shrink-0">
                                {isbnForm.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Upload className="h-4 w-4" />}
                                Tambah dari ISBN
                            </button>
                        </div>
                    </form>
                </Card>
            </div>

            {errors.file && <p className="mt-3 text-xs text-rose-600">{errors.file}</p>}
        </AppLayout>
    );
}
