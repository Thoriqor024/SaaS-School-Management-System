import { router, useForm } from '@inertiajs/react';
import AppLayout from '../../Layouts/AppLayout';
import { enumLabel } from '../../lib/format';
import { Card, CardHeader, Field, Input, PageHeader, Select, Textarea } from '../../Components/ui';

export default function ClinicReferralShow({ referral, canManage }) {
    const form = useForm({
        status: referral.status,
        hospital_feedback_notes: referral.hospital_feedback_notes ?? '',
        post_hospital_disposition: referral.post_hospital_disposition ?? '',
        result_file: null,
    });

    const submit = (e) => {
        e.preventDefault();
        form.post('/clinic/referrals/'+referral.id+'/feedback', { forceFormData: true });
    };

    return (
        <AppLayout title="Detail rujukan">
            <PageHeader title={referral.referral_number} description="Detail surat rujukan." />
            <Card className="mb-4">
                <div className="p-4 space-y-2 text-sm">
                    <p>Pasien: {referral.visit?.student?.full_name ?? referral.visit?.employee?.full_name}</p>
                    <p>RS Mitra: {referral.facility?.name}</p>
                    <p>Dokter: {referral.practitioner?.name} ({referral.practitioner?.sip_number})</p>
                    <p>Status: {enumLabel(referral.status)}</p>
                    <a href={'/clinic/referrals/'+referral.id+'/pdf'} className="btn-secondary">Cetak PDF</a>
                </div>
            </Card>
            {canManage && (
                <Card>
                    <CardHeader title="Rujukan balik / hasil RS" />
                    <form onSubmit={submit} className="space-y-3 p-4">
                        <Field label="Status">
                            <Select value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                                <option value="pending_departure">Menunggu berangkat</option>
                                <option value="at_hospital">Di RS</option>
                                <option value="completed_returned">Selesai kembali</option>
                            </Select>
                        </Field>
                        <Field label="Disposisi lanjutan">
                            <Select value={form.data.post_hospital_disposition} onChange={(e) => form.setData('post_hospital_disposition', e.target.value)}>
                                <option value="">-</option>
                                <option value="normal_activity">Aktivitas normal</option>
                                <option value="uks_isolation">Isolasi UKS</option>
                                <option value="dorm_outpatient_meds">Obat rawat jalan asrama</option>
                                <option value="sent_home_sick">Pulang sakit</option>
                                <option value="no_pe_sports">Bebas olahraga</option>
                            </Select>
                        </Field>
                        <Field label="Catatan hasil RS">
                            <Textarea rows={3} value={form.data.hospital_feedback_notes} onChange={(e) => form.setData('hospital_feedback_notes', e.target.value)} />
                        </Field>
                        <Field label="File hasil">
                            <Input type="file" onChange={(e) => form.setData('result_file', e.target.files[0])} />
                        </Field>
                        <button type="submit" disabled={form.processing} className="btn-primary">Simpan hasil</button>
                    </form>
                </Card>
            )}
        </AppLayout>
    );
}
