import { Link } from '@inertiajs/react';
import { useCan } from '../../../lib/auth';

const TABS = [
    { key: 'visits', label: 'Kunjungan & SOAP', href: '/clinic/visits', permission: 'clinic.view' },
    { key: 'referrals', label: 'Rujukan & Pemeriksaan RS', href: '/clinic/referrals', permission: 'clinic.view' },
    { key: 'practitioners', label: 'Dokter & RS Mitra', href: '/clinic/practitioners', permission: 'clinic.manage' },
    { key: 'medicines', label: 'Stok Obat', href: '/clinic/medicines', permission: 'clinic.manage' },
];

export default function ClinicTabs({ active }) {
    const can = useCan();

    return (
        <div className="mb-4 flex flex-wrap gap-2 border-b border-slate-200 pb-2">
            {TABS.filter((tab) => can(tab.permission)).map((tab) => (
                <Link
                    key={tab.key}
                    href={tab.href}
                    className={`rounded-lg px-3 py-1.5 text-sm font-medium ${active === tab.key ? 'bg-brand-50 text-brand-700' : 'text-slate-600 hover:bg-slate-100'}`}
                >
                    {tab.label}
                </Link>
            ))}
        </div>
    );
}
