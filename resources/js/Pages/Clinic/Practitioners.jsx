import { router, useForm } from '@inertiajs/react';
import { Loader2, Pencil, Plus, Stethoscope, Trash2 } from 'lucide-react';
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
    confirmDelete,
} from '../../Components/ui';
import ClinicTabs from './Partials/ClinicTabs';
import { useCan } from '../../lib/auth';
import { titleCase } from '../../lib/format';

const ROLE_LABELS = {
    partner_doctor: 'Dokter Mitra RS',
    uks_nurse: 'Perawat UKS',
};

export default function Practitioners({ practitioners, schools, branches, employees, canManage }) {
    const can = useCan();
    const [editing, setEditing] = useState(null);
    const visibleBranches = (schoolId) => branches.filter((branch) => branch.school_id === schoolId);

    const columns = [
        { key: 'name', label: 'Nama', render: (p) => <span className="font-medium text-slate-800">{p.name}</span> },
        {
            key: 'role_type',
            label: 'Peran',
            render: (p) => (
                <Badge tone={p.role_type === 'partner_doctor' ? 'sky' : 'emerald'}>
                    {ROLE_LABELS[p.role_type] ?? titleCase(p.role_type)}
                </Badge>
            ),
        },
        { key: 'specialization', label: 'Spesialisasi', render: (p) => p.specialization ?? '-' },
        { key: 'sip_number', label: 'No. SIP', render: (p) => p.sip_number ?? '-' },
        { key: 'partner_hospital_name', label: 'RS Mitra Asal', render: (p) => p.partner_hospital_name ?? '-' },
        {
            key: 'is_active',
            label: 'Status',
            render: (p) => <Badge tone={p.is_active ? 'emerald' : 'slate'}>{p.is_active ? 'Aktif' : 'Nonaktif'}</Badge>,
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (p) =>
                canManage ? (
                    <div className="flex items-center justify-end gap-1">
                        <button type="button" onClick={() => setEditing(p)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700" title="Edit">
                            <Pencil className="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/clinic/practitioners/${p.id}`, `Hapus ${p.name}?`)}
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
        <AppLayout title="Dokter & Perawat UKS">
            <PageHeader title="Dokter & RS Mitra" description="Master data dokter mitra dan perawat UKS.">
                {canManage && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah Dokter / Perawat
                    </button>
                )}
            </PageHeader>
            <ClinicTabs active="practitioners" />
            <Card className="overflow-hidden">
                <DataTable
                    columns={columns}
                    rows={practitioners}
                    empty={<EmptyState icon={Stethoscope} title="Belum ada dokter / perawat" description="Tambahkan dokter mitra atau perawat UKS." />}
                />
            </Card>

            {editing && (
                <PractitionerModal
                    practitioner={editing === 'new' ? null : editing}
                    schools={schools}
                    branches={branches}
                    employees={employees}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function PractitionerModal({ practitioner, schools, branches, employees, onClose }) {
    const isEdit = Boolean(practitioner);
    const { data, setData, post, put, processing, errors } = useForm({
        school_id: practitioner?.school_id ?? schools[0]?.id ?? '',
        branch_id: practitioner?.branch_id ?? '',
        employee_id: practitioner?.employee_id ?? '',
        name: practitioner?.name ?? '',
        role_type: practitioner?.role_type ?? 'partner_doctor',
        specialization: practitioner?.specialization ?? '',
        sip_number: practitioner?.sip_number ?? '',
        partner_hospital_name: practitioner?.partner_hospital_name ?? '',
        is_active: practitioner?.is_active ?? true,
    });

    const visibleBranches = branches.filter((branch) => branch.school_id === data.school_id);
    const visibleEmployees = employees.filter((employee) => employee.school_id === data.school_id);

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/clinic/practitioners/${practitioner.id}`, { onSuccess: onClose });
        else post('/clinic/practitioners', { onSuccess: onClose });
    };

    return (
        <Modal open onClose={onClose} title={isEdit ? `Edit ${practitioner.name}` : 'Tambah Dokter / Perawat'} size="max-w-2xl">
            <form id="practitioner-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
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
                <Field label="Tautan Pegawai" error={errors.employee_id}>
                    <Select value={data.employee_id} onChange={(e) => setData('employee_id', e.target.value)}>
                        <option value="">Tidak ditautkan</option>
                        {visibleEmployees.map((employee) => (
                            <option key={employee.id} value={employee.id}>{employee.full_name}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Tipe Peran" required error={errors.role_type}>
                    <Select value={data.role_type} onChange={(e) => setData('role_type', e.target.value)}>
                        <option value="partner_doctor">Dokter Mitra RS</option>
                        <option value="uks_nurse">Perawat UKS</option>
                    </Select>
                </Field>
                <Field label="Nama Lengkap" required error={errors.name} className="sm:col-span-2">
                    <Input value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                </Field>
                <Field label="Spesialisasi" error={errors.specialization}>
                    <Input value={data.specialization} onChange={(e) => setData('specialization', e.target.value)} />
                </Field>
                <Field label="Nomor SIP" error={errors.sip_number} hint="Wajib diisi untuk dokter mitra agar dapat menerbitkan surat rujukan.">
                    <Input value={data.sip_number} onChange={(e) => setData('sip_number', e.target.value)} />
                </Field>
                <Field label="Nama RS Mitra Asal" error={errors.partner_hospital_name} className="sm:col-span-2">
                    <Input value={data.partner_hospital_name} onChange={(e) => setData('partner_hospital_name', e.target.value)} />
                </Field>
                <div className="sm:col-span-2">
                    <Checkbox
                        label="Aktif"
                        checked={data.is_active}
                        onChange={(e) => setData('is_active', e.target.checked)}
                    />
                </div>
            </form>
            <div slot="footer" />
            <div className="mt-4 flex justify-end gap-2">
                <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                <button type="submit" form="practitioner-form" disabled={processing} className="btn-primary">
                    {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                    {isEdit ? 'Simpan perubahan' : 'Tambah'}
                </button>
            </div>
        </Modal>
    );
}
