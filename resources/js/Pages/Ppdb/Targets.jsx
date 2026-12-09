import { Link, router, useForm } from '@inertiajs/react';
import { FileSpreadsheet, Loader2, MapPin, Pencil, Plus, Target, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import {
    Badge, Card, DataTable, Field, Input, Modal, PageHeader, Pagination, Select, StatCard, Textarea, confirmDelete,
} from '../../Components/ui';
import { formatNumber, titleCase } from '../../lib/format';

export default function PpdbTargets({ targets, filters, districts, schools, officers, canManage, counts }) {
    const [editing, setEditing] = useState(null);
    const [search, setSearch] = useState(filters.search ?? '');

    const apply = (params) => router.get('/ppdb/targets', { ...filters, ...params }, { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => {
        const timer = setTimeout(() => {
            if ((filters.search ?? '') !== search) apply({ search });
        }, 350);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <AppLayout title="PPDB target schools">
            <PageHeader
                title="PPDB target schools"
                description="Feeder schools to visit, with coordinates for the geotag check-in and aliases used to match the applicant file."
            >
                <Link href="/ppdb" className="btn-secondary">
                    <Target className="h-4 w-4" /> Monitoring
                </Link>
                <Link href="/ppdb/imports" className="btn-secondary">
                    <FileSpreadsheet className="h-4 w-4" /> Import data
                </Link>
                {canManage && (
                    <Link href="/ppdb/targets/discover" className="btn-secondary">
                        <MapPin className="h-4 w-4" /> Pilih dari data Kemendikdasmen
                    </Link>
                )}
                {canManage && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Add school
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard label="Target schools" value={formatNumber(counts.targets)} icon={Target} tone="indigo" />
                <StatCard label="Visited" value={formatNumber(counts.visited)} icon={Target} tone="emerald" hint="At least one verified check-in" />
                <StatCard label="With coordinates" value={formatNumber(counts.with_coordinates)} icon={Target} tone="sky" hint="Required for geotag validation" />
                <StatCard label="Estimated students" value={formatNumber(counts.estimated_students)} icon={Target} tone="violet" />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-wrap items-center gap-2 border-b border-slate-100 p-3">
                    <Input
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        placeholder="Search name, NPSN or district…"
                        className="w-full sm:w-64"
                    />
                    <Select value={filters.district ?? ''} onChange={(event) => apply({ district: event.target.value })} className="w-full sm:w-44">
                        <option value="">All districts</option>
                        {districts.map((district) => (
                            <option key={district} value={district}>{district}</option>
                        ))}
                    </Select>
                    <Select value={filters.level ?? ''} onChange={(event) => apply({ level: event.target.value })} className="w-full sm:w-36">
                        <option value="">All levels</option>
                        <option value="smp">SMP</option>
                        <option value="mts">MTs</option>
                    </Select>
                    <Select value={filters.status ?? ''} onChange={(event) => apply({ status: event.target.value })} className="w-full sm:w-36">
                        <option value="">All status</option>
                        <option value="negeri">Negeri</option>
                        <option value="swasta">Swasta</option>
                    </Select>
                    {schools.length > 1 && (
                        <Select value={filters.school_id ?? ''} onChange={(event) => apply({ school_id: event.target.value })} className="w-full sm:w-48">
                            <option value="">All schools</option>
                            {schools.map((school) => (
                                <option key={school.id} value={school.id}>{school.name}</option>
                            ))}
                        </Select>
                    )}
                </div>

                <DataTable
                    columns={[
                        {
                            key: 'name',
                            label: 'School',
                            render: (row) => (
                                <div>
                                    <p className="font-medium text-slate-800">{row.name}</p>
                                    <p className="text-[11px] text-slate-500">
                                        {row.npsn ? `NPSN ${row.npsn}` : 'No NPSN'} · {row.district ?? '—'}
                                        {row.source === 'kemendikdasmen' ? ' · data Kemendikdasmen' : ''}
                                    </p>
                                </div>
                            ),
                        },
                        {
                            key: 'level',
                            label: 'Level',
                            render: (row) => (
                                <div className="flex flex-wrap gap-1">
                                    <Badge tone="indigo">{row.level.toUpperCase()}</Badge>
                                    <Badge tone={row.status === 'negeri' ? 'sky' : 'amber'}>{titleCase(row.status)}</Badge>
                                </div>
                            ),
                        },
                        { key: 'pic', label: 'Officer', render: (row) => row.pic ?? '—' },
                        {
                            key: 'verified_visits_count',
                            label: 'Visits',
                            render: (row) => (
                                <Badge tone={row.verified_visits_count > 0 ? 'emerald' : 'slate'}>
                                    {row.verified_visits_count > 0 ? `${row.verified_visits_count} verified` : `${row.visits_count} logged`}
                                </Badge>
                            ),
                        },
                        {
                            key: 'latitude',
                            label: 'Coordinates',
                            render: (row) => (row.latitude !== null && row.longitude !== null
                                ? <span className="text-[11px] text-slate-500">{row.latitude.toFixed(5)}, {row.longitude.toFixed(5)}</span>
                                : <span className="text-[11px] text-rose-600">Not set</span>),
                            hideOnMobile: true,
                        },
                        {
                            key: 'actions',
                            label: '',
                            hideOnMobile: true,
                            render: (row) => (canManage ? (
                                <div className="flex justify-end gap-1">
                                    <button type="button" onClick={() => setEditing(row)} className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-brand-700" title="Edit">
                                        <Pencil className="h-3.5 w-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => confirmDelete(`/ppdb/targets/${row.id}`, `Delete ${row.name} and its visit reports?`)}
                                        className="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                        title="Delete"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            ) : null),
                        },
                    ]}
                    rows={targets.data}
                    empty={<p className="px-4 py-10 text-center text-sm text-slate-500">No target schools yet. Add the feeder schools your team will visit.</p>}
                />

                <Pagination paginator={targets} />
            </Card>

            {editing && (
                <TargetModal
                    target={editing === 'new' ? null : editing}
                    schools={schools}
                    officers={officers}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function TargetModal({ target, schools, officers, onClose }) {
    const isEdit = Boolean(target);
    const { data, setData, post, put, processing, errors } = useForm({
        school_id: target?.school_id ?? schools[0]?.id ?? '',
        name: target?.name ?? '',
        npsn: target?.npsn ?? '',
        level: target?.level ?? 'smp',
        status: target?.status ?? 'negeri',
        district: target?.district ?? '',
        city: target?.city ?? '',
        address: target?.address ?? '',
        latitude: target?.latitude ?? '',
        longitude: target?.longitude ?? '',
        estimated_students: target?.estimated_students ?? '',
        pic_user_id: target?.pic_user_id ?? '',
        notes: target?.notes ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/ppdb/targets/${target.id}`, { onSuccess: onClose });
        else post('/ppdb/targets', { onSuccess: onClose });
    };

    const useCurrentLocation = () => {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition((position) => {
            setData((current) => ({
                ...current,
                latitude: position.coords.latitude.toFixed(6),
                longitude: position.coords.longitude.toFixed(6),
            }));
        });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={isEdit ? 'Edit target school' : 'Add target school'}
            description="Coordinates are used to validate officer check-ins within the visit radius."
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Cancel</button>
                    <button type="submit" form="ppdb-target-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        {isEdit ? 'Save' : 'Create'}
                    </button>
                </div>
            }
        >
            <form id="ppdb-target-form" onSubmit={submit} className="space-y-4">
                <Field label="PPDB school" error={errors.school_id} required>
                    <Select value={data.school_id} onChange={(event) => setData('school_id', event.target.value)}>
                        {schools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                </Field>

                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="School name" error={errors.name} required className="sm:col-span-2">
                        <Input value={data.name} onChange={(event) => setData('name', event.target.value)} placeholder="SMP Negeri 1 Pekalongan" required />
                    </Field>
                    <Field label="NPSN" error={errors.npsn} hint="Optional, 8 digits. Used for exact matching.">
                        <Input value={data.npsn} onChange={(event) => setData('npsn', event.target.value)} />
                    </Field>
                    <Field label="Estimated final-year students" error={errors.estimated_students}>
                        <Input type="number" min="0" value={data.estimated_students} onChange={(event) => setData('estimated_students', event.target.value)} />
                    </Field>
                    <Field label="Level" error={errors.level} required>
                        <Select value={data.level} onChange={(event) => setData('level', event.target.value)}>
                            <option value="smp">SMP</option>
                            <option value="mts">MTs</option>
                        </Select>
                    </Field>
                    <Field label="Status" error={errors.status} required>
                        <Select value={data.status} onChange={(event) => setData('status', event.target.value)}>
                            <option value="negeri">Negeri</option>
                            <option value="swasta">Swasta</option>
                        </Select>
                    </Field>
                    <Field label="District" error={errors.district}>
                        <Input value={data.district} onChange={(event) => setData('district', event.target.value)} />
                    </Field>
                    <Field label="City / regency" error={errors.city}>
                        <Input value={data.city} onChange={(event) => setData('city', event.target.value)} />
                    </Field>
                    <Field label="Address" error={errors.address} className="sm:col-span-2">
                        <Input value={data.address} onChange={(event) => setData('address', event.target.value)} />
                    </Field>
                    <Field label="Latitude" error={errors.latitude}>
                        <Input value={data.latitude} onChange={(event) => setData('latitude', event.target.value)} placeholder="-6.9824" />
                    </Field>
                    <Field label="Longitude" error={errors.longitude}>
                        <Input value={data.longitude} onChange={(event) => setData('longitude', event.target.value)} placeholder="110.4091" />
                    </Field>
                    <div className="sm:col-span-2">
                        <button type="button" onClick={useCurrentLocation} className="btn-secondary text-xs">
                            Use my current location
                        </button>
                    </div>
                    <Field label="Assigned officer" error={errors.pic_user_id} className="sm:col-span-2">
                        <Select value={data.pic_user_id} onChange={(event) => setData('pic_user_id', event.target.value)}>
                            <option value="">Unassigned</option>
                            {officers.map((officer) => (
                                <option key={officer.id} value={officer.id}>{officer.name}</option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Notes" error={errors.notes} className="sm:col-span-2">
                        <Textarea rows={2} value={data.notes} onChange={(event) => setData('notes', event.target.value)} />
                    </Field>
                </div>
            </form>
        </Modal>
    );
}
