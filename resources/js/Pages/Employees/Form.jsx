import { Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Loader2, Save } from 'lucide-react';
import { useMemo, useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, CardHeader, Checkbox, Field, Input, PageHeader, PhotoField, Select, Textarea } from '../../Components/ui';
import { enumLabel } from '../../lib/format';
import { compressImage } from '../../lib/image';

const toDate = (value) => (value ? String(value).slice(0, 10) : '');

export default function EmployeeForm({ employee, schools, branches, types, employmentStatuses }) {
    const isEdit = Boolean(employee);
    const [preview, setPreview] = useState(employee?.photo_url ?? null);

    const { data, setData, post, transform, processing, errors, progress } = useForm({
        school_id: employee?.school_id ?? schools[0]?.id ?? '',
        branch_id: employee?.branch_id ?? '',
        employee_number: employee?.employee_number ?? `EMP-${String(Date.now()).slice(-4)}`,
        full_name: employee?.full_name ?? '',
        nickname: employee?.nickname ?? '',
        gender: employee?.gender ?? 'male',
        birth_place: employee?.birth_place ?? '',
        birth_date: toDate(employee?.birth_date),
        religion: employee?.religion ?? '',
        marital_status: employee?.marital_status ?? 'single',
        blood_type: employee?.blood_type ?? '',
        type: employee?.type ?? 'teacher',
        position: employee?.position ?? '',
        department: employee?.department ?? '',
        employment_status: employee?.employment_status ?? 'permanent',
        join_date: toDate(employee?.join_date),
        end_date: toDate(employee?.end_date),
        education_level: employee?.education_level ?? '',
        major: employee?.major ?? '',
        email: employee?.email ?? '',
        phone: employee?.phone ?? '',
        address: employee?.address ?? '',
        notes: employee?.notes ?? '',
        is_active: employee?.is_active ?? true,
        photo: null,
        remove_photo: false,
    });

    const visibleBranches = useMemo(() => branches.filter((branch) => branch.school_id === data.school_id), [branches, data.school_id]);

    const submit = (event) => {
        event.preventDefault();
        if (isEdit) {
            // PHP ignores fields and files in a multipart PUT body, so update with
            // POST and let Laravel spoof the method.
            transform((values) => ({ ...values, _method: 'put' }));
            post(`/employees/${employee.id}`);
        } else {
            post('/employees');
        }
    };

    return (
        <AppLayout title={isEdit ? 'Ubah pegawai' : 'Tambah pegawai'}>
            <PageHeader
                title={isEdit ? `Ubah ${employee.full_name}` : 'Tambah pegawai'}
                description="Guru, staf, dan pegawai umum memakai data induk ini dengan pembeda jenis."
            >
                <Link href={isEdit ? `/employees/${employee.id}` : '/employees'} className="btn-secondary">
                    <ArrowLeft className="h-4 w-4" /> Kembali
                </Link>
            </PageHeader>

            <form onSubmit={submit} className="space-y-4">
                <Card>
                    <CardHeader title="Identitas" description="Data pribadi dan identitas untuk arsip kepegawaian." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Nama lengkap" required error={errors.full_name} className="sm:col-span-2">
                            <Input value={data.full_name} onChange={(e) => setData('full_name', e.target.value)} required />
                        </Field>
                        <Field label="Nomor pegawai" required error={errors.employee_number}>
                            <Input value={data.employee_number} onChange={(e) => setData('employee_number', e.target.value)} required />
                        </Field>
                        <Field label="Nama panggilan" error={errors.nickname}>
                            <Input value={data.nickname} onChange={(e) => setData('nickname', e.target.value)} />
                        </Field>
                        <Field label="Jenis kelamin" required error={errors.gender}>
                            <Select value={data.gender} onChange={(e) => setData('gender', e.target.value)}>
                                <option value="male">Laki-laki</option>
                                <option value="female">Perempuan</option>
                            </Select>
                        </Field>
                        <Field label="Tempat lahir" error={errors.birth_place}>
                            <Input value={data.birth_place} onChange={(e) => setData('birth_place', e.target.value)} />
                        </Field>
                        <Field label="Tanggal lahir" error={errors.birth_date}>
                            <Input type="date" value={data.birth_date} onChange={(e) => setData('birth_date', e.target.value)} />
                        </Field>
                        <Field label="Agama" error={errors.religion}>
                            <Input value={data.religion} onChange={(e) => setData('religion', e.target.value)} />
                        </Field>
                        <Field label="Status pernikahan" error={errors.marital_status}>
                            <Select value={data.marital_status} onChange={(e) => setData('marital_status', e.target.value)}>
                                <option value="single">Belum menikah</option>
                                <option value="married">Menikah</option>
                                <option value="divorced">Cerai</option>
                            </Select>
                        </Field>
                        <Field label="Golongan darah" error={errors.blood_type}>
                            <Select value={data.blood_type} onChange={(e) => setData('blood_type', e.target.value)}>
                                <option value="">Tidak diketahui</option>
                                {['A', 'B', 'AB', 'O'].map((type) => (
                                    <option key={type} value={type}>{type}</option>
                                ))}
                            </Select>
                        </Field>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Kepegawaian" description="Peran, penempatan, dan informasi kontrak." />
                    <div className="grid gap-4 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-3">
                        <Field label="Sekolah" required error={errors.school_id}>
                            <Select
                                value={data.school_id}
                                onChange={(e) => setData((values) => ({ ...values, school_id: e.target.value, branch_id: '' }))}
                            >
                                <option value="">Pilih sekolah</option>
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
                        <Field label="Jenis pegawai" required error={errors.type}>
                            <Select value={data.type} onChange={(e) => setData('type', e.target.value)}>
                                {types.map((type) => (
                                    <option key={type} value={type}>{enumLabel(type)}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Jabatan" error={errors.position}>
                            <Input value={data.position} onChange={(e) => setData('position', e.target.value)} placeholder="mis. Guru Matematika" />
                        </Field>
                        <Field label="Unit kerja" error={errors.department}>
                            <Input value={data.department} onChange={(e) => setData('department', e.target.value)} />
                        </Field>
                        <Field label="Status kepegawaian" required error={errors.employment_status}>
                            <Select value={data.employment_status} onChange={(e) => setData('employment_status', e.target.value)}>
                                {employmentStatuses.map((status) => (
                                    <option key={status} value={status}>{enumLabel(status)}</option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Tanggal bergabung" error={errors.join_date}>
                            <Input type="date" value={data.join_date} onChange={(e) => setData('join_date', e.target.value)} />
                        </Field>
                        <Field label="Tanggal berakhir" error={errors.end_date} hint="Kosongkan untuk pegawai aktif.">
                            <Input type="date" value={data.end_date} onChange={(e) => setData('end_date', e.target.value)} />
                        </Field>
                        <Field label="Pendidikan terakhir" error={errors.education_level}>
                            <Input value={data.education_level} onChange={(e) => setData('education_level', e.target.value)} placeholder="S1 / S2 / D3" />
                        </Field>
                        <Field label="Jurusan" error={errors.major}>
                            <Input value={data.major} onChange={(e) => setData('major', e.target.value)} />
                        </Field>
                        <Field label="Email" error={errors.email}>
                            <Input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        </Field>
                        <Field label="Telepon" error={errors.phone}>
                            <Input value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        </Field>
                        <Field label="Alamat" error={errors.address} className="sm:col-span-2 lg:col-span-3">
                            <Textarea rows={2} value={data.address} onChange={(e) => setData('address', e.target.value)} />
                        </Field>
                        <Field label="Catatan" error={errors.notes} className="sm:col-span-2 lg:col-span-3">
                            <Textarea rows={2} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                        </Field>
                        <div className="sm:col-span-2 lg:col-span-3">
                            <Checkbox
                                label="Pegawai aktif"
                                description="Pegawai nonaktif tetap memiliki data, tetapi tidak bisa menerima penugasan baru."
                                checked={data.is_active}
                                onChange={(e) => setData('is_active', e.target.checked)}
                            />
                        </div>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Foto" description="JPG, PNG, atau WebP maksimal 2 MB. Foto besar diperkecil sebelum diunggah. Dipakai di profil dan daftar pegawai." />
                    <PhotoField
                        preview={preview}
                        initials={data.full_name ? data.full_name.slice(0, 2).toUpperCase() : 'EM'}
                        currentUrl={employee?.photo_url}
                        error={errors.photo}
                        progress={progress}
                        removePhoto={data.remove_photo}
                        onFile={async (file) => {
                            const prepared = file ? await compressImage(file) : null;
                            setData((values) => ({ ...values, photo: prepared, remove_photo: false }));
                            if (prepared) setPreview(URL.createObjectURL(prepared));
                        }}
                        onToggleRemove={(checked) => {
                            setData('remove_photo', checked);
                            if (checked) setPreview(null);
                        }}
                    />
                </Card>

                <div className="flex items-center justify-end gap-2">
                    <Link href="/employees" className="btn-secondary">Batal</Link>
                    <button type="submit" disabled={processing} className="btn-primary">
                        {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
                        {isEdit ? 'Simpan perubahan' : 'Buat pegawai'}
                    </button>
                </div>
            </form>
        </AppLayout>
    );
}
