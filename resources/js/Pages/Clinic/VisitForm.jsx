import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, HeartPulse, Loader2, Save } from 'lucide-react';
import { useMemo } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, Field, Input, PageHeader, Select, Textarea } from '../../Components/ui';
import ClinicTabs from './Partials/ClinicTabs';
import { useCan } from '../../lib/auth';
import { enumLabel, nowLocalInput } from '../../lib/format';

export default function VisitForm({ visit, students, employees, schools, branches, attendants, dispositions, practitioners, icd10s }) {
    const isEdit = Boolean(visit);
    const can = useCan();
    const locked = Boolean(visit?.is_finalized);

    const { data, setData, post, put, processing, errors } = useForm({
        school_id: visit?.school_id ?? schools[0]?.id ?? '',
        branch_id: visit?.branch_id ?? '',
        patient_type: visit?.patient_type ?? 'student',
        student_id: visit?.student_id ?? '',
        employee_id: visit?.employee_id ?? '',
        visit_date: visit?.visit_date ?? nowLocalInput(),
        complaint: visit?.complaint ?? '',
        temperature: visit?.temperature ?? '',
        blood_pressure: visit?.blood_pressure ?? '',
        pulse: visit?.pulse ?? '',
        weight: visit?.weight ?? '',
        height: visit?.height ?? '',
        diagnosis: visit?.diagnosis ?? '',
        subjective: visit?.subjective ?? '',
        objective: visit?.objective ?? '',
        assessment_notes: visit?.assessment_notes ?? '',
        plan: visit?.plan ?? '',
        practitioner_id: visit?.practitioner_id ?? '',
        icd10_id: visit?.icd10_id ?? '',
        treatment: visit?.treatment ?? '',
        disposition: visit?.disposition ?? 'returned_to_class',
        attended_by_employee_id: visit?.attended_by_employee_id ?? '',
        follow_up_date: visit?.follow_up_date ?? '',
        notes: visit?.notes ?? '',
    });

    const visibleBranches = useMemo(() => branches.filter((branch) => branch.school_id === data.school_id), [branches, data.school_id]);
    const patients = data.patient_type === 'student' ? students : employees;

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/clinic/visits/${visit.id}`);
        else post('/clinic/visits');
    };

    return (
        <AppLayout title={isEdit ? 'Edit kunjungan' : 'Kunjungan klinik baru'}>
            <PageHeader
                title={isEdit ? 'Edit kunjungan klinik' : 'Catat kunjungan klinik'}
                description="Tanda vital, diagnosis, dan tindakan. Obat bisa diberikan dari daftar kunjungan setelahnya."
            >
                <Link href="/clinic/visits" className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
            </PageHeader>
            <ClinicTabs active="visits" />
            {locked && (
                <div className="mb-4 rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-700">
                    Terkunci pada {visit.finalized_at}
                </div>
            )}

            <form onSubmit={submit} className="space-y-4">
                <fieldset disabled={locked} className="space-y-4">
                <Card>
                    <CardHeader title="Pasien & kunjungan" />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Jenis pasien" required error={errors.patient_type}>
                            <Select
                                value={data.patient_type}
                                onChange={(e) => setData((values) => ({ ...values, patient_type: e.target.value, student_id: '', employee_id: '' }))}
                            >
                                <option value="student">Siswa</option>
                                <option value="employee">Guru / pegawai</option>
                            </Select>
                        </Field>
                        <Field
                            label={data.patient_type === 'student' ? 'Siswa' : 'Pegawai'}
                            required
                            error={errors.student_id ?? errors.employee_id}
                            className="sm:col-span-2"
                        >
                            <Select
                                value={data.patient_type === 'student' ? data.student_id : data.employee_id}
                                onChange={(e) => setData(data.patient_type === 'student' ? 'student_id' : 'employee_id', e.target.value)}
                                required
                            >
                                <option value="">Pilih pasien</option>
                                {patients.map((patient) => (
                                    <option key={patient.id} value={patient.id}>
                                        {patient.full_name} {patient.classroom ? `· ${patient.classroom}` : patient.position ? `· ${patient.position}` : ''}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Tanggal & waktu kunjungan" required error={errors.visit_date}>
                            <Input type="datetime-local" value={data.visit_date} onChange={(e) => setData('visit_date', e.target.value)} />
                        </Field>
                        <Field label="Sekolah" required error={errors.school_id}>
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
                        <Field label="Ditangani oleh" error={errors.attended_by_employee_id}>
                            <Select value={data.attended_by_employee_id} onChange={(e) => setData('attended_by_employee_id', e.target.value)}>
                                <option value="">Tidak dicatat</option>
                                {attendants.map((attendant) => (
                                    <option key={attendant.id} value={attendant.id}>{attendant.full_name}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Keluhan" required error={errors.complaint} className="sm:col-span-2">
                            <Input value={data.complaint} onChange={(e) => setData('complaint', e.target.value)} placeholder="mis. Sakit kepala dan demam ringan" required />
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Tanda vital" description="Pengukuran opsional yang dicatat saat pendaftaran." />
                    <div className="grid grid-cols-2 gap-4 p-4 sm:grid-cols-3 sm:p-5 lg:grid-cols-5">
                        <Field label="Suhu (°C)" error={errors.temperature}>
                            <Input type="number" step="0.1" min="30" max="45" value={data.temperature} onChange={(e) => setData('temperature', e.target.value)} />
                        </Field>
                        <Field label="Tekanan darah" error={errors.blood_pressure}>
                            <Input value={data.blood_pressure} onChange={(e) => setData('blood_pressure', e.target.value)} placeholder="120/80" />
                        </Field>
                        <Field label="Nadi" error={errors.pulse}>
                            <Input type="number" value={data.pulse} onChange={(e) => setData('pulse', e.target.value)} />
                        </Field>
                        <Field label="Berat (kg)" error={errors.weight}>
                            <Input type="number" step="0.1" value={data.weight} onChange={(e) => setData('weight', e.target.value)} />
                        </Field>
                        <Field label="Tinggi (cm)" error={errors.height}>
                            <Input type="number" step="0.1" value={data.height} onChange={(e) => setData('height', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Catatan klinis" />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5">
                        <Field label="Diagnosis" error={errors.diagnosis}>
                            <Textarea rows={2} value={data.diagnosis} onChange={(e) => setData('diagnosis', e.target.value)} />
                        </Field>
                        <Field label="Tindakan yang diberikan" error={errors.treatment}>
                            <Textarea rows={2} value={data.treatment} onChange={(e) => setData('treatment', e.target.value)} />
                        </Field>
                        <Field label="Disposisi" required error={errors.disposition}>
                            <Select value={data.disposition} onChange={(e) => setData('disposition', e.target.value)}>
                                {dispositions.map((disposition) => (
                                    <option key={disposition} value={disposition}>{enumLabel(disposition)}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Tanggal kontrol" error={errors.follow_up_date}>
                            <Input type="date" value={data.follow_up_date ?? ''} onChange={(e) => setData('follow_up_date', e.target.value)} />
                        </Field>
                        <Field label="Catatan internal" error={errors.notes} className="sm:col-span-2">
                            <Textarea rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                        </Field>
                    </div>
                </Card>

                {isEdit && visit.dispenses?.length > 0 && (
                    <Card>
                        <CardHeader title="Obat yang sudah diberikan" description="Stok sudah dikurangi saat setiap item diberikan." />
                        <ul className="divide-y divide-slate-100">
                            {visit.dispenses.map((dispense) => (
                                <li key={dispense.id} className="flex items-center justify-between px-4 py-2.5 text-sm sm:px-5">
                                    <div className="flex items-center gap-2">
                                        <HeartPulse className="h-4 w-4 text-slate-400" />
                                        <span className="text-slate-700">{dispense.medicine}</span>
                                        <span className="text-xs text-slate-500">{dispense.quantity} {dispense.unit}</span>
                                    </div>
                                    <span className="text-xs text-slate-500">{dispense.dosage}</span>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                <Card>
                    <CardHeader title="SOAP & rujukan" />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5">
                        <Field label="Dokter / Perawat" error={errors.practitioner_id}>
                            <Select value={data.practitioner_id} onChange={(e) => setData('practitioner_id', e.target.value)}>
                                <option value="">Pilih</option>
                                {(practitioners ?? []).map((p) => (
                                    <option key={p.id} value={p.id}>{p.name} ({p.role_type === 'partner_doctor' ? 'Dokter Mitra RS' : 'Perawat UKS'})</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="ICD-10" error={errors.icd10_id}>
                            <Select value={data.icd10_id} onChange={(e) => setData('icd10_id', e.target.value)}>
                                <option value="">Pilih</option>
                                {(icd10s ?? []).map((c) => (
                                    <option key={c.id} value={c.id}>{c.code} - {c.name_id}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="S - Subjective" error={errors.subjective} className="sm:col-span-2">
                            <Textarea rows={3} value={data.subjective} onChange={(e) => setData('subjective', e.target.value)} />
                        </Field>
                        <Field label="O - Objective" error={errors.objective} className="sm:col-span-2">
                            <Textarea rows={3} value={data.objective} onChange={(e) => setData('objective', e.target.value)} />
                        </Field>
                        <Field label="A - Assessment" error={errors.assessment_notes} className="sm:col-span-2">
                            <Textarea rows={3} value={data.assessment_notes} onChange={(e) => setData('assessment_notes', e.target.value)} />
                        </Field>
                        <Field label="P - Plan" error={errors.plan} className="sm:col-span-2">
                            <Textarea rows={3} value={data.plan} onChange={(e) => setData('plan', e.target.value)} />
                        </Field>
                    </div>
                </Card>
                </fieldset>
                <div className="flex items-center justify-end gap-2">
                    <Link href="/clinic/visits" className="btn-secondary">Batal</Link>
                    {isEdit && can('clinic.manage') && !locked && (
                        <button type="button" onClick={() => router.post(`/clinic/visits/${visit.id}/finalize`)} className="btn-secondary">
                            Kunci Rekam Medis (Finalize)
                        </button>
                    )}
                    {isEdit && can('clinic.manage') && visit?.practitioner_id && (
                        <Link href={`/clinic/referrals/create?visit=${visit.id}`} className="btn-secondary">
                            Buat Surat Perintah Pemeriksaan RS
                        </Link>
                    )}
                    <button type="submit" disabled={processing || locked} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                        {isEdit ? 'Simpan perubahan' : 'Catat kunjungan'}
                    </button>
                </div>

                {isEdit && locked && (
                    <Card>
                        <CardHeader title="Adendum / Catatan Koreksi" />
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                const notes = e.target.elements.notes.value;
                                router.post(`/clinic/visits/${visit.id}/addendum`, { notes }, { onSuccess: () => { e.target.reset(); } });
                            }}
                            className="space-y-3 p-4"
                        >
                            <Textarea name="notes" rows={3} placeholder="Tambah catatan koreksi" required />
                            <button type="submit" className="btn-primary">Tambah Adendum</button>
                        </form>
                        <ul className="divide-y divide-slate-100">
                            {(visit.addendums ?? []).map((a) => (
                                <li key={a.id} className="px-4 py-2 text-sm">
                                    <p className="text-slate-700">{a.notes}</p>
                                    <p className="text-[11px] text-slate-500">{a.user} · {a.created_at}</p>
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}
            </form>
        </AppLayout>
    );
}
