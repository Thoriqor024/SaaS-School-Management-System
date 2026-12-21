import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, Save } from 'lucide-react';
import { useMemo } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, Field, Input, PageHeader, Select, Textarea } from '../../Components/ui';
import { useAuthUser } from '../../lib/auth';
import { enumLabel } from '../../lib/format';

const toDate = (value) => (value ? String(value).slice(0, 10) : '');

export default function AssetForm({ asset, schools, branches, categories, employees, conditions, statuses }) {
    const isEdit = Boolean(asset);
    const authUser = useAuthUser();

    // Group-wide roles can pick any school; default to the account's own school so
    // records are not filed under the wrong branch.
    const defaultSchoolId = authUser?.school?.id ?? schools[0]?.id ?? '';

    const { data, setData, post, put, processing, errors } = useForm({
        school_id: asset?.school_id ?? defaultSchoolId,
        branch_id: asset?.branch_id ?? '',
        asset_category_id: asset?.asset_category_id ?? '',
        asset_code: asset?.asset_code ?? `AST-${String(Date.now()).slice(-5)}`,
        name: asset?.name ?? '',
        type: asset?.type ?? 'fixed',
        quantity: asset?.quantity ?? 1,
        unit: asset?.unit ?? 'unit',
        condition: asset?.condition ?? 'good',
        status: asset?.status ?? 'in_use',
        location: asset?.location ?? '',
        assigned_to_employee_id: asset?.assigned_to_employee_id ?? '',
        purchase_date: toDate(asset?.purchase_date),
        purchase_price: asset?.purchase_price ?? '',
        useful_life_years: asset?.useful_life_years ?? '',
        salvage_value: asset?.salvage_value ?? '',
        warranty_until: toDate(asset?.warranty_until),
        last_checked_at: toDate(asset?.last_checked_at),
        notes: asset?.notes ?? '',
    });

    const visibleBranches = useMemo(() => branches.filter((branch) => branch.school_id === data.school_id), [branches, data.school_id]);
    // An asset may only be assigned to an employee of the selected school.
    const visibleEmployees = useMemo(
        () => employees.filter((employee) => employee.school_id === data.school_id),
        [employees, data.school_id]
    );

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/assets/${asset.id}`);
        else post('/assets');
    };

    return (
        <AppLayout title={isEdit ? 'Ubah aset' : 'Tambah aset'}>
            <PageHeader
                title={isEdit ? `Ubah ${asset.name}` : 'Tambah aset'}
                description="Setiap aset dimiliki satu sekolah dan cabang agar laporan stok akurat di seluruh grup."
            >
                <Link href="/assets" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
            </PageHeader>

            <form onSubmit={submit} className="space-y-4">
                <Card>
                    <CardHeader title="Detail aset" />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Nama aset" required error={errors.name} className="sm:col-span-2">
                            <Input value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                        </Field>
                        <Field label="Kode aset" required error={errors.asset_code} hint="Pengenal unik yang ramah barcode.">
                            <Input value={data.asset_code} onChange={(e) => setData('asset_code', e.target.value)} required />
                        </Field>
                        <Field label="Kategori" error={errors.asset_category_id}>
                            <Select value={data.asset_category_id} onChange={(e) => setData('asset_category_id', e.target.value)}>
                                <option value="">Tanpa kategori</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>{category.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Jenis" required error={errors.type}>
                            <Select value={data.type} onChange={(e) => setData('type', e.target.value)}>
                                <option value="fixed">Aset tetap</option>
                                <option value="consumable">Habis pakai / perlengkapan</option>
                            </Select>
                        </Field>
                        <div className="grid grid-cols-2 gap-2">
                            <Field label="Jumlah" required error={errors.quantity}>
                                <Input type="number" min="1" value={data.quantity} onChange={(e) => setData('quantity', e.target.value)} />
                            </Field>
                            <Field label="Satuan" required error={errors.unit}>
                                <Input value={data.unit} onChange={(e) => setData('unit', e.target.value)} placeholder="unit / rim" />
                            </Field>
                        </div>
                        <Field label="Kondisi" required error={errors.condition}>
                            <Select value={data.condition} onChange={(e) => setData('condition', e.target.value)}>
                                {conditions.map((condition) => (
                                    <option key={condition} value={condition}>{enumLabel(condition)}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Status" required error={errors.status}>
                            <Select value={data.status} onChange={(e) => setData('status', e.target.value)}>
                                {statuses.map((status) => (
                                    <option key={status} value={status}>{enumLabel(status)}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Lokasi" error={errors.location} hint="Ruang, gedung, atau gudang.">
                            <Input value={data.location} onChange={(e) => setData('location', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Penempatan & kepemilikan" />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Sekolah" required error={errors.school_id}>
                            <Select
                                value={data.school_id}
                                onChange={(e) =>
                                    setData((values) => ({ ...values, school_id: e.target.value, branch_id: '', assigned_to_employee_id: '' }))
                                }
                            >
                                <option value="">Pilih sekolah</option>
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
                        <Field label="Ditugaskan ke" error={errors.assigned_to_employee_id}>
                            <Select value={data.assigned_to_employee_id} onChange={(e) => setData('assigned_to_employee_id', e.target.value)}>
                                <option value="">Belum ditugaskan</option>
                                {visibleEmployees.map((employee) => (
                                    <option key={employee.id} value={employee.id}>{employee.full_name}</option>
                                ))}
                            </Select>
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Pengadaan & pemeliharaan" description="Tanggal dan nilai opsional untuk laporan audit." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4">
                        <Field label="Tanggal pembelian" error={errors.purchase_date}>
                            <Input type="date" value={data.purchase_date} onChange={(e) => setData('purchase_date', e.target.value)} />
                        </Field>
                        <Field label="Harga pembelian (IDR)" error={errors.purchase_price}>
                            <Input type="number" min="0" step="1000" value={data.purchase_price} onChange={(e) => setData('purchase_price', e.target.value)} />
                        </Field>
                        <Field label="Umur ekonomis (tahun)" error={errors.useful_life_years} hint="Dipakai untuk menghitung penyusutan garis lurus.">
                            <Input type="number" min="1" max="100" value={data.useful_life_years} onChange={(e) => setData('useful_life_years', e.target.value)} />
                        </Field>
                        <Field label="Nilai sisa (IDR)" error={errors.salvage_value} hint="Perkiraan nilai di akhir umur ekonomis.">
                            <Input type="number" min="0" step="1000" value={data.salvage_value} onChange={(e) => setData('salvage_value', e.target.value)} />
                        </Field>
                        <Field label="Garansi sampai" error={errors.warranty_until}>
                            <Input type="date" value={data.warranty_until} onChange={(e) => setData('warranty_until', e.target.value)} />
                        </Field>
                        <Field label="Terakhir diperiksa" error={errors.last_checked_at}>
                            <Input type="date" value={data.last_checked_at} onChange={(e) => setData('last_checked_at', e.target.value)} />
                        </Field>
                        <Field label="Catatan" error={errors.notes} className="sm:col-span-2 lg:col-span-4">
                            <Textarea rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                <div className="flex items-center justify-between gap-2">
                    <Badge tone="slate">Data UUID · siap dipetakan ke sistem aset eksternal</Badge>
                    <div className="flex gap-2">
                        <Link href="/assets" className="btn-secondary">Batal</Link>
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                            {isEdit ? 'Simpan perubahan' : 'Buat aset'}
                        </button>
                    </div>
                </div>
            </form>
        </AppLayout>
    );
}
