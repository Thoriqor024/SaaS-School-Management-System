import { Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import AppLayout from '../../Layouts/AppLayout';
import { PageHeader } from '../../Components/ui';

export default function Label({ title, subtitle, lines, code, barcode, qr, backUrl, backLabel }) {
    return (
        <AppLayout title="Cetak label">
            <PageHeader title="Label barcode & QR" description="Cetak di lembar stiker atau pindai kode di halaman pencarian.">
                <Link href={backUrl} className="btn-secondary no-print">
                    <ArrowLeft className="h-4 w-4" /> {backLabel}
                </Link>
                <button type="button" onClick={() => window.print()} className="btn-primary no-print">
                    <Printer className="h-4 w-4" /> Cetak
                </button>
            </PageHeader>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,22rem)_1fr]">
                <div className="card bg-white p-5 text-center print:border-0 print:shadow-none">
                    <p className="text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-400">SiswaHub</p>
                    <p className="mt-1 truncate text-sm font-bold text-slate-900">{title}</p>
                    <p className="truncate text-[11px] text-slate-500">{subtitle}</p>

                    <div className="mt-4 flex justify-center [&>svg]:h-auto [&>svg]:max-w-full" dangerouslySetInnerHTML={{ __html: barcode }} />

                    <p className="mt-1 font-mono text-[11px] tracking-wider text-slate-700">{code}</p>

                    {lines.length > 0 && (
                        <p className="mt-2 text-[10px] leading-relaxed text-slate-500">{lines.join(' · ')}</p>
                    )}

                    <div className="mt-4 flex items-center justify-center gap-3 border-t border-dashed border-slate-200 pt-4">
                        <div className="h-[110px] w-[110px] shrink-0 [&>svg]:h-full [&>svg]:w-full" dangerouslySetInnerHTML={{ __html: qr }} />
                        <p className="max-w-[8rem] text-left text-[10px] leading-relaxed text-slate-500">
                            Pindai dengan pemindai perpustakaan atau aset, atau ketik kodenya di halaman pencarian.
                        </p>
                    </div>
                </div>

                <div className="card p-5 text-sm text-slate-600 no-print">
                    <h2 className="text-sm font-semibold text-slate-900">Cara memakai label ini</h2>
                    <ul className="mt-3 space-y-2 text-xs leading-relaxed">
                        <li>• Barcode Code 128 dan QR sama-sama memuat <span className="font-mono text-slate-800">{code}</span>, jadi semua pemindai USB bisa dipakai.</li>
                        <li>• Buka <Link href="/library/scan" className="font-medium text-brand-700 underline">Pindai &amp; cari</Link> dan pindai ke kotak pencarian untuk langsung menuju ke catatan.</li>
                        <li>• Kode yang sama bisa dicari dari daftar {backLabel.toLowerCase()}.</li>
                        <li>• Cetak memakai dialog browser; pilih “Simpan sebagai PDF” untuk salinan digital.</li>
                    </ul>
                </div>
            </div>
        </AppLayout>
    );
}
