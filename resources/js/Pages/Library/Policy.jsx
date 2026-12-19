import { router, useForm } from '@inertiajs/react';
import { Loader2, Save } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, Field, Input, PageHeader, Select } from '../../Components/ui';

export default function Policy({ schools, school_id, policy, can_manage: canManage }) {
    const { data, setData, put, processing, errors } = useForm({
        school_id,
        loan_days: policy.loan_days,
        renewal_days: policy.renewal_days,
        max_renewals: policy.max_renewals,
        grace_days: policy.grace_days,
        fine_per_day: policy.fine_per_day,
        fine_max: policy.fine_max ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        put('/library/policy', { preserveScroll: true });
    };

    return (
        <AppLayout title="Kebijakan pinjaman">
            <PageHeader
                title="Kebijakan pinjaman"
                description="Durasi pinjaman, perpanjangan, dan denda keterlambatan untuk sekolah ini. Denda dicatat pada pinjaman dan tidak pernah masuk ke sistem keuangan."
            >
                {schools.length > 1 && (
                    <Select
                        value={data.school_id}
                        onChange={(event) => router.get('/library/policy', { school_id: event.target.value })}
                        className="sm:max-w-xs"
                    >
                        {schools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                )}
            </PageHeader>

            <form onSubmit={submit} className="space-y-4">
                <fieldset disabled={!canManage} className="space-y-4">
                <Card>
                    <CardHeader title="Peminjaman" description="Dipakai saat pinjaman dibuat tanpa tanggal jatuh tempo eksplisit." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Durasi pinjaman (hari)" required error={errors.loan_days}>
                            <Input
                                type="number"
                                min="1"
                                max="365"
                                value={data.loan_days}
                                onChange={(event) => setData('loan_days', event.target.value)}
                            />
                        </Field>
                        <Field label="Durasi perpanjangan (hari)" required error={errors.renewal_days}>
                            <Input
                                type="number"
                                min="0"
                                max="365"
                                value={data.renewal_days}
                                onChange={(event) => setData('renewal_days', event.target.value)}
                            />
                        </Field>
                        <Field label="Maksimal perpanjangan" required error={errors.max_renewals} hint="0 menonaktifkan perpanjangan.">
                            <Input
                                type="number"
                                min="0"
                                max="10"
                                value={data.max_renewals}
                                onChange={(event) => setData('max_renewals', event.target.value)}
                            />
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Denda keterlambatan" description="Biarkan denda harian di 0 untuk menonaktifkan denda sepenuhnya." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Masa tenggang (hari)" required error={errors.grace_days} hint="Hari setelah tanggal jatuh tempo sebelum denda mulai berlaku.">
                            <Input
                                type="number"
                                min="0"
                                max="60"
                                value={data.grace_days}
                                onChange={(event) => setData('grace_days', event.target.value)}
                            />
                        </Field>
                        <Field label="Denda per hari" required error={errors.fine_per_day}>
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={data.fine_per_day}
                                onChange={(event) => setData('fine_per_day', event.target.value)}
                            />
                        </Field>
                        <Field label="Denda maksimum" error={errors.fine_max} hint="Batas opsional per pinjaman.">
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={data.fine_max}
                                onChange={(event) => setData('fine_max', event.target.value)}
                                placeholder="Tanpa batas"
                            />
                        </Field>
                    </div>
                </Card>
                </fieldset>

                {canManage ? (
                    <div className="flex justify-end">
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                            Simpan kebijakan
                        </button>
                    </div>
                ) : (
                    <p className="text-xs text-slate-500">Hanya baca: peran Anda tidak bisa mengubah kebijakan pinjaman.</p>
                )}
            </form>
        </AppLayout>
    );
}
