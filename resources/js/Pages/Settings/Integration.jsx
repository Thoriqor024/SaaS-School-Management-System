import { Plug, KeyRound, Braces, ShieldCheck, Copy, Check } from 'lucide-react';
import { useState } from 'react';
import AppLayout from '../../Layouts/AppLayout';
import { Alert, Badge, Card, CardHeader, PageHeader } from '../../Components/ui';

export default function Integration({ baseUrl, apiKeyConfigured, endpoints, sampleStudent, sampleEmployee }) {
    const [copied, setCopied] = useState(false);

    const curl = `curl -H "X-API-Key: $INTEGRATION_API_KEY" \\\n  ${baseUrl}/api/v1/students?per_page=25`;

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(curl);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    return (
        <AppLayout title="Integrasi">
            <PageHeader
                title="Kesiapan integrasi"
                description="Platform ini memiliki data identitas inti. Modul keuangan dan asrama tetap di sistem lama dan terintegrasi lewat API ini."
            >
                <Badge tone={apiKeyConfigured ? 'emerald' : 'amber'}>
                    {apiKeyConfigured ? 'Kunci API terpasang' : 'Kunci API belum diatur'}
                </Badge>
            </PageHeader>

            {!apiKeyConfigured && (
                <div className="mb-4">
                    <Alert tone="amber">
                        Atur <span className="font-mono font-semibold">INTEGRATION_API_KEY</span> di environment server (jangan pernah di
                        repositori) untuk mengaktifkan endpoint di bawah. Sebelum itu, endpoint menjawab dengan HTTP 503.
                    </Alert>
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Endpoint API" description={`Base URL: ${baseUrl}/api/v1 · catatan siswa dan pegawai mendukung baca dan tulis`} />
                    <ul className="divide-y divide-slate-100">
                        {endpoints.map((endpoint) => (
                            <li key={endpoint.path} className="flex flex-col gap-1 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                                <div className="flex min-w-0 items-start gap-2.5">
                                    <span
                                        className={`mt-0.5 shrink-0 rounded px-1.5 py-0.5 text-[10px] font-bold ${
                                            endpoint.method === 'GET' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'
                                        }`}
                                    >
                                        {endpoint.method}
                                    </span>
                                    <span className="truncate font-mono text-xs text-slate-700">{endpoint.path}</span>
                                </div>
                                <span className="pl-10 text-[11px] text-slate-500 sm:max-w-[16rem] sm:pl-0 sm:text-right">
                                    {endpoint.description}
                                </span>
                            </li>
                        ))}
                    </ul>
                </Card>

                <div className="space-y-4">
                    <Card>
                        <CardHeader title="Autentikasi" />
                        <div className="space-y-3 px-4 py-4 text-sm sm:px-5">
                            <p className="flex items-center gap-2 text-slate-700">
                                <KeyRound className="h-4 w-4 text-slate-400" /> Header <span className="font-mono text-xs">X-API-Key</span>
                            </p>
                            <p className="text-xs text-slate-500">
                                Permintaan divalidasi dengan perbandingan waktu konstan. Rotasi kunci di pengelola rahasia Anda lalu
                                deploy ulang.
                            </p>
                            <p className="flex items-start gap-2 text-xs text-slate-500">
                                <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                                <span>Siswa dan pegawai menerima buat, perbarui, dan hapus. Endpoint aset, transportasi, perpustakaan, klinik, dan
                                    kafetaria hanya-baca untuk rekonsiliasi.</span>
                            </p>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader title="Contoh permintaan" />
                        <div className="px-4 py-4 sm:px-5">
                            <pre className="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] leading-relaxed text-slate-100">
{curl}
                            </pre>
                            <button type="button" onClick={copy} className="btn-secondary btn-sm mt-2">
                                {copied ? <Check className="h-3.5 w-3.5" /> : <Copy className="h-3.5 w-3.5" />}
                                {copied ? 'Tersalin' : 'Salin perintah'}
                            </button>
                        </div>
                    </Card>
                </div>
            </div>

            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader
                        title="Kontrak pemetaan siswa"
                        description="Primary key UUID stabil antar cabang dan aman disimpan di tabel sistem lama."
                    />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        <pre className="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] leading-relaxed text-slate-100">
{JSON.stringify(sampleStudent ?? { message: 'Jalankan seed database untuk melihat contoh siswa.' }, null, 2)}
                        </pre>
                        <p className="flex items-start gap-2 text-xs text-slate-500">
                            <Braces className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            Simpan <span className="font-mono">students.id</span> sebagai foreign key Anda. NISN unik bila ada;
                            ID numerik lama dapat disimpan di kolom <span className="font-mono">external_id</span> nanti tanpa
                            mengubah kontrak ini.
                        </p>
                    </div>
                </Card>

                <Card>
                    <CardHeader title="Kontrak pemetaan pegawai" description="Guru, staf, dan pegawai umum memakai satu tabel dengan pembeda tipe." />
                    <div className="space-y-3 px-4 py-4 sm:px-5">
                        <pre className="overflow-x-auto rounded-xl bg-slate-900 p-3 text-[11px] leading-relaxed text-slate-100">
{JSON.stringify(sampleEmployee ?? { message: 'Jalankan seed database untuk melihat contoh pegawai.' }, null, 2)}
                        </pre>
                        <p className="flex items-start gap-2 text-xs text-slate-500">
                            <Plug className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                            Nomor pegawai unik per grup. Gunakan <span className="font-mono">type</span> untuk membedakan
                            guru dari staf administrasi dan pegawai umum.
                        </p>
                    </div>
                </Card>
            </div>

            <Card className="mt-4">
                <CardHeader title="Batas kepemilikan data" description="Yang ada di sini dan yang tetap di sistem lama." />
                <div className="grid gap-4 px-4 py-4 sm:grid-cols-2 sm:px-5">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-emerald-600">Dimiliki platform ini</p>
                        <ul className="mt-2 space-y-1.5 text-sm text-slate-600">
                            <li>• Data induk siswa dan wali</li>
                            <li>• Catatan guru, staf, dan pegawai umum</li>
                            <li>• Operasional aset, transportasi, perpustakaan, klinik, kafetaria</li>
                            <li>• Akun masuk dan akses berbasis peran</li>
                        </ul>
                    </div>
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">Disediakan sistem lama</p>
                        <ul className="mt-2 space-y-1.5 text-sm text-slate-600">
                            <li>• Penagihan biaya, invoice, dan pembayaran</li>
                            <li>• Jurnal akuntansi dan penggajian</li>
                            <li>• Alokasi kamar asrama</li>
                            <li>• Semua pelaporan keuangan</li>
                        </ul>
                    </div>
                </div>
            </Card>
        </AppLayout>
    );
}
