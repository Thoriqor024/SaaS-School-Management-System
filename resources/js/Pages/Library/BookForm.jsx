import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, Save, ScanLine, Sparkles } from 'lucide-react';
import { useMemo } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, Field, Input, PageHeader, Select, Textarea } from '../../Components/ui';
import { useAuthUser } from '../../lib/auth';
import { languageLabel } from '../../lib/format';

export default function BookForm({ book, prefill = {}, categories, schools, branches }) {
    const isEdit = Boolean(book);
    const initial = book ?? prefill ?? {};
    const fromIsbn = !isEdit && Boolean(prefill?.isbn && (prefill?.title || prefill?.author));
    const authUser = useAuthUser();

    // Group-wide roles can pick any school; default to the account's own school so
    // records are not filed under the wrong branch.
    const defaultSchoolId = authUser?.school?.id ?? schools[0]?.id ?? '';

    const { data, setData, post, put, processing, errors } = useForm({
        school_id: book?.school_id ?? defaultSchoolId,
        branch_id: book?.branch_id ?? '',
        book_category_id: book?.book_category_id ?? '',
        title: initial.title ?? '',
        author: initial.author ?? '',
        publisher: initial.publisher ?? '',
        published_year: initial.published_year ?? '',
        isbn: initial.isbn ?? '',
        barcode: book?.barcode ?? '',
        shelf_location: initial.shelf_location ?? '',
        language: initial.language ?? 'Indonesian',
        total_copies: book?.total_copies ?? 1,
        available_copies: book?.available_copies ?? 1,
        description: initial.description ?? '',
    });

    const visibleBranches = useMemo(() => branches.filter((branch) => branch.school_id === data.school_id), [branches, data.school_id]);

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/library/books/${book.id}`);
        else post('/library/books');
    };

    return (
        <AppLayout title={isEdit ? 'Ubah buku' : 'Tambah buku'}>
            <PageHeader
                title={isEdit ? `Ubah ${book.title}` : 'Tambah buku'}
                description="Biarkan barcode kosong dan sistem akan membuatnya otomatis untuk cetak label."
            >
                <Link href="/library/books" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
            </PageHeader>

            {fromIsbn && (
                <div className="mb-4 flex items-start gap-2.5 rounded-xl border border-violet-200 bg-violet-50 px-4 py-3 text-xs text-violet-800">
                    <Sparkles className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>
                        Detail untuk ISBN <span className="font-mono">{prefill.isbn}</span> telah diisi dari{' '}
                        {prefill.source ?? 'pencarian ISBN'}. Periksa sebelum menyimpan.
                    </p>
                </div>
            )}

            <form onSubmit={submit} className="space-y-4">
                <Card>
                    <CardHeader title="Detail bibliografi" />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Judul" required error={errors.title} className="sm:col-span-2">
                            <Input value={data.title} onChange={(e) => setData('title', e.target.value)} required />
                        </Field>
                        <Field label="Kategori" error={errors.book_category_id}>
                            <Select value={data.book_category_id} onChange={(e) => setData('book_category_id', e.target.value)}>
                                <option value="">Tanpa kategori</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>{category.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Penulis" error={errors.author}>
                            <Input value={data.author} onChange={(e) => setData('author', e.target.value)} />
                        </Field>
                        <Field label="Penerbit" error={errors.publisher}>
                            <Input value={data.publisher} onChange={(e) => setData('publisher', e.target.value)} />
                        </Field>
                        <Field label="Tahun terbit" error={errors.published_year}>
                            <Input type="number" value={data.published_year} onChange={(e) => setData('published_year', e.target.value)} />
                        </Field>
                        <Field label="ISBN" error={errors.isbn}>
                            <Input value={data.isbn} onChange={(e) => setData('isbn', e.target.value)} />
                        </Field>
                        <Field label="Bahasa" error={errors.language}>
                            <Select value={data.language} onChange={(e) => setData('language', e.target.value)}>
                                {['Indonesian', 'English', 'Arabic', 'Mandarin', 'Other'].map((language) => (
                                    <option key={language} value={language}>{languageLabel(language)}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Lokasi rak" error={errors.shelf_location}>
                            <Input value={data.shelf_location} onChange={(e) => setData('shelf_location', e.target.value)} placeholder="mis. C-04" />
                        </Field>
                        <Field label="Barcode" error={errors.barcode} hint="Dibuat otomatis jika dikosongkan.">
                            <div className="relative">
                                <ScanLine className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <Input className="pl-9" value={data.barcode} onChange={(e) => setData('barcode', e.target.value)} />
                            </div>
                        </Field>
                        <Field label="Deskripsi" error={errors.description} className="sm:col-span-2 lg:col-span-3">
                            <Textarea rows={3} value={data.description} onChange={(e) => setData('description', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Stok & penempatan" description="Eksemplar tersedia berkurang otomatis saat buku dipinjamkan." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4">
                        <Field label="Sekolah" required error={errors.school_id} className="lg:col-span-2">
                            <Select
                                value={data.school_id}
                                onChange={(e) => setData((values) => ({ ...values, school_id: e.target.value, branch_id: '' }))}
                            >
                                {schools.map((school) => (
                                    <option key={school.id} value={school.id}>{school.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Cabang" error={errors.branch_id}>
                            <Select value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)}>
                                <option value="">Tanpa cabang tertentu</option>
                                {visibleBranches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>{branch.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Total eksemplar" required error={errors.total_copies}>
                            <Input
                                type="number"
                                min="1"
                                value={data.total_copies}
                                onChange={(e) => {
                                    const total = Number(e.target.value);
                                    setData((values) => ({
                                        ...values,
                                        total_copies: e.target.value,
                                        available_copies: Math.min(Number(values.available_copies), total || 0),
                                    }));
                                }}
                            />
                        </Field>
                        <Field label="Eksemplar tersedia" required error={errors.available_copies}>
                            <Input
                                type="number"
                                min="0"
                                max={data.total_copies}
                                value={data.available_copies}
                                onChange={(e) => setData('available_copies', e.target.value)}
                            />
                        </Field>
                        <div className="flex items-end lg:col-span-3">
                            <Badge tone="violet">Barcode & QR siap · pindai di meja sirkulasi</Badge>
                        </div>
                    </div>
                </Card>

                <div className="flex items-center justify-end gap-2">
                    <Link href="/library/books" className="btn-secondary">Batal</Link>
                    <button type="submit" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                        {isEdit ? 'Simpan perubahan' : 'Tambah buku'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
