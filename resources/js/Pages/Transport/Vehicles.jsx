import { useForm } from '@inertiajs/react';
import { Bus, Gauge, Loader2, Pencil, Plus, Trash2, Wrench } from 'lucide-react';
import { useMemo, useState } from 'react';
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
    SearchInput,
    Select,
    StatusBadge,
    Textarea,
    confirmDelete,
} from '../../Components/ui';
import { useCan } from '../../lib/auth';
import { enumLabel, formatDate, formatNumber } from '../../lib/format';

export default function Vehicles({ vehicles, schools, branches, drivers, filters, counts }) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [editing, setEditing] = useState(null);

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();
        return vehicles.filter((vehicle) => {
            const matchesTerm =
                !term || [vehicle.plate_number, vehicle.brand, vehicle.model].filter(Boolean).some((value) => value.toLowerCase().includes(term));
            const matchesStatus = !status || vehicle.status === status;
            return matchesTerm && matchesStatus;
        });
    }, [vehicles, search, status]);

    const columns = [
        {
            key: 'plate_number',
            label: 'Kendaraan',
            render: (vehicle) => (
                <div className="flex items-center gap-2.5">
                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-teal-50 text-teal-600">
                        <Bus className="h-4 w-4" />
                    </span>
                    <div>
                        <p className="font-medium text-slate-800">{vehicle.plate_number}</p>
                        <p className="text-[11px] text-slate-500">
                            {vehicle.brand} {vehicle.model} {vehicle.year ? `· ${vehicle.year}` : ''}
                        </p>
                    </div>
                </div>
            ),
        },
        { key: 'type', label: 'Jenis', render: (vehicle) => <span className="text-slate-600">{enumLabel(vehicle.type)}</span> },
        {
            key: 'capacity',
            label: 'Kapasitas',
            render: (vehicle) => <span className="tabular-nums text-slate-700">{vehicle.capacity} kursi</span>,
        },
        { key: 'condition', label: 'Kondisi', render: (vehicle) => <StatusBadge value={vehicle.condition} /> },
        { key: 'status', label: 'Status', render: (vehicle) => <StatusBadge value={vehicle.status} /> },
        {
            key: 'driver',
            label: 'Pengemudi',
            render: (vehicle) => (
                <div>
                    <p className="text-slate-700">{vehicle.driver ?? 'Belum ditugaskan'}</p>
                    <p className="text-[11px] text-slate-500">{vehicle.branch ?? 'Tanpa cabang'}</p>
                </div>
            ),
        },
        {
            key: 'tax_expiry',
            label: 'Jatuh tempo pajak',
            render: (vehicle) => <span className="text-xs text-slate-500">{formatDate(vehicle.tax_expiry)}</span>,
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (vehicle) =>
                can('transport.manage') ? (
                    <div className="flex items-center justify-end gap-1">
                        <button
                            type="button"
                            onClick={() => setEditing(vehicle)}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-brand-700"
                        >
                            <Pencil className="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/transport/vehicles/${vehicle.id}`, `Hapus ${vehicle.plate_number} dari armada?`)}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    </div>
                ) : null,
        },
    ];

    return (
        <AppLayout title="Armada">
            <PageHeader title="Armada transportasi" description="Kendaraan, pengemudi, dan tanggal kepatuhan di semua cabang.">
                {can('transport.manage') && (
                    <button type="button" onClick={() => setEditing('new')} className="btn-primary">
                        <Plus className="h-4 w-4" /> Tambah kendaraan
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Kendaraan" value={counts.total} icon={Bus} />
                <Tile label="Aktif" value={counts.active} icon={Gauge} tone="emerald" />
                <Tile label="Dalam perawatan" value={counts.maintenance} icon={Wrench} tone="amber" />
                <Tile label="Total kursi" value={counts.capacity} icon={Bus} tone="sky" />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <SearchInput value={search} onChange={setSearch} placeholder="Cari pelat, merek…" className="sm:max-w-xs" />
                    <Select value={status} onChange={(event) => setStatus(event.target.value)} className="sm:max-w-[12rem]">
                        <option value="">Semua status</option>
                        <option value="active">Aktif</option>
                        <option value="maintenance">Perawatan</option>
                        <option value="inactive">Nonaktif</option>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    rows={filtered}
                    empty={<EmptyState icon={Bus} title="Kendaraan tidak ditemukan" description="Tambah kendaraan pertama ke armada ini." />}
                />
            </Card>

            {editing && (
                <VehicleModal
                    vehicle={editing === 'new' ? null : editing}
                    schools={schools}
                    branches={branches}
                    drivers={drivers}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

function Tile({ label, value, icon: Icon, tone = 'indigo' }) {
    const tones = {
        indigo: 'bg-brand-50 text-brand-600',
        emerald: 'bg-emerald-50 text-emerald-600',
        amber: 'bg-amber-50 text-amber-600',
        sky: 'bg-sky-50 text-sky-600',
    };

    return (
        <div className="card flex items-center gap-3 p-3.5">
            <span className={`flex h-9 w-9 items-center justify-center rounded-xl ${tones[tone]}`}>
                <Icon className="h-4 w-4" />
            </span>
            <div>
                <p className="text-lg font-bold leading-tight text-slate-900">{formatNumber(value)}</p>
                <p className="text-[11px] text-slate-500">{label}</p>
            </div>
        </div>
    );
}

function VehicleModal({ vehicle, schools, branches, drivers, onClose }) {
    const isEdit = Boolean(vehicle);
    const { data, setData, post, put, processing, errors } = useForm({
        school_id: vehicle?.school_id ?? schools[0]?.id ?? '',
        branch_id: vehicle?.branch_id ?? '',
        plate_number: vehicle?.plate_number ?? '',
        brand: vehicle?.brand ?? '',
        model: vehicle?.model ?? '',
        type: vehicle?.type ?? 'bus',
        capacity: vehicle?.capacity ?? 30,
        year: vehicle?.year ?? new Date().getFullYear(),
        condition: vehicle?.condition ?? 'good',
        status: vehicle?.status ?? 'active',
        driver_employee_id: vehicle?.driver_employee_id ?? '',
        attendant_name: vehicle?.attendant_name ?? '',
        tax_expiry: vehicle?.tax_expiry ? String(vehicle.tax_expiry).slice(0, 10) : '',
        insurance_expiry: vehicle?.insurance_expiry ? String(vehicle.insurance_expiry).slice(0, 10) : '',
        notes: vehicle?.notes ?? '',
    });

    const visibleBranches = branches.filter((branch) => branch.school_id === data.school_id);

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) put(`/transport/vehicles/${vehicle.id}`, { onSuccess: onClose });
        else post('/transport/vehicles', { onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title={isEdit ? `Ubah ${vehicle.plate_number}` : 'Tambah kendaraan'}
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="vehicle-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                        {isEdit ? 'Simpan perubahan' : 'Tambah kendaraan'}
                    </button>
                </div>
            }
        >
            <form id="vehicle-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Nomor pelat" required error={errors.plate_number}>
                    <Input value={data.plate_number} onChange={(e) => setData('plate_number', e.target.value.toUpperCase())} required />
                </Field>
                <Field label="Jenis" required error={errors.type}>
                    <Select value={data.type} onChange={(e) => setData('type', e.target.value)}>
                        {['bus', 'minibus', 'van', 'car'].map((type) => (
                            <option key={type} value={type}>{enumLabel(type)}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Merek" error={errors.brand}>
                    <Input value={data.brand} onChange={(e) => setData('brand', e.target.value)} />
                </Field>
                <Field label="Model" error={errors.model}>
                    <Input value={data.model} onChange={(e) => setData('model', e.target.value)} />
                </Field>
                <Field label="Kapasitas" required error={errors.capacity}>
                    <Input type="number" min="1" value={data.capacity} onChange={(e) => setData('capacity', e.target.value)} />
                </Field>
                <Field label="Tahun" error={errors.year}>
                    <Input type="number" value={data.year} onChange={(e) => setData('year', e.target.value)} />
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
                <Field label="Kondisi" error={errors.condition}>
                    <Select value={data.condition} onChange={(e) => setData('condition', e.target.value)}>
                        {['good', 'minor_damage', 'major_damage', 'broken'].map((condition) => (
                            <option key={condition} value={condition}>{enumLabel(condition)}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Status" error={errors.status}>
                    <Select value={data.status} onChange={(e) => setData('status', e.target.value)}>
                        {['active', 'maintenance', 'inactive'].map((status) => (
                            <option key={status} value={status}>{enumLabel(status)}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Pengemudi" error={errors.driver_employee_id}>
                    <Select value={data.driver_employee_id} onChange={(e) => setData('driver_employee_id', e.target.value)}>
                        <option value="">Belum ditugaskan</option>
                        {drivers.map((driver) => (
                            <option key={driver.id} value={driver.id}>{driver.full_name}</option>
                        ))}
                    </Select>
                </Field>
                <Field label="Pendamping" error={errors.attendant_name}>
                    <Input value={data.attendant_name} onChange={(e) => setData('attendant_name', e.target.value)} />
                </Field>
                <Field label="Jatuh tempo pajak" error={errors.tax_expiry}>
                    <Input type="date" value={data.tax_expiry} onChange={(e) => setData('tax_expiry', e.target.value)} />
                </Field>
                <Field label="Jatuh tempo asuransi" error={errors.insurance_expiry}>
                    <Input type="date" value={data.insurance_expiry} onChange={(e) => setData('insurance_expiry', e.target.value)} />
                </Field>
                <Field label="Catatan" error={errors.notes} className="sm:col-span-2">
                    <Textarea rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
