import { CheckCircle2, ClipboardList, MapPin } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, PageHeader } from '../../Components/ui';
import { formatDate, formatNumber } from '../../lib/format';
import { VisitModal } from './Visits';

export default function PpdbTasks({ targets, methods, radius, today, stats }) {
    const [checkingIn, setCheckingIn] = useState(null);

    return (
        <AppLayout title="My field tasks">
            <PageHeader
                title="My field tasks"
                description={`Schools assigned to you. Check in from the school gate; a visit counts when you are within ${radius} m.`}
            />

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Schools on my list</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(stats.total)}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Checked in today</p>
                    <p className="mt-1 text-2xl font-bold text-emerald-600">{formatNumber(stats.done_today)}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Still to visit</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(stats.remaining)}</p>
                </Card>
            </div>

            {targets.length === 0 ? (
                <Card className="p-8 text-center">
                    <ClipboardList className="mx-auto h-8 w-8 text-slate-300" />
                    <p className="mt-2 text-sm font-medium text-slate-700">No schools assigned to you yet.</p>
                    <p className="mt-1 text-xs text-slate-500">Ask the PPDB admin to assign target schools to your account.</p>
                </Card>
            ) : (
                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    {targets.map((target) => (
                        <Card key={target.id} className="flex flex-col p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-semibold text-slate-900">{target.name}</p>
                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                        {[target.district, target.city].filter(Boolean).join(' · ') || '—'}
                                    </p>
                                </div>
                                <Badge tone={target.done_today ? 'emerald' : target.has_coordinates ? 'amber' : 'rose'}>
                                    {target.done_today ? 'Done today' : target.has_coordinates ? 'To visit' : 'No coordinates'}
                                </Badge>
                            </div>

                            {target.address && <p className="mt-2 line-clamp-2 text-xs text-slate-500">{target.address}</p>}

                            <dl className="mt-3 grid grid-cols-2 gap-2 text-[11px]">
                                <div>
                                    <dt className="text-slate-500">Last visit</dt>
                                    <dd className="font-medium text-slate-700">{formatDate(target.last_visit_date)}</dd>
                                </div>
                                <div>
                                    <dt className="text-slate-500">Verified visits</dt>
                                    <dd className="font-medium text-slate-700">{formatNumber(target.verified_visits_count)}</dd>
                                </div>
                                <div className="col-span-2">
                                    <dt className="text-slate-500">Officer</dt>
                                    <dd className="font-medium text-slate-700">
                                        {target.assigned_to_me ? 'You' : target.pic ?? 'Unassigned'}
                                    </dd>
                                </div>
                            </dl>

                            <div className="mt-3 pt-3 border-t border-slate-100">
                                {target.done_today ? (
                                    <p className="flex items-center gap-1.5 text-xs font-semibold text-emerald-600">
                                        <CheckCircle2 className="h-3.5 w-3.5" /> Checked in today
                                    </p>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => setCheckingIn(target)}
                                        disabled={!target.has_coordinates}
                                        className="btn-primary w-full text-xs"
                                        title={target.has_coordinates ? 'Check in with GPS' : 'Ask an admin to add coordinates for this school'}
                                    >
                                        <MapPin className="h-3.5 w-3.5" /> Check in
                                    </button>
                                )}
                            </div>
                        </Card>
                    ))}
                </div>
            )}

            {checkingIn && (
                <VisitModal
                    targets={targets}
                    target={checkingIn}
                    methods={methods}
                    radius={radius}
                    today={today}
                    onClose={() => setCheckingIn(null)}
                />
            )}
        </AppLayout>
    );
}
