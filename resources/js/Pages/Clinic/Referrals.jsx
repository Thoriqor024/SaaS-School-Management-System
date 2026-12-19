import AppLayout from '../../Layouts/AppLayout';
import ClinicTabs from './Partials/ClinicTabs';
import { Card, DataTable, EmptyState, PageHeader, Pagination, Badge } from '../../Components/ui';
import { Boxes } from 'lucide-react';
import { enumLabel } from '../../lib/format';

export default function ClinicReferrals({ referrals, filters, statuses, canManage }) {
    const columns = [
        { key: 'referral_number', label: 'Nomor', render: (r) => r.referral_number },
        { key: 'patient', label: 'Pasien', render: (r) => r.visit?.student?.full_name ?? r.visit?.employee?.full_name ?? '-' },
        { key: 'facility', label: 'RS Mitra', render: (r) => r.facility?.name ?? '-' },
        { key: 'status', label: 'Status', render: (r) => <Badge>{enumLabel(r.status)}</Badge> },
        { key: 'actions', label: 'Aksi', render: (r) => (
            <a href={'/clinic/referrals/'+r.id} className="btn-secondary h-8 text-xs">Detail</a>
        ) },
    ];
    return (
        <AppLayout title="Rujukan RS">
            <PageHeader title="Rujukan & Pemeriksaan RS" description="Daftar surat perintah pemeriksaan." />
            <ClinicTabs active="referrals" />
            <Card className="overflow-hidden">
                <DataTable columns={columns} rows={referrals.data} empty={<EmptyState icon={Boxes} title="Belum ada rujukan" />} />
                <Pagination paginator={referrals} />
            </Card>
        </AppLayout>
    );
}
