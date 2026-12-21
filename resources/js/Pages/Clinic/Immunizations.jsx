import { useForm } from '@inertiajs/react';
import { Loader2, Pencil, Plus, Trash2, Syringe } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge,
    Card,
    DataTable,
    EmptyState,
    Field,
    Input,
    Modal,
    PageHeader,
    Pagination,
    Select,
    Textarea,
    confirmDelete,
} from '../../Components/ui';
import { useCan } from '../../lib/auth';
import { formatDate, todayISO } from '../../lib/format';

function dueBadge(value) {
    if (!value) return null;
    const today = todayISO();
    if (value < today) return <Badge tone="rose">Terlambat</Badge>;
    const soon = new Date();
    soon.setDate(soon.getDate() + 30);
    const offset = soon.getTimezoneOffset();
    const limit = new Date(soon.getTime() - offset * 60 * 1000).toISOString().slice(0, 10);
    if (value <= limit) return <Badge tone="amber">Segera</Badge>;
    return null;
}

export default function Immunizations({ records, students, employees, schools, branches }) {
    const can = useCan();
    const [editing, setEditing] = useState(null);

    const columns = [
        { key: 'patient', label: 'Pasien', render: (row) => <span className="font-medium text-slate-800">{row.patient}</span> },
        { key: 'patient_type', label: 'Jenis', render: (row) => <Badge tone="sky">{row.patient_type === 'student' ? 'Siswa' : 'Pegawai'}</Badge> },
        { key: 'vaccine_name', label: 'Vaksin', render: (row) => <span className="text-slate-700">{row.vaccine_name}</span> },
        { key: 'dose_number', label: 'Dosis', render: (row) => <span className="text-slate-500">{row.dose_number}</span> },
        { key: 'administered_at', label: 'Diberikan', render: (row) => <span className="text-xs text-slate-500">{formatDate(row.administered_at)}</span> },
        {
            key: 'next_due_date',
            label: 'Berikutnya',
            render: (row) => (
                <span className="flex items-center gap-1.5 text-xs text-slate-500">
                    {formatDate(row.next_due_date)}
                    {dueBadge(row.next_due_date)}
                </span>
            ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (row) =>
                can('clinic.manage') ? (
                    <div className="flex items-center justify-end gap-1">
                        <button type="button" onClick={() => setEditing(row)} className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700">
                            <Pencil className="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/clinic/immunizations/${row.id}`, `Hapus catatan imunisasi ${row.patient}?`)}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    </div>
                ) : null,
        },
    ];

    return (
        <AppLayout title="Imunisasi">
            <PageHeader title="Imunisasi" description="Catatan vaksinasi siswa dan pegawai.">
                {can('clinic.manage') && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah catatan
                    </button>
                )}
            </PageHeader>

            <Card className="overflow-hidden">
                <DataTable
                    columns={columns}
                    rows={records.data}
                    empty={<EmptyState icon={Syringe} title="Belum ada catatan imunisasi" description="Tambahkan catatan vaksinasi untuk siswa atau pegawai." />}
                />
                <Pagination paginator={records} />
            </Card>

            {editing && (
                <ImmunizationModal
                    record={editing === 'new' ? null : editing}
                    students={students}
                    employees={employees}
                    schools={schools}
                    branches={branches}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function ImmunizationModal({ record, students, employees, schools, branches, onClose }) {
    const isEdit = Boolean(record);
    const { data, setData, post, put, processing, errors } = useForm({
        school_id: record?.school_id ?? schools[0]?.id ?? '',
        branch_id: record?.branch_id ?? '',
        patient_type: record?.patient_type ?? 'student',
        student_id: record?.student_id ?? '',
        employee_id: record?.employee_id ?? '',
        vaccine_name: record?.vaccine_name ?? '',
        dose_number: record?.dose_number ?? 1,
        administered_at: record?.administered_at ?? '',
        administered_by_employee_id: '',
        lot_number: record?.lot_number ?? '',
        expiry_date: record?.expiry_date ?? '',
        next_due_date: record?.next_due_date ?? '',
        notes: record?.notes ?? '',
    });

    const visibleBranches = branches.filter((branch) => branch.school_id === data.school_id);
    const patients = data.patient_type === 'student' ? students : employees;

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/clinic/immunizations/${record.id}`, { onSuccess: onClose });
        else post('/clinic/immunizations', { onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={isEdit ? 'Ubah catatan imunisasi' : 'Tambah catatan imunisasi'}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="immunization-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        {isEdit ? 'Simpan perubahan' : 'Buat catatan'}
                    </button>
                </div>
            }
        >
            <form id="immunization-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                {!isEdit && (
                    <>
                        <Field label="Jenis pasien" required error={errors.patient_type}>
                            <Select value={data.patient_type} onChange={(e) => setData((values) => ({ ...values, patient_type: e.target.value, student_id: '', employee_id: '' }))}>
                                <option value="student">Siswa</option>
                                <option value="employee">Pegawai</option>
                            </Select>
                        </Field>
                        <Field label="Sekolah" required error={errors.school_id}>
                            <Select value={data.school_id} onChange={(e) => setData((values) => ({ ...values, school_id: e.target.value, branch_id: '' }))}>
                                {schools.map((school) => (
                                    <option key={school.id} value={school.id}>{school.name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label={data.patient_type === 'student' ? 'Siswa' : 'Pegawai'} required error={errors.student_id ?? errors.employee_id} className="sm:col-span-2">
                            <Select value={data.patient_type === 'student' ? data.student_id : data.employee_id} onChange={(e) => setData(data.patient_type === 'student' ? 'student_id' : 'employee_id', e.target.value)} required>
                                <option value="">Pilih orang</option>
                                {patients.map((patient) => (
                                    <option key={patient.id} value={patient.id}>{patient.full_name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Cabang" error={errors.branch_id} className="sm:col-span-2">
                            <Select value={data.branch_id} onChange={(e) => setData('branch_id', e.target.value)}>
                                <option value="">Tanpa cabang tertentu</option>
                                {visibleBranches.map((branch) => (
                                    <option key={branch.id} value={branch.id}>{branch.name}</option>
                                ))}
                            </Select>
                        </Field>
                    </>
                )}
                <Field label="Nama vaksin" required error={errors.vaccine_name}>
                    <Input value={data.vaccine_name} onChange={(e) => setData('vaccine_name', e.target.value)} />
                </Field>
                <Field label="Dosis ke-" error={errors.dose_number}>
                    <Input type="number" min="1" value={data.dose_number} onChange={(e) => setData('dose_number', e.target.value)} />
                </Field>
                <Field label="Tanggal diberikan" required error={errors.administered_at}>
                    <Input type="date" value={data.administered_at} onChange={(e) => setData('administered_at', e.target.value)} />
                </Field>
                <Field label="Kedaluwarsa vaksin" error={errors.expiry_date}>
                    <Input type="date" value={data.expiry_date} onChange={(e) => setData('expiry_date', e.target.value)} />
                </Field>
                <Field label="Dosis berikutnya" error={errors.next_due_date}>
                    <Input type="date" value={data.next_due_date} onChange={(e) => setData('next_due_date', e.target.value)} />
                </Field>
                <Field label="Nomor lot" error={errors.lot_number}>
                    <Input value={data.lot_number} onChange={(e) => setData('lot_number', e.target.value)} />
                </Field>
                <Field label="Catatan" error={errors.notes} className="sm:col-span-2">
                    <Textarea rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}