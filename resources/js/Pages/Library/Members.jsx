import { Link, router, useForm } from '@inertiajs/react';
import { Contact, Loader2, Plus, QrCode, Trash2, UserPlus, Users } from 'lucide-react';
import { useState } from 'react';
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
    Pagination,
    SearchInput,
    Select,
    StatusBadge,
    confirmDelete,
} from '../../Components/ui';
import { useAuthUser, useCan } from '../../lib/auth';
import { enumLabel, formatDate, formatNumber, initials } from '../../lib/format';

export default function Members({ members, students, employees, schools, branches, filters, counts }) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search ?? '');
    const [type, setType] = useState(filters.member_type ?? '');
    const [adding, setAdding] = useState(false);

    const apply = (overrides = {}) => {
        router.get('/library/members', { ...filters, search, member_type: type, ...overrides }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const toggleStatus = (member) => {
        router.put(
            `/library/members/${member.id}`,
            {
                status: member.status === 'active' ? 'suspended' : 'active',
                max_loans: member.max_loans,
                expires_at: member.expires_at,
            },
            { preserveScroll: true }
        );
    };

    const columns = [
        {
            key: 'name',
            label: 'Anggota',
            render: (member) => (
                <div className="flex items-center gap-2.5">
                    {member.photo_url ? (
                        <img
                            src={member.photo_url}
                            alt={member.name}
                            className="h-8 w-8 shrink-0 rounded-lg object-cover ring-1 ring-slate-200/70"
                        />
                    ) : (
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-violet-50 text-[11px] font-bold text-violet-700">
                            {initials(member.name)}
                        </span>
                    )}
                    <div className="min-w-0">
                        <Link href={`/library/members/${member.id}`} className="font-medium text-slate-800 hover:text-violet-700 hover:underline">{member.name}</Link>
                        <p className="text-[11px] text-slate-500">{member.member_code} · {enumLabel(member.member_type)}</p>
                    </div>
                </div>
            ),
        },
        { key: 'identity', label: 'Identitas', render: (member) => <span className="text-xs text-slate-600">{member.identity ?? member.classroom ?? '—'}</span> },
        { key: 'branch', label: 'Cabang', render: (member) => <span className="text-xs text-slate-600">{member.branch ?? '—'}</span> },
        { key: 'joined_at', label: 'Bergabung', render: (member) => <span className="text-xs text-slate-500">{formatDate(member.joined_at)}</span> },
        { key: 'expires_at', label: 'Kedaluwarsa', render: (member) => <span className="text-xs text-slate-500">{formatDate(member.expires_at)}</span> },
        {
            key: 'active_loans',
            label: 'Dipinjam',
            render: (member) => (
                <Badge tone={member.active_loans > 0 ? 'amber' : 'slate'}>
                    {member.active_loans} / {member.max_loans}
                </Badge>
            ),
        },
        {
            key: 'status',
            label: 'Status',
            render: (member) =>
                can('library.manage') ? (
                    <button type="button" onClick={() => toggleStatus(member)} title="Ubah status keanggotaan">
                        <StatusBadge value={member.status} />
                    </button>
                ) : (
                    <StatusBadge value={member.status} />
                ),
        },
        {
            key: 'actions',
            label: 'Aksi',
            className: 'text-right',
            headerClassName: 'text-right',
            render: (member) => (
                <div className="flex items-center justify-end gap-1">
                    <Link
                        href={`/library/members/${member.id}/card`}
                        className="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 hover:text-sky-700"
                        title="Cetak kartu anggota"
                    >
                        <QrCode className="h-4 w-4" />
                    </Link>
                    {can('library.manage') && (
                        <button
                            type="button"
                            onClick={() => confirmDelete(`/library/members/${member.id}`, `Hapus keanggotaan ${member.name}?`)}
                            className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                        >
                            <Trash2 className="h-4 w-4" />
                        </button>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout title="Anggota perpustakaan">
            <PageHeader title="Anggota perpustakaan" description="Daftarkan siswa dan pegawai, atur batas pinjaman, dan tangguhkan keanggotaan bila perlu.">
                {can('library.manage') && (
                    <button type="button" onClick={() => setAdding(true)} className="btn-primary">
                        <UserPlus className="h-4 w-4" /> Daftarkan anggota
                    </button>
                )}
            </PageHeader>

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Tile label="Anggota" value={counts.total} icon={Contact} />
                <Tile label="Siswa" value={counts.students} icon={Users} tone="sky" />
                <Tile label="Pegawai" value={counts.employees} icon={Users} tone="violet" />
                <Tile label="Aktif" value={counts.active} icon={Contact} tone="emerald" />
            </div>

            <Card className="overflow-hidden">
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <SearchInput value={search} onChange={setSearch} placeholder="Cari nama atau kode anggota…" className="sm:max-w-xs" />
                    <Select
                        value={type}
                        onChange={(event) => {
                            setType(event.target.value);
                            apply({ member_type: event.target.value });
                        }}
                        className="sm:max-w-[12rem]"
                    >
                        <option value="">Semua anggota</option>
                        <option value="student">Siswa</option>
                        <option value="employee">Pegawai</option>
                    </Select>
                </div>

                <DataTable
                    columns={columns}
                    rows={members.data}
                    empty={<EmptyState icon={Contact} title="Belum ada anggota terdaftar" description="Daftarkan siswa atau pegawai untuk mulai meminjamkan buku." />}
                />

                <Pagination paginator={members} />
            </Card>

            {adding && (
                <MemberModal
                    students={students}
                    employees={employees}
                    schools={schools}
                    branches={branches}
                    onClose={() => setAdding(false)}
                />
            )}
        </AppLayout>
    );
}

function Tile({ label, value, icon: Icon, tone = 'indigo' }) {
    const tones = {
        indigo: 'bg-brand-50 text-brand-600',
        sky: 'bg-sky-50 text-sky-600',
        violet: 'bg-violet-50 text-violet-600',
        emerald: 'bg-emerald-50 text-emerald-600',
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

function MemberModal({ students, employees, schools, branches, onClose }) {
    const authUser = useAuthUser();
    const defaultSchoolId = authUser?.school?.id ?? schools[0]?.id ?? '';

    const { data, setData, post, processing, errors } = useForm({
        school_id: defaultSchoolId,
        branch_id: '',
        member_type: 'student',
        student_id: '',
        employee_id: '',
        joined_at: new Date().toISOString().slice(0, 10),
        expires_at: new Date(new Date().setFullYear(new Date().getFullYear() + 1)).toISOString().slice(0, 10),
        max_loans: 3,
        status: 'active',
        notes: '',
    });

    const visibleBranches = branches.filter((branch) => branch.school_id === data.school_id);
    // A membership may only be linked to a person of the selected school.
    const people = (data.member_type === 'student' ? students : employees).filter((person) => person.school_id === data.school_id);

    const submit = (event) => {
        event.preventDefault();
        post('/library/members', { onSuccess: onClose });
    };

    return (
        <Modal
            open
            onClose={onClose}
            title="Daftarkan anggota perpustakaan"
            footer={
                <div className="flex justify-end gap-2">
                    <button type="button" onClick={onClose} className="btn-secondary">Batal</button>
                    <button type="submit" form="member-form" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                        Daftar
                    </button>
                </div>
            }
        >
            <form id="member-form" onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Jenis anggota" required error={errors.member_type}>
                    <Select
                        value={data.member_type}
                        onChange={(e) => setData((values) => ({ ...values, member_type: e.target.value, student_id: '', employee_id: '' }))}
                    >
                        <option value="student">Siswa</option>
                        <option value="employee">Guru / pegawai</option>
                    </Select>
                </Field>
                <Field label="Sekolah" required error={errors.school_id}>
                    <Select
                        value={data.school_id}
                        onChange={(e) => setData((values) => ({ ...values, school_id: e.target.value, branch_id: '', student_id: '', employee_id: '' }))}
                    >
                        {schools.map((school) => (
                            <option key={school.id} value={school.id}>{school.name}</option>
                        ))}
                    </Select>
                </Field>
                <Field label={data.member_type === 'student' ? 'Siswa' : 'Pegawai'} required error={errors.student_id ?? errors.employee_id} className="sm:col-span-2">
                    <Select
                        value={data.member_type === 'student' ? data.student_id : data.employee_id}
                        onChange={(e) => setData(data.member_type === 'student' ? 'student_id' : 'employee_id', e.target.value)}
                        required
                    >
                        <option value="">Pilih orang</option>
                        {people.map((person) => (
                            <option key={person.id} value={person.id}>
                                {person.full_name} {person.classroom ? `· ${person.classroom}` : person.position ? `· ${person.position}` : ''}
                            </option>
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
                <Field label="Status" error={errors.status}>
                    <Select value={data.status} onChange={(e) => setData('status', e.target.value)}>
                        <option value="active">Aktif</option>
                        <option value="suspended">Ditangguhkan</option>
                    </Select>
                </Field>
                <Field label="Bergabung" error={errors.joined_at}>
                    <Input type="date" value={data.joined_at} onChange={(e) => setData('joined_at', e.target.value)} />
                </Field>
                <Field label="Kedaluwarsa" error={errors.expires_at}>
                    <Input type="date" value={data.expires_at} onChange={(e) => setData('expires_at', e.target.value)} />
                </Field>
                <Field label="Maks. pinjaman bersamaan" required error={errors.max_loans}>
                    <Input type="number" min="1" max="20" value={data.max_loans} onChange={(e) => setData('max_loans', e.target.value)} />
                </Field>
                <Field label="Catatan" error={errors.notes} className="sm:col-span-2">
                    <Input value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                </Field>
            </form>
        </Modal>
    );
}
