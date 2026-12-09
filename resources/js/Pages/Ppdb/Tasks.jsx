import { CheckCircle2, ClipboardList, MapPin } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, EmptyState, PageHeader, StatCard } from '../../Components/ui';
import { formatDate, formatNumber } from '../../lib/format';
import { VisitModal } from './Visits';

export default function PpdbTasks({ targets, methods, radius, today, stats }) {
    const [checkingIn, setCheckingIn] = useState(null);

    return (
        <AppLayout title="Tugas lapangan saya">
            <PageHeader
                title="Tugas lapangan saya"
                description={`Sekolah yang ditugaskan kepada Anda. Lakukan check-in dari sekolah; kunjungan dihitung bila jaraknya dalam ${radius} m.`}
            />

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <StatCard label="Sekolah di daftar saya" value={formatNumber(stats.total)} />
                <StatCard label="Check-in hari ini" value={formatNumber(stats.done_today)} hint="Kunjungan yang sudah tercatat" />
                <StatCard label="Belum dikunjungi" value={formatNumber(stats.remaining)} />
            </div>

            {targets.length === 0 ? (
                <Card>
                    <EmptyState
                        icon={ClipboardList}
                        title="Belum ada sekolah untuk Anda"
                        description="Minta admin PPDB menugaskan sekolah sasaran ke akun Anda."
                    />
                </Card>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    {targets.map((target) => (
                        <Card key={target.id} className="flex flex-col p-5">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-semibold text-slate-900">{target.name}</p>
                                    <p className="mt-1 text-xs text-slate-500">
                                        {[target.district, target.city].filter(Boolean).join(' · ') || 'Lokasi belum diisi'}
                                    </p>
                                </div>
                                <Badge tone={target.done_today ? 'emerald' : target.has_coordinates ? 'amber' : 'rose'}>
                                    {target.done_today ? 'Selesai hari ini' : target.has_coordinates ? 'Perlu dikunjungi' : 'Tanpa koordinat'}
                                </Badge>
                            </div>

                            {target.address && <p className="mt-3 line-clamp-2 text-xs leading-relaxed text-slate-500">{target.address}</p>}

                            <dl className="mt-4 grid grid-cols-2 gap-3 border-t border-slate-100 pt-4 text-xs">
                                <div>
                                    <dt className="text-slate-500">Kunjungan terakhir</dt>
                                    <dd className="mt-0.5 font-medium text-slate-700">{formatDate(target.last_visit_date)}</dd>
                                </div>
                                <div>
                                    <dt className="text-slate-500">Kunjungan terverifikasi</dt>
                                    <dd className="mt-0.5 font-medium tabular-nums text-slate-700">{formatNumber(target.verified_visits_count)}</dd>
                                </div>
                                <div className="col-span-2">
                                    <dt className="text-slate-500">Petugas</dt>
                                    <dd className="mt-0.5 font-medium text-slate-700">
                                        {target.assigned_to_me ? 'Anda' : target.pic ?? 'Belum ditugaskan'}
                                    </dd>
                                </div>
                            </dl>

                            <div className="mt-4 border-t border-slate-100 pt-4">
                                {target.done_today ? (
                                    <p className="flex items-center gap-1.5 text-xs font-medium text-emerald-700">
                                        <CheckCircle2 className="h-3.5 w-3.5" /> Sudah check-in hari ini
                                    </p>
                                ) : (
                                    <button
                                        type="button"
                                        onClick={() => setCheckingIn(target)}
                                        disabled={!target.has_coordinates}
                                        className="btn-primary w-full text-xs"
                                        title={target.has_coordinates ? 'Check-in dengan GPS' : 'Minta admin mengisi koordinat sekolah ini'}
                                    >
                                        <MapPin className="h-3.5 w-3.5" /> Check-in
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
