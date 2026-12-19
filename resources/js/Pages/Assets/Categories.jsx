import { useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Link } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, Field, Input, Modal, PageHeader, Select, Textarea, confirmDelete } from '../../Components/ui';
import { enumLabel } from '../../lib/format';

export default function AssetCategories({ categories, canManage }) {
    const [editing, setEditing] = useState(null);

    return (
        <AppLayout title="Kategori aset">
            <PageHeader title="Kategori aset" description="Kelompokkan inventaris agar laporan kondisi dan stok tetap bermakna.">
                <Link href="/assets" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Aset
                </Link>
                {canManage && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah kategori
                    </button>
                )}
            </PageHeader>

            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {categories.map((category) => (
                    <Card key={category.id} className="p-4">
                        <div className="flex items-start justify-between gap-2">
                            <span className="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-50 text-brand-600">
                                <Tags className="h-4 w-4" />
                            </span>
                            {canManage && (
                                <div className="flex gap-1">
                                    <button
                                        type="button"
                                        onClick={() => setEditing(category)}
                                        className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-brand-700"
                                    >
                                        <Pencil className="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => confirmDelete(`/assets/categories/${category.id}`, `Hapus kategori ${category.name}?`)}
                                        className="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            )}
                        </div>
                        <p className="mt-3 text-sm font-semibold text-slate-900">{category.name}</p>
                        <p className="text-[11px] text-slate-500">{category.code}</p>
                        <p className="mt-1.5 line-clamp-2 text-xs text-slate-500">{category.description || 'Tanpa deskripsi'}</p>
                        <div className="mt-3 flex items-center gap-2">
                            <Badge tone={category.kind === 'consumable' ? 'amber' : 'indigo'}>{enumLabel(category.kind)}</Badge>
                            <span className="text-[11px] text-slate-500">{category.assets_count} data</span>
                        </div>
                    </Card>
                ))}
            </div>

            {editing && <CategoryModal category={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function CategoryModal({ category, onClose }) {
    const isEdit = Boolean(category);
    const { data, setData, post, put, processing, errors } = useForm({
        name: category?.name ?? '',
        code: category?.code ?? '',
        kind: category?.kind ?? 'fixed',
        description: category?.description ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/assets/categories/${category.id}`, { onSuccess: onClose });
        else post('/assets/categories', { onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            size="max-w-lg"
            title={isEdit ? 'Ubah kategori' : 'Tambah kategori aset'}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="asset-category-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        {isEdit ? 'Simpan' : 'Buat'}
                    </button>
                </div>
            }
        >
            <form id="asset-category-form" onSubmit={submit} className="space-y-4">
                <Field label="Nama" required error={errors.name}>
                    <Input value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                </Field>
                <div className="grid grid-cols-2 gap-3">
                    <Field label="Kode" required error={errors.code}>
                        <Input value={data.code} onChange={(e) => setData('code', e.target.value.toUpperCase())} required />
                    </Field>
                    <Field label="Jenis" required error={errors.kind}>
                        <Select value={data.kind} onChange={(e) => setData('kind', e.target.value)}>
                            <option value="fixed">Aset tetap</option>
                            <option value="consumable">Habis pakai</option>
                        </Select>
                    </Field>
                </div>
                <Field label="Deskripsi" error={errors.description}>
                    <Textarea rows={2} value={data.description} onChange={(e) => setData('description', e.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
