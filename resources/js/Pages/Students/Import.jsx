import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, FileUp, Loader2 } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Alert, Card, CardHeader, Field, PageHeader, Select } from '../../Components/ui';

export default function StudentsImport({ schools, branches, failures = [] }) {
    const form = useForm({
        school_id: schools[0]?.id ?? '',
        branch_id: '',
        file: null,
    });

    const branchesFor = (schoolId) => branches.filter((branch) => branch.school_id === schoolId);

    const submit = (event) => {
        event.preventDefault();
        form.post('/students/import', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => form.reset('file'),
        });
    };

    return (
        <AppLayout title="Impor siswa">
            <PageHeader
                title="Impor siswa"
                description="Impor data siswa dari file Excel atau CSV. Setiap baris divalidasi dengan aturan yang sama seperti formulir siswa. Baris yang gagal tidak disimpan dan ditampilkan di laporan di bawah."
            >
                <Link href="/students" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
                <a href="/students/import/template" className="btn-secondary">
                    <Download className="h-4 w-4" /> Template
                </a>
            </PageHeader>

            <Card>
                <CardHeader
                    title="Dari file Excel atau CSV"
                    description="Sheet pertama Excel (.xlsx) atau CSV (UTF-8, pemisah koma). Kolom wajib: full_name, gender (male/female), status (active/inactive/graduated/transferred). Kolom opsional: nickname, nisn, nis, grade_level, classroom, enrollment_year, birth_place, birth_date, religion, blood_type, email, phone, address, guardian_name, guardian_relation, guardian_phone, guardian_email, guardian_occupation, notes."
                />
                <form onSubmit={submit} className="space-y-4 p-4 sm:p-5">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Sekolah" required error={form.errors.school_id}>
                            <Select
                                value={form.data.school_id}
                                onChange={(event) => form.setData((values) => ({ ...values, school_id: event.target.value, branch_id: '' }))}
                            >
                                {schools.map((school) => (
                                    <option key={school.id} value={school.id}>{school.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Cabang" error={form.errors.branch_id}>
                            <Select value={form.data.branch_id} onChange={(event) => form.setData('branch_id', event.target.value)}>
                                <option value="">Tanpa cabang tertentu</option>
                                {branchesFor(form.data.school_id).map((branch) => (
                                    <option key={branch.id} value={branch.id}>{branch.name}</option>
                                ))}
                            </Select>
                        </Field>
                    </div>

                    <Field
                        label="File Excel atau CSV"
                        required
                        error={form.errors.file}
                        hint="Excel (.xlsx) atau CSV, maksimal 2 MB. Tulis tanggal lahir sebagai teks YYYY-MM-DD. NISN dan nomor telepon sebaiknya diformat teks agar angka nol di depan tidak hilang."
                    >
                        <input
                            type="file"
                            accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                            onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
                            className="input file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-xs file:font-semibold"
                        />
                    </Field>

                    <div className="flex items-center justify-between gap-3">
                        <p className="text-[11px] leading-relaxed text-slate-500">
                            Isi sel disimpan sebagai teks biasa. Mengunggah ulang file yang sama akan melaporkan NISN yang sudah ada sebagai baris gagal.
                        </p>
                        <button type="submit" disabled={form.processing || !form.data.file} className="btn-primary shrink-0">
                            {form.processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <FileUp className="h-4 w-4" />}
                            Impor file
                        </button>
                    </div>
                </form>
            </Card>

            {failures.length > 0 && (
                <Card className="mt-4 overflow-hidden">
                    <CardHeader
                        title={`Laporan baris gagal (${failures.length})`}
                        description="Baris berikut tidak disimpan. Perbaiki file lalu unggah ulang."
                    />
                    <div className="overflow-x-auto">
                        <table className="min-w-full">
                            <thead className="bg-slate-50/80">
                                <tr>
                                    <th scope="col" className="th w-20">Baris</th>
                                    <th scope="col" className="th">Nama</th>
                                    <th scope="col" className="th">Masalah</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {failures.map((failure) => (
                                    <tr key={failure.row}>
                                        <td className="td tabular-nums text-slate-500">{failure.row}</td>
                                        <td className="td font-medium text-slate-800">{failure.name}</td>
                                        <td className="td text-rose-700">
                                            <ul className="space-y-1">
                                                {(failure.errors ?? []).map((message, index) => (
                                                    <li key={index}>{message}</li>
                                                ))}
                                            </ul>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            <div className="mt-3">
                <Alert tone="brand">
                    <span className="font-semibold">Format template CSV aman dari formula injection.</span> Sel yang diawali
                    karakter rumus seperti =, +, -, atau @ diberi awalan tanda kutip saat diunduh, sehingga Excel menampilkannya
                    sebagai teks.
                </Alert>
            </div>
        </AppLayout>
    );
}
