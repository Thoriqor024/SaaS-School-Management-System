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
        <AppLayout title="Loan policy">
            <PageHeader
                title="Loan policy"
                description="Default loan length, renewals and overdue fines for this school. Fines are recorded on the loan and never posted to the finance system."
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
                    <CardHeader title="Borrowing" description="Used when a loan is issued without an explicit due date." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Loan length (days)" required error={errors.loan_days}>
                            <Input
                                type="number"
                                min="1"
                                max="365"
                                value={data.loan_days}
                                onChange={(event) => setData('loan_days', event.target.value)}
                            />
                        </Field>
                        <Field label="Renewal length (days)" required error={errors.renewal_days}>
                            <Input
                                type="number"
                                min="0"
                                max="365"
                                value={data.renewal_days}
                                onChange={(event) => setData('renewal_days', event.target.value)}
                            />
                        </Field>
                        <Field label="Maximum renewals" required error={errors.max_renewals} hint="0 disables renewals.">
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
                    <CardHeader title="Overdue fines" description="Leave the daily fine at 0 to disable fines entirely." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Grace period (days)" required error={errors.grace_days} hint="Days after the due date before a fine starts.">
                            <Input
                                type="number"
                                min="0"
                                max="60"
                                value={data.grace_days}
                                onChange={(event) => setData('grace_days', event.target.value)}
                            />
                        </Field>
                        <Field label="Fine per day" required error={errors.fine_per_day}>
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={data.fine_per_day}
                                onChange={(event) => setData('fine_per_day', event.target.value)}
                            />
                        </Field>
                        <Field label="Maximum fine" error={errors.fine_max} hint="Optional cap per loan.">
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={data.fine_max}
                                onChange={(event) => setData('fine_max', event.target.value)}
                                placeholder="No cap"
                            />
                        </Field>
                    </div>
                </Card>
                </fieldset>

                {canManage ? (
                    <div className="flex justify-end">
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                            Save policy
                        </button>
                    </div>
                ) : (
                    <p className="text-xs text-slate-500">Read-only: your role cannot change the loan policy.</p>
                )}
            </form>
        </AppLayout>
    );
}
