import AppLayout from '../../Layouts/AppLayout';
import { Card, DataTable, EmptyState, PageHeader } from '../../Components/ui';
import ClinicTabs from './Partials/ClinicTabs';
import { Boxes } from 'lucide-react';

export default function ClinicPractitioners({ practitioners }) {
    const columns = [
        { key: 'name', label: 'Nama', render: (p) => p.name },
        { key: 'role_type', label: 'Peran', render: (p) => p.role_type },
        { key: 'specialization', label: 'Spesialisasi', render: (p) => p.specialization ?? '-' },
        { key: 'sip_number', label: 'SIP', render: (p) => p.sip_number ?? '-' },
        { key: 'partner_hospital_name', label: 'RS Mitra', render: (p) => p.partner_hospital_name ?? '-' },
    ];
    return (
        <AppLayout title="Dokter & RS Mitra">
            <PageHeader title="Dokter & RS Mitra" description="Daftar dokter mitra dan perawat UKS." />
            <ClinicTabs active="practitioners" />
            <ClinicTabs active="practitioners" />
            <ClinicTabs active="practitioners" />
            <Card className="overflow-hidden">
                <DataTable columns={columns} rows={practitioners} empty={<EmptyState icon={Boxes} title="Belum ada dokter" />} />
            </Card>
        </AppLayout>
    );
}
