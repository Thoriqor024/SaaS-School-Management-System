import { router, useForm } from '@inertiajs/react';
import { Building2, Loader2, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    Checkbox,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Select,
    Textarea,
    confirmDelete,
} from '../../Components/ui';
import ClinicTabs from './Partials/ClinicTabs';
import { useCan } from '../../lib/auth';

const SERVICE_OPTIONS = ['Laboratorium Darah', 'Rontgen', 'USG', 'Poli Umum', 'IGD'];

export default function Facilities({ facilities, schools, branches, canManage }) {
    const can = useCan();
    const [editing, setEditing] = useState(null);

    const columns = [
        {
            key: 'name',
            label: 'Nama & Kode',
            render: (f) => (
                <div>
                    <p className="font-medium text-slate-800">{f.name}</p>
                    <p className="text-[11px] text-slate-500">{f.facility_code ?? 'Tanpa kode'}</p>
                </div>
            ),
        },
        { key: 'address', label: 'Alamat', render: (f) => <span className="text-sm text-slate-600">{f.address}</span> },
        { key: 'phone', label: 'Telepon', render: (f) => f.phone ?? '-' },
        {
            key: 'is_mou_partner',
            label: 'Kerja Sama',
            render: (f) => (
                <Badge tone={f.is_mou_partner ? 'emerald' : 'slate'}>
                    {f.is_mou_partner ? 'Mitra MoU' : 'Non-MoU'}
                </Badge>
            ),
        },
        {
            key: 'available_services',
            label: 'Layanan',
            render: (f) => (
                <div className="flex flex-wrap gap-1">
                    {(f.available_services ?? []).map((service) => (
                        <Badge key={service} tone="sky">{service}</Badge>
                    ))}
                    {(!f.available_services || f.available_services.length === 0) && <span className="text-xs text-slate-400">-</span>}
                </div>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (f) =>
                canManage ? (
                    <div className="flex items-center justify-end gap-1">
                        <button type="button" onClick={() => setEditing(f)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700" title="Edit">
                            <Pencil className="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/clinic/facilities/${f.id}`, `Hapus ${f.name}?`)}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                            title="Hapus"
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    </div>
                ) : null,
        },
    ];

    return (
        <AppLayout title="RS & Klinik Mitra">
            <PageHeader title="RS & Klinik Mitra" description="Master data fasilitas rujukan.">
                {canManage && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah RS / Klinik Mitra
                    </button>
                )}
            </PageHeader>
            <ClinicTabs active="practitioners" />
            <Card className="overflow-hidden">
                <DataTable
                    columns={columns}
                    rows={facilities}
                    empty={<EmptyState icon={Building2} title="Belum ada fasilitas" description="Tambahkan RS atau klinik mitra." />}
                />
            </Card>

            {editing && (
                <FacilityModal
                    facility={editing === 'new' ? null : editing}
                    schools={schools}
                    branches={branches}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function FacilityModal({ facility, schools, branches, onClose }) {
    const isEdit = Boolean(facility);
    const { data, setData, post, put, processing, errors } = useForm({
        school_id: facility?.school_id ?? schools[0]?.id ?? '',
        branch_id: facility?.branch_id ?? '',
        name: facility?.name ?? '',
        facility_code: facility?.facility_code ?? '',
        address: facility?.address ?? '',
        phone: facility?.phone ?? '',
        is_mou_partner: facility?.is_mou_partner ?? false,
        available_services: facility?.available_services ?? [],
    });

    const visibleBranches = branches.filter((branch) => branch.school_id === data.school_id);

    const toggleService = (service) => {
        setData('available_services', data.available_services.includes(service)
            ? data.available_services.filter((item) => item !== service)
            : [...data.available_services, service]);
    };

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/clinic/facilities/${facility.id}`, { onSuccess: onClose });
        else post('/clinic/facilities', { onSuccess: onClose });
    };

    return (
        <Modal open onClose={onClose} title={isEdit ? `Edit ${facility.name}` : 'Tambah RS / Klinik Mitra'} size="max-w-2xl">
            <form id="facility-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Sekolah" required error={errors.school_id} className="sm:col-span-2">
                    <Select value={data.school_id} onChange={(e) => setData((values) => ({ ...values, school_id: e.target.value, branch_id: '' }))}>
                        {schools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Cabang" error={errors.branch_id}>
                    <Select value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)}>
                        <option value="">Tanpa cabang spesifik</option>
                        {visibleBranches.map((branch) => (
                            <option key={branch.id} value={branch.id}>{branch.name}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Nama RS / Klinik" required error={errors.name} className="sm:col-span-2">
                    <Input value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                </Field>
                <Field label="Kode Faskes" error={errors.facility_code}>
                    <Input value={data.facility_code} onChange={(e) => setData('facility_code', e.target.value)} />
                </Field>
                <Field label="Telepon" error={errors.phone}>
                    <Input value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                </Field>
                <Field label="Alamat" required error={errors.address} className="sm:col-span-2">
                    <Textarea rows={3} value={data.address} onChange={(e) => setData('address', e.target.value)} required />
                </Field>
                <div className="sm:col-span-2">
                    <Checkbox
                        label="Mitra MoU"
                        checked={data.is_mou_partner}
                        onChange={(e) => setData('is_mou_partner', e.target.checked)}
                    />
                </div>
                <div className="sm:col-span-2">
                    <p className="label">Layanan penunjang</p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {SERVICE_OPTIONS.map((service) => (
                            <label key={service} className="inline-flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-1.5 text-sm">
                                <input
                                    type="checkbox"
                                    checked={data.available_services.includes(service)}
                                    onChange={() => toggleService(service)}
                                    className="h-4 w-4 rounded border-slate-300 text-brand-600"
                                />
                                {service}
                            </label>
                        ))}
                    </div>
                </div>
            </form>
            <div className="mt-4 flex justify-end gap-2">
                <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                <button type="submit" form="facility-form" disabled={processing} className="btn-primary">
                    {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                    {isEdit ? 'Simpan perubahan' : 'Tambah'}
                </button>
            </div>
        </Modal>
    );
}
