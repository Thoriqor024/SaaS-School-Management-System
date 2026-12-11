import { router, useForm } from '@inertiajs/react';
import { Loader2, Settings as SettingsIcon } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Card, Field, Input, PageHeader, Textarea } from '../../Components/ui';

export default function System({ settings }) {
    const { data, setData, put, processing, errors } = useForm({
        system_name: settings.system_name ?? '',
        academic_year: settings.academic_year ?? '',
        employee_types: settings.employee_types ?? '',
        seo_title: settings.seo_title ?? '',
        seo_description: settings.seo_description ?? '',
        seo_keywords: settings.seo_keywords ?? '',
        logo: null,
        favicon: null,
    });

    const submit = (event) => {
        event.preventDefault();
        const formData = new FormData();
        Object.entries(data).forEach(([key, value]) => {
            if (value !== null && value !== undefined) formData.append(key, value);
        });
        router.put('/settings/system', formData, { forceFormData: true, onSuccess: () => {} });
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
                    <Field label="Tipe pegawai (pisahkan dengan koma)" error={errors.employee_types}>
                        <Input value={data.employee_types} onChange={(e) => setData('employee_types', e.target.value)} />
                    </Field>
                    <Field label="Logo" error={errors.logo}>
                        <Input type="file" accept="image/*" onChange={(e) => setData('logo', e.target.files?.[0] ?? null)} />
                        {settings.logo_url && <img src={settings.logo_url} alt="Logo" className="mt-2 h-12" />}
                    </Field>
                    <Field label="Favicon" error={errors.favicon}>
                        <Input type="file" accept=".ico,.png,.svg" onChange={(e) => setData('favicon', e.target.files?.[0] ?? null)} />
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
                    <div className="flex justify-end">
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
