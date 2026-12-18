import AppLayout from '../../Layouts/AppLayout';
import { Card, DataTable, EmptyState, PageHeader } from '../../Components/ui';
import ClinicTabs from './Partials/ClinicTabs';
import { Boxes } from 'lucide-react';

export default function ClinicFacilities({ facilities }) {
    const columns = [
        { key: 'name', label: 'Nama', render: (f) => f.name },
        { key: 'facility_code', label: 'Kode', render: (f) => f.facility_code ?? '-' },
        { key: 'address', label: 'Alamat', render: (f) => f.address },
        { key: 'phone', label: 'Telepon', render: (f) => f.phone ?? '-' },
        { key: 'is_mou_partner', label: 'MoU', render: (f) => (f.is_mou_partner ? 'Ya' : 'Tidak') },
    ];
    return (
        <AppLayout title="RS Mitra">
            <PageHeader title="RS Mitra" description="Fasilitas rujukan." />
            <ClinicTabs active="practitioners" />
            <ClinicTabs active="facilities" />
            <Card className="overflow-hidden">
                <DataTable columns={columns} rows={facilities} empty={<EmptyState icon={Boxes} title="Belum ada fasilitas" />} />
            </Card>
        </AppLayout>
    );
}
