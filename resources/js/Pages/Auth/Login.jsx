import { Head, useForm } from '@inertiajs/react';
import {
    ArrowRight,
    Boxes,
    Bus,
    GraduationCap,
    HeartPulse,
    Library,
    Loader2,
    LockKeyhole,
    Mail,
    UtensilsCrossed,
} from 'lucide-react';
import { useState } from 'react';

const MODULES = [
    { icon: GraduationCap, label: 'Basis data siswa & pegawai terpusat' },
    { icon: Boxes, label: 'Aset di semua cabang' },
    { icon: Bus, label: 'Manajemen armada' },
    { icon: Library, label: 'Sirkulasi perpustakaan' },
    { icon: HeartPulse, label: 'Kunjungan klinik & obat' },
    { icon: UtensilsCrossed, label: 'Menu & catatan makan' },
];

export default function Login() {
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        password: '',
        remember: true,
    });

    const [showPassword, setShowPassword] = useState(false);

    const submit = (event) => {
        event.preventDefault();
        post('/login', {
            onFinish: () => reset('password'),
        });
    };

    return (
        <>
            <Head title="Masuk" />
            <div className="flex min-h-screen bg-slate-50">
                <div className="relative hidden w-1/2 flex-col justify-between overflow-hidden bg-gradient-to-br from-brand-700 via-brand-800 to-slate-950 p-10 text-white lg:flex xl:p-14">
                    <div className="absolute -right-24 -top-24 h-72 w-72 rounded-full bg-white/10 blur-2xl" />
                    <div className="absolute -bottom-32 -left-20 h-80 w-80 rounded-full bg-brand-400/20 blur-3xl" />

                    <div className="relative">
                        <div className="flex items-center gap-3">
                            <span className="flex h-11 w-11 items-center justify-center rounded-2xl bg-white/15 backdrop-blur">
                                <GraduationCap className="h-6 w-6" />
                            </span>
                            <div>
                                <p className="text-lg font-bold tracking-tight">SiswaHub</p>
                                <p className="text-xs text-brand-100">Platform manajemen multi-sekolah</p>
                            </div>
                        </div>

                        <h1 className="mt-14 max-w-md text-4xl font-bold leading-tight tracking-tight">
                            Satu sumber data yang rapi untuk setiap sekolah dan cabang.
                        </h1>
                        <p className="mt-4 max-w-md text-sm leading-relaxed text-brand-100">
                            Pusatkan data siswa, guru, dan pegawai, lalu jalankan modul operasional yang belum
                            dicakup sistem lama Anda.
                        </p>

                        <ul className="mt-10 grid max-w-md grid-cols-1 gap-3 text-sm text-brand-50 sm:grid-cols-2">
                            {MODULES.map(({ icon: Icon, label }) => (
                                <li key={label} className="flex items-center gap-2.5">
                                    <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-white/10">
                                        <Icon className="h-3.5 w-3.5" />
                                    </span>
                                    <span className="text-[13px] leading-tight">{label}</span>
                                </li>
                            ))}
                        </ul>
                    </div>

                    <p className="relative text-xs text-brand-200">
                        Data berbasis UUID · API hanya-baca untuk integrasi keuangan &amp; asrama
                    </p>
                </div>

                <div className="flex w-full flex-col justify-center px-5 py-10 sm:px-10 lg:w-1/2 xl:px-20">
                    <div className="mx-auto w-full max-w-md">
                        <div className="mb-8 flex items-center gap-3 lg:hidden">
                            <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-brand-600 text-white">
                                <GraduationCap className="h-5 w-5" />
                            </span>
                            <div>
                                <p className="text-base font-bold tracking-tight text-slate-900">SiswaHub</p>
                                <p className="text-xs text-slate-500">Basis data inti sekolah</p>
                            </div>
                        </div>

                        <h2 className="text-2xl font-bold tracking-tight text-slate-900">Selamat datang kembali</h2>
                        <p className="mt-1.5 text-sm text-slate-500">Masuk untuk mengelola sekolah dan cabang Anda.</p>

                        <form onSubmit={submit} className="mt-8 space-y-4">
                            <div>
                                <label htmlFor="email" className="label">Alamat email</label>
                                <div className="relative">
                                    <Mail className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="email"
                                        type="email"
                                        autoComplete="username"
                                        value={data.email}
                                        onChange={(event) => setData('email', event.target.value)}
                                        className="input pl-9"
                                        placeholder="you@school.sch.id"
                                        required
                                    />
                                </div>
                                {errors.email && <p className="mt-1 text-xs font-medium text-rose-600">{errors.email}</p>}
                            </div>

                            <div>
                                <label htmlFor="password" className="label">Kata sandi</label>
                                <div className="relative">
                                    <LockKeyhole className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                    <input
                                        id="password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        value={data.password}
                                        onChange={(event) => setData('password', event.target.value)}
                                        className="input pl-9 pr-16"
                                        placeholder="••••••••"
                                        required
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((shown) => !shown)}
                                        className="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg px-2 py-1 text-[11px] font-semibold text-slate-500 hover:bg-slate-100"
                                    >
                                        {showPassword ? 'Sembunyikan' : 'Tampilkan'}
                                    </button>
                                </div>
                                {errors.password && <p className="mt-1 text-xs font-medium text-rose-600">{errors.password}</p>}
                            </div>

                            <label className="flex items-center gap-2 text-sm text-slate-600">
                                <input
                                    type="checkbox"
                                    checked={data.remember}
                                    onChange={(event) => setData('remember', event.target.checked)}
                                    className="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500"
                                />
                                Tetap masuk di perangkat ini
                            </label>

                            <button type="submit" disabled={processing} className="btn-primary w-full py-2.5">
                                {processing ? <Loader2 className="h-4 w-4 animate-spin" /> : null}
                                Masuk
                                {!processing && <ArrowRight className="h-4 w-4" />}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </>
    );
}
