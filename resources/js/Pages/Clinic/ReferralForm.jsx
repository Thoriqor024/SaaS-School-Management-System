import { router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, Field, Input, Modal, PageHeader, Select, Textarea } from '../../Components/ui';

export default function ClinicReferralForm({ visit, visits, facilities, practitioners }) {
    const form = useForm({
        clinic_visit_id: visit?.id ?? '',
        referral_facility_id: '',
        practitioner_id: '',
        referral_type: 'supporting_exam',
        requested_exams: '',
        clinical_summary: '',
        billing_guarantor: 'school_foundation',
        escort_name: '',
        escort_phone: '',
        guardian_consent_given: false,
        guardian_contacted_name: '',
        guardian_contacted_at: '',
        consent_channel: '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.post('/clinic/referrals', {
            data: {
                ...form.data,
                requested_exams: form.data.requested_exams ? form.data.requested_exams.split(',').map((s) => s.trim()).filter(Boolean) : [],
            },
        });
    };

    return (
        <AppLayout title="Buat rujukan">
            <PageHeader title="Buat Surat Perintah Pemeriksaan RS" />
            <Card>
                <CardHeader title="Form rujukan" />
                <form onSubmit={submit} className="grid gap-3 p-4 sm:grid-cols-2">
                    <Field label="Kunjungan">
                        <Select value={form.data.clinic_visit_id} onChange={(e) => form.setData('clinic_visit_id', e.target.value)}>
                            <option value="">Pilih kunjungan</option>
                            {visits.map((v) => <option key={v.id} value={v.id}>{v.patient ?? v.id}</option>)}
                        </Select>
                    </Field>
                    <Field label="RS Mitra">
                        <Select value={form.data.referral_facility_id} onChange={(e) => form.setData('referral_facility_id', e.target.value)}>
                            <option value="">Pilih RS</option>
                            {facilities.map((f) => <option key={f.id} value={f.id}>{f.name}</option>)}
                        </Select>
                    </Field>
                    <Field label="Dokter penerbit">
                        <Select value={form.data.practitioner_id} onChange={(e) => form.setData('practitioner_id', e.target.value)}>
                            <option value="">Pilih dokter</option>
                            {practitioners.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
                        </Select>
                    </Field>
                    <Field label="Tipe rujukan">
                        <Select value={form.data.referral_type} onChange={(e) => form.setData('referral_type', e.target.value)}>
                            <option value="supporting_exam">Pemeriksaan penunjang</option>
                            <option value="specialist_consultation">Konsultasi spesialis</option>
                            <option value="emergency_inpatient">Rawat inap darurat</option>
                        </Select>
                    </Field>
                    <div className="sm:col-span-2">
                        <Field label="Ringkasan klinis">
                            <Textarea rows={4} value={form.data.clinical_summary} onChange={(e) => form.setData('clinical_summary', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Pemeriksaan diminta (pisahkan koma)">
                        <Input value={form.data.requested_exams} onChange={(e) => form.setData('requested_exams', e.target.value)} />
                    </Field>
                    <Field label="Penjamin">
                        <Select value={form.data.billing_guarantor} onChange={(e) => form.setData('billing_guarantor', e.target.value)}>
                            <option value="school_foundation">Yayasan sekolah</option>
                            <option value="bpjs">BPJS</option>
                            <option value="guardian_self">Wali/orang tua</option>
                        </Select>
                    </Field>
                    <div className="sm:col-span-2 flex justify-end">
                        <button type="submit" disabled={form.processing} className="btn-primary">Buat rujukan</button>
                    </div>
                </form>
            </Card>
        </AppLayout>
    );
}
