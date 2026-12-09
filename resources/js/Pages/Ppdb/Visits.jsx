import { Link } from '@inertiajs/react';
import { router, useForm } from '@inertiajs/react';
import { Crosshair, Loader2, MapPin, ShieldCheck, Target } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Badge, Card, CardHeader, DataTable, Field, Input, Modal, PageHeader, Select, Textarea, confirmDelete } from '../../Components/ui';
import { formatDate, formatNumber, titleCase } from '../../lib/format';
import { compressImage } from '../../lib/image';

export default function PpdbVisits({ targets, visits, canVisit, canManage, methods, radius, today }) {
    const [checkingIn, setCheckingIn] = useState(null);

    const verifiedCount = visits.filter((visit) => visit.is_verified).length;

    return (
        <AppLayout title="PPDB visits">
            <PageHeader
                title="Field visits"
                description={`Officers check in with GPS. A visit is verified when it is within ${radius} m of the target school.`}
            >
                <Link href="/ppdb/targets" className="btn-secondary">
                    <Target className="h-4 w-4" /> Target schools
                </Link>
                <Link href="/ppdb" className="btn-primary">
                    <ShieldCheck className="h-4 w-4" /> Monitoring
                </Link>
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-3">
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Assigned / reachable schools</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(targets.length)}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Visits logged</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(visits.length)}</p>
                </Card>
                <Card className="p-4">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Verified by geotag</p>
                    <p className="mt-1 text-2xl font-bold text-slate-900">{formatNumber(verifiedCount)}</p>
                </Card>
            </div>

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Schools to visit" description="Tap a school to log a geotagged check-in." />
                    <DataTable
                        columns={[
                            {
                                key: 'name',
                                label: 'School',
                                render: (row) => (
                                    <div>
                                        <p className="font-medium text-slate-800">{row.name}</p>
                                        <p className="text-[11px] text-slate-500">{row.district ?? '—'} · {row.pic ? `PIC ${row.pic}` : 'Unassigned'}</p>
                                    </div>
                                ),
                            },
                            {
                                key: 'state',
                                label: 'Visit',
                                render: (row) => (
                                    <Badge tone={row.verified_visits_count > 0 ? 'emerald' : row.has_coordinates ? 'amber' : 'rose'}>
                                        {row.verified_visits_count > 0 ? `${row.verified_visits_count} verified` : row.has_coordinates ? 'Pending' : 'No coordinates'}
                                    </Badge>
                                ),
                            },
                            {
                                key: 'last_visit_date',
                                label: 'Last visit',
                                render: (row) => formatDate(row.last_visit_date),
                                hideOnMobile: true,
                            },
                            {
                                key: 'actions',
                                label: '',
                                hideOnMobile: true,
                                render: (row) => (canVisit && row.has_coordinates ? (
                                    <button type="button" onClick={() => setCheckingIn(row)} className="btn-secondary text-xs">
                                        <MapPin className="h-3.5 w-3.5" /> Check in
                                    </button>
                                ) : null),
                            },
                        ]}
                        rows={targets}
                        empty={<p className="px-4 py-8 text-center text-sm text-slate-500">No schools assigned to you yet.</p>}
                    />

                    {canVisit && (
                        <div className="border-t border-slate-100 p-3">
                            <button
                                type="button"
                                onClick={() => setCheckingIn(targets[0] ?? null)}
                                disabled={targets.length === 0}
                                className="btn-primary w-full"
                            >
                                <MapPin className="h-4 w-4" /> Log a visit
                            </button>
                        </div>
                    )}
                </Card>

                <Card className="overflow-hidden">
                    <CardHeader title="Recent visit reports" description="Geotag distance and verification status." />
                    <DataTable
                        columns={[
                            { key: 'school', label: 'School' },
                            { key: 'officer', label: 'Officer' },
                            { key: 'visit_date', label: 'Date', render: (row) => formatDate(row.visit_date) },
                            {
                                key: 'is_verified',
                                label: 'Geotag',
                                render: (row) => (
                                    <div className="flex flex-col items-end gap-1 sm:items-start">
                                        <Badge tone={row.is_verified ? 'emerald' : row.outcome === 'not_reached' ? 'slate' : 'amber'}>
                                            {row.outcome === 'not_reached' ? 'Not reached' : row.is_verified ? 'Verified' : 'Outside radius / awaiting verification'}
                                        </Badge>
                                        <span className="text-[11px] text-slate-500">
                                            {row.outcome === 'not_reached'
                                                ? row.notes ?? '—'
                                                : `${formatNumber(row.distance_meters)} m away${row.accuracy_meters ? ` · GPS ±${formatNumber(row.accuracy_meters)} m` : ''}`}
                                        </span>
                                        {row.outcome === 'visited' && (
                                            <span className="text-[11px] text-slate-500">
                                                {formatNumber(row.brochure_count)} brochures · {formatNumber(row.audience_count)} audience
                                            </span>
                                        )}
                                        {row.photo_url && (
                                            <a href={row.photo_url} target="_blank" rel="noreferrer" className="text-[11px] font-semibold text-brand-700 hover:underline">
                                                View photo evidence
                                            </a>
                                        )}
                                    </div>
                                ),
                            },
                            {
                                key: 'actions',
                                label: '',
                                hideOnMobile: true,
                                render: (row) => (
                                    <div className="flex flex-col items-end gap-1.5">
                                        {canManage && row.outcome === 'visited' && (
                                            <button
                                                type="button"
                                                onClick={() => router.post(`/ppdb/visits/${row.id}/verify`, {}, { preserveScroll: true })}
                                                className={`inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-semibold transition ${
                                                    row.is_verified
                                                        ? 'bg-slate-100 text-slate-600 hover:bg-slate-200'
                                                        : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                }`}
                                                title={row.is_verified ? 'Remove manual verification' : 'Verify after checking the photo and GPS accuracy'}
                                            >
                                                <ShieldCheck className="h-3.5 w-3.5" />
                                                {row.is_verified ? 'Undo verification' : 'Verify manually'}
                                            </button>
                                        )}
                                        {canManage && (
                                            <button
                                                type="button"
                                                onClick={() => confirmDelete(`/ppdb/visits/${row.id}`, 'Delete this visit report?')}
                                                className="text-[11px] font-semibold text-rose-600 hover:underline"
                                            >
                                                Delete
                                            </button>
                                        )}
                                    </div>
                                ),
                            },
                        ]}
                        rows={visits}
                        empty={<p className="px-4 py-8 text-center text-sm text-slate-500">No visits logged yet.</p>}
                    />
                </Card>
            </div>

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

export function VisitModal({ targets, target, methods, radius, today, onClose }) {
    const [locating, setLocating] = useState(false);
    const [locationError, setLocationError] = useState(null);

    const { data, setData, post, processing, errors } = useForm({
        target_school_id: target?.id ?? '',
        outcome: 'visited',
        visit_date: today,
        method: 'brochure',
        brochure_count: 0,
        audience_count: 0,
        checkin_latitude: '',
        checkin_longitude: '',
        accuracy_meters: '',
        notes: '',
        photo: null,
    });

    const selected = targets.find((row) => row.id === data.target_school_id) ?? target;

    const locate = () => {
        if (!navigator.geolocation) {
            setLocationError('This browser does not support geolocation.');
            return;
        }

        setLocating(true);
        setLocationError(null);

        navigator.geolocation.getCurrentPosition(
            (position) => {
                setData((current) => ({
                    ...current,
                    checkin_latitude: position.coords.latitude.toFixed(6),
                    checkin_longitude: position.coords.longitude.toFixed(6),
                    accuracy_meters: Math.round(position.coords.accuracy ?? 0),
                }));
                setLocating(false);
            },
            () => {
                setLocationError('Location was refused. Allow location access, or log the visit as "not reached".');
                setLocating(false);
            },
            { enableHighAccuracy: true, timeout: 15000 },
        );
    };

    const submit = (event) => {
        event.preventDefault();
        post('/ppdb/visits', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title="Log a visit"
            description={`Check in from the school gate. Verified when within ${radius} m of the school coordinates.`}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Cancel</button>
                    <button type="submit" form="ppdb-visit-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        Save visit
                    </button>
                </div>
            }
        >
            <form id="ppdb-visit-form" onSubmit={submit} className="space-y-4">
                <Field label="Target school" error={errors.target_school_id} required>
                    <Select value={data.target_school_id} onChange={(event) => setData('target_school_id', event.target.value)}>
                        {targets.map((row) => (
                            <option key={row.id} value={row.id}>{row.name}</option>
                        ))}
                    </Select>
                </Field>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Outcome" error={errors.outcome} required>
                        <Select value={data.outcome} onChange={(event) => setData('outcome', event.target.value)}>
                            <option value="visited">Visited the school</option>
                            <option value="not_reached">Did not reach the school</option>
                        </Select>
                    </Field>
                    <Field label="Visit date" error={errors.visit_date} required>
                        <Input type="date" max={today} value={data.visit_date} onChange={(event) => setData('visit_date', event.target.value)} />
                    </Field>
                    <Field label="Method" error={errors.method}>
                        <Select value={data.method ?? ''} onChange={(event) => setData('method', event.target.value)}>
                            <option value="">Not specified</option>
                            {methods.map((method) => (
                                <option key={method} value={method}>{titleCase(method)}</option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Brochures distributed" error={errors.brochure_count}>
                        <Input type="number" min="0" value={data.brochure_count} onChange={(event) => setData('brochure_count', event.target.value)} />
                    </Field>
                    <Field label="Students addressed" error={errors.audience_count}>
                        <Input type="number" min="0" value={data.audience_count} onChange={(event) => setData('audience_count', event.target.value)} />
                    </Field>
                    <Field label="Documentation photo" error={errors.photo} hint="Compressed in the browser before upload. Optional.">
                        <input
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            onChange={async (event) => {
                                const file = event.target.files?.[0] ?? null;
                                setData('photo', file ? await compressImage(file) : null);
                            }}
                            className="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200"
                        />
                    </Field>
                </div>

                {data.outcome === 'visited' && (
                    <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <button type="button" onClick={locate} disabled={locating} className="btn-secondary text-xs">
                                {locating ? <Loader2 className="h-3.5 w-3.5 animate-spin" /> : <Crosshair className="h-3.5 w-3.5" />}
                                Take GPS check-in
                            </button>
                            {selected && !selected.has_coordinates && (
                                <span className="text-[11px] text-rose-600">This school has no coordinates; add them first.</span>
                            )}
                        </div>
                        {locationError && <p className="mt-2 text-[11px] text-rose-600">{locationError}</p>}
                        <div className="mt-3 grid gap-3 sm:grid-cols-3">
                            <Field label="Latitude" error={errors.checkin_latitude}>
                                <Input value={data.checkin_latitude} onChange={(event) => setData('checkin_latitude', event.target.value)} />
                            </Field>
                            <Field label="Longitude" error={errors.checkin_longitude}>
                                <Input value={data.checkin_longitude} onChange={(event) => setData('checkin_longitude', event.target.value)} />
                            </Field>
                            <Field label="GPS accuracy (m)" error={errors.accuracy_meters} hint="From the browser; helps the admin verify an out-of-radius check-in.">
                                <Input value={data.accuracy_meters} onChange={(event) => setData('accuracy_meters', event.target.value)} />
                            </Field>
                        </div>
                    </div>
                )}

                <Field label="Notes" error={errors.notes} hint="For example the school counsellor contact or why the school was not reached.">
                    <Textarea rows={3} value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
