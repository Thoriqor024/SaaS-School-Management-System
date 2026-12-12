import { useForm } from '@inertiajs/react';
import { Loader2 } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, Field, Input, PageHeader, Textarea } from '../../Components/ui';
import { compressImage } from '../../lib/image';

export default function System({ settings }) {
    const { data, setData, post, processing, errors, reset, recentlySuccessful } = useForm({
        system_name: settings.system_name ?? '',
        academic_year: settings.academic_year ?? '',
        work_start_time: settings.work_start_time ?? '08:00',
        work_end_time: settings.work_end_time ?? '16:00',
        employee_types: settings.employee_types ?? '',
        seo_title: settings.seo_title ?? '',
        seo_description: settings.seo_description ?? '',
        seo_keywords: settings.seo_keywords ?? '',
        logo: null,
        favicon: null,
    });

    // Bump the key after a save so the file inputs clear their chosen file.
    const [fileKey, setFileKey] = useState(0);

    const submit = (event) => {
        event.preventDefault();
        // Send a POST with FormData. PHP ignores fields and files on a PUT body.
        post('/settings/system', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                reset('logo', 'favicon');
                setFileKey((key) => key + 1);
            },
        });
    };

    return (
        <AppLayout title="Pengaturan sistem">
            <PageHeader title="Pengaturan sistem" description="Nama sistem, tahun ajaran, tipe pegawai, logo, favicon, dan SEO." />
            <Card className="max-w-3xl p-5">
                <form onSubmit={submit} className="space-y-4">
                    <Field label="Nama sistem" required error={errors.system_name}>
                        <Input value={data.system_name} onChange={(e) => setData('system_name', e.target.value)} required />
                    </Field>
                    <Field label="Tahun ajaran" error={errors.academic_year}>
                        <Input value={data.academic_year} onChange={(e) => setData('academic_year', e.target.value)} placeholder="2026/2027" />
                    </Field>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Jam masuk kerja" error={errors.work_start_time} hint="Dipakai untuk menghitung keterlambatan presensi.">
                            <Input type="time" value={data.work_start_time} onChange={(e) => setData('work_start_time', e.target.value)} />
                        </Field>
                        <Field label="Jam pulang kerja" error={errors.work_end_time}>
                            <Input type="time" value={data.work_end_time} onChange={(e) => setData('work_end_time', e.target.value)} />
                        </Field>
                    </div>
                    <Field label="Tipe pegawai (pisahkan dengan koma)" error={errors.employee_types}>
                        <Input value={data.employee_types} onChange={(e) => setData('employee_types', e.target.value)} />
                    </Field>
                    <Field label="Logo" error={errors.logo} hint="JPG, PNG, WEBP, SVG, atau GIF. Maksimal 2 MB. Gambar besar diperkecil otomatis.">
                        <Input
                            key={`logo-${fileKey}`}
                            type="file"
                            accept="image/*"
                            onChange={async (e) => setData('logo', await compressImage(e.target.files?.[0] ?? null))}
                        />
                        {settings.logo_url && <img src={settings.logo_url} alt="Logo" className="mt-2 h-12" />}
                    </Field>
                    <Field label="Favicon" error={errors.favicon} hint="ICO, PNG, JPG, WEBP, atau SVG. Maksimal 1 MB.">
                        <Input
                            key={`favicon-${fileKey}`}
                            type="file"
                            accept=".ico,.png,.jpg,.jpeg,.webp,.svg"
                            onChange={(e) => setData('favicon', e.target.files?.[0] ?? null)}
                        />
                        {settings.favicon_url && <img src={settings.favicon_url} alt="Favicon" className="mt-2 h-8" />}
                    </Field>
                    <Field label="Judul SEO" error={errors.seo_title}>
                        <Input value={data.seo_title} onChange={(e) => setData('seo_title', e.target.value)} />
                    </Field>
                    <Field label="Deskripsi SEO" error={errors.seo_description}>
                        <Textarea value={data.seo_description} onChange={(e) => setData('seo_description', e.target.value)} />
                    </Field>
                    <Field label="Kata kunci SEO" error={errors.seo_keywords}>
                        <Input value={data.seo_keywords} onChange={(e) => setData('seo_keywords', e.target.value)} />
                    </Field>
                    <div className="flex items-center justify-end gap-3">
                        {recentlySuccessful && <p className="text-xs text-emerald-600">Tersimpan.</p>}
                        <button type="submit" disabled={processing} className="btn-primary">
                            {processing && <Loader2 className="h-4 w-4 animate-spin" />}
                            Simpan
                        </button>
                    </div>
                </form>
            </Card>
        </AppLayout>
    );
}
