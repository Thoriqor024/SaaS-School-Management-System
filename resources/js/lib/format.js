export const cx = (...classes) => classes.filter(Boolean).join(' ');

export function formatDate(value) {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function formatDateTime(value) {
    if (!value) return '—';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    return date.toLocaleString('en-GB', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export function formatCurrency(value) {
    const number = Number(value ?? 0);
    if (!Number.isFinite(number)) return 'Rp 0';
    return `Rp ${number.toLocaleString('id-ID', { maximumFractionDigits: 0 })}`;
}

export function formatNumber(value) {
    const number = Number(value ?? 0);
    return Number.isFinite(number) ? number.toLocaleString('en-GB') : '0';
}

export function titleCase(value) {
    if (!value) return '—';
    return String(value)
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (character) => character.toUpperCase());
}

const ENUM_LABELS = {
    active: 'Aktif',
    inactive: 'Nonaktif',
    graduated: 'Lulus',
    transferred: 'Pindah',
    good: 'Baik',
    minor_damage: 'Rusak ringan',
    major_damage: 'Rusak berat',
    broken: 'Rusak',
    in_use: 'Digunakan',
    in_storage: 'Disimpan',
    maintenance: 'Perawatan',
    retired: 'Dihentikan',
    borrowed: 'Dipinjam',
    returned: 'Dikembalikan',
    overdue: 'Terlambat',
    lost: 'Hilang',
    picked_up: 'Dijemput',
    dropped_off: 'Diantar',
    absent: 'Alpa',
    late: 'Terlambat',
    returned_to_class: 'Kembali ke kelas',
    sent_home: 'Dipulangkan',
    referred_to_hospital: 'Dirujuk ke RS',
    observation: 'Observasi',
    suspended: 'Ditangguhkan',
    expired: 'Kedaluwarsa',
    permanent: 'Tetap',
    contract: 'Kontrak',
    part_time: 'Paruh waktu',
    intern: 'Magang',
    teacher: 'Guru',
    staff: 'Staf',
    general: 'Umum',
    present: 'Hadir',
    remote: 'Daring',
    sick: 'Sakit',
    leave: 'Izin',
    holiday: 'Libur',
    baru: 'Baru',
    approval: 'Disetujui',
    ditindaklanjuti: 'Ditindaklanjuti',
    darurat: 'Darurat',
    segera: 'Segera',
    biasa: 'Biasa',
    male: 'Laki-laki',
    female: 'Perempuan',
    father: 'Ayah',
    mother: 'Ibu',
    guardian: 'Wali',
    single: 'Belum menikah',
    married: 'Menikah',
    divorced: 'Cerai',
    main: 'Pusat',
    campus: 'Kampus',
    wing: 'Sayap',
    annex: 'Cabang pembantu',
    fixed: 'Aset tetap',
    consumable: 'Habis pakai',
    bus: 'Bus',
    minibus: 'Minibus',
    van: 'Van',
    car: 'Mobil',
    minor: 'Ringan',
    severe: 'Berat',
    dry_goods: 'Bahan kering',
    fresh: 'Segar',
    beverage: 'Minuman',
    utensil: 'Peralatan',
    other: 'Lainnya',
    breakfast: 'Sarapan',
    lunch: 'Makan siang',
    snack: 'Camilan',
    dinner: 'Makan malam',
    side: 'Pendamping',
    fruit: 'Buah',
    drink: 'Minuman',
    dessert: 'Hidangan penutup',
    approved: 'Disetujui',
    student: 'Siswa',
    employee: 'Pegawai',
    damaged: 'Rusak',
    analgesic: 'Pereda nyeri',
    antibiotic: 'Antibiotik',
    antihistamine: 'Antihistamin',
    vitamin: 'Vitamin',
    first_aid: 'Pertolongan pertama',
    pending_departure: 'Menunggu berangkat',
    at_hospital: 'Di RS',
    completed_returned: 'Selesai kembali',
    preventive: 'Preventif',
    corrective: 'Korektif',
    inspection: 'Inspeksi',
};

const LANGUAGE_LABELS = { Indonesian: 'Indonesia', English: 'Inggris', Arabic: 'Arab', Mandarin: 'Mandarin', Other: 'Lainnya' };

export function languageLabel(value) {
    return LANGUAGE_LABELS[value] ?? value ?? '—';
}

export function enumLabel(value) {
    if (!value) return '—';
    return ENUM_LABELS[String(value)] ?? titleCase(value);
}

export function statusTone(value) {
    const key = String(value ?? '').toLowerCase();

    if (['active', 'good', 'returned', 'in_use', 'picked_up', 'dropped_off', 'published', 'available', 'permanent'].includes(key)) {
        return 'emerald';
    }
    if (['maintenance', 'observation', 'minor_damage', 'suspended', 'late', 'contract', 'part_time', 'in_storage'].includes(key)) {
        return 'amber';
    }
    if (['broken', 'major_damage', 'retired', 'overdue', 'absent', 'inactive', 'referred_to_hospital', 'expired', 'lost', 'intern'].includes(key)) {
        return 'rose';
    }
    if (['borrowed', 'observation'].includes(key)) return 'sky';

    return 'slate';
}

export function todayISO() {
    const now = new Date();
    const offset = now.getTimezoneOffset();
    return new Date(now.getTime() - offset * 60 * 1000).toISOString().slice(0, 10);
}

export function nowLocalInput() {
    const now = new Date();
    const offset = now.getTimezoneOffset();
    return new Date(now.getTime() - offset * 60 * 1000).toISOString().slice(0, 16);
}

export function initials(name) {
    if (!name) return '?';
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');
}
