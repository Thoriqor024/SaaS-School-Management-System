<?php

namespace Database\Seeders;

use App\Models\Icd10Code;
use Illuminate\Database\Seeder;

class Icd10Seeder extends Seeder
{
    public function run(): void
    {
        $codes = [
            ['code' => 'J00', 'name_id' => 'Nasofaringitis akut (Pilek / Common Cold)', 'name_en' => 'Acute nasopharyngitis'],
            ['code' => 'J02.9', 'name_id' => 'Faringitis akut (Radang Tenggorokan)', 'name_en' => 'Acute pharyngitis, unspecified'],
            ['code' => 'J03.9', 'name_id' => 'Tonsilitis akut (Amandel)', 'name_en' => 'Acute tonsillitis, unspecified'],
            ['code' => 'J06.9', 'name_id' => 'Infeksi saluran pernapasan atas akut (ISPA)', 'name_en' => 'Acute upper respiratory infection, unspecified'],
            ['code' => 'J11.1', 'name_id' => 'Influenza dengan manifestasi pernapasan lain', 'name_en' => 'Influenza with other respiratory manifestations'],
            ['code' => 'J20.9', 'name_id' => 'Bronkitis akut', 'name_en' => 'Acute bronchitis, unspecified'],
            ['code' => 'J30.4', 'name_id' => 'Rinitis alergi', 'name_en' => 'Allergic rhinitis, unspecified'],
            ['code' => 'J45.9', 'name_id' => 'Asma bronkial', 'name_en' => 'Asthma, unspecified'],
            ['code' => 'A01.0', 'name_id' => 'Demam tifoid (Tipes)', 'name_en' => 'Typhoid fever'],
            ['code' => 'A09', 'name_id' => 'Diare dan gastroenteritis (Muntaber)', 'name_en' => 'Infectious gastroenteritis and colitis, unspecified'],
            ['code' => 'K29.7', 'name_id' => 'Gastritis (Maag)', 'name_en' => 'Gastritis, unspecified'],
            ['code' => 'K30', 'name_id' => 'Dispepsia fungsional (Nyeri ulu hati)', 'name_en' => 'Functional dyspepsia'],
            ['code' => 'K35.8', 'name_id' => 'Apendisitis akut (Usus buntu - curiga rujuk)', 'name_en' => 'Other and unspecified acute appendicitis'],
            ['code' => 'K59.0', 'name_id' => 'Konstipasi (Sembelit)', 'name_en' => 'Constipation'],
            ['code' => 'K12.0', 'name_id' => 'Stomatitis aftosa berulang (Sariawan)', 'name_en' => 'Recurrent oral aphthae'],
            ['code' => 'K02.9', 'name_id' => 'Karies gigi (Sakit gigi)', 'name_en' => 'Dental caries, unspecified'],
            ['code' => 'B86', 'name_id' => 'Skabies (Gudik / Kudis)', 'name_en' => 'Scabies'],
            ['code' => 'B35.4', 'name_id' => 'Tinea korporis (Kurap badan)', 'name_en' => 'Tinea corporis'],
            ['code' => 'B35.6', 'name_id' => 'Tinea kruris (Jamur lipat paha)', 'name_en' => 'Tinea cruris'],
            ['code' => 'B36.0', 'name_id' => 'Pitiriasis versikolor (Panu)', 'name_en' => 'Pityriasis versicolor'],
            ['code' => 'L01.0', 'name_id' => 'Impetigo (Infeksi kulit bakteri)', 'name_en' => 'Impetigo'],
            ['code' => 'L02.9', 'name_id' => 'Abses kutaneus / Furunkel (Bisul)', 'name_en' => 'Cutaneous abscess, furuncle and carbuncle'],
            ['code' => 'L23.9', 'name_id' => 'Dermatitis kontak alergi', 'name_en' => 'Allergic contact dermatitis, unspecified'],
            ['code' => 'L30.9', 'name_id' => 'Dermatitis tidak spesifik (Eksim)', 'name_en' => 'Dermatitis, unspecified'],
            ['code' => 'L50.9', 'name_id' => 'Urtikaria (Biduran / Kaligata)', 'name_en' => 'Urticaria, unspecified'],
            ['code' => 'B00.9', 'name_id' => 'Infeksi virus herpes simpleks', 'name_en' => 'Herpesviral infection, unspecified'],
            ['code' => 'B01.9', 'name_id' => 'Varisela (Cacar air)', 'name_en' => 'Varicella without complication'],
            ['code' => 'B02.9', 'name_id' => 'Herpes zoster (Dompo)', 'name_en' => 'Zoster without complication'],
            ['code' => 'A90', 'name_id' => 'Demam dengue (DF)', 'name_en' => 'Dengue fever'],
            ['code' => 'A91', 'name_id' => 'Demam berdarah dengue (DBD)', 'name_en' => 'Dengue hemorrhagic fever'],
            ['code' => 'B26.9', 'name_id' => 'Parotitis epidemika (Gondongan)', 'name_en' => 'Mumps without complication'],
            ['code' => 'B05.9', 'name_id' => 'Morbili (Campak)', 'name_en' => 'Measles without complication'],
            ['code' => 'R50.9', 'name_id' => 'Febris / Demam tidak spesifik', 'name_en' => 'Fever, unspecified'],
            ['code' => 'H10.9', 'name_id' => 'Konjungtivitis akut (Sakit mata merah)', 'name_en' => 'Conjunctivitis, unspecified'],
            ['code' => 'H00.0', 'name_id' => 'Hordeolum (Bintitan)', 'name_en' => 'Hordeolum and other deep inflammation of eyelid'],
            ['code' => 'H60.9', 'name_id' => 'Otitis eksterna (Infeksi telinga luar)', 'name_en' => 'Otitis externa, unspecified'],
            ['code' => 'H66.9', 'name_id' => 'Otitis media supuratif (Congek / Infeksi telinga tengah)', 'name_en' => 'Otitis media, unspecified'],
            ['code' => 'R04.0', 'name_id' => 'Epistaksis (Mimisan)', 'name_en' => 'Epistaxis'],
            ['code' => 'R51', 'name_id' => 'Sefalgia (Sakit kepala)', 'name_en' => 'Headache'],
            ['code' => 'G43.9', 'name_id' => 'Migrain', 'name_en' => 'Migraine, unspecified'],
            ['code' => 'G44.2', 'name_id' => 'Tension-type headache (Sakit kepala tegang)', 'name_en' => 'Tension-type headache'],
            ['code' => 'M79.1', 'name_id' => 'Mialgia (Nyeri otot)', 'name_en' => 'Myalgia'],
            ['code' => 'M54.5', 'name_id' => 'Low back pain (Nyeri punggung bawah)', 'name_en' => 'Low back pain'],
            ['code' => 'N94.6', 'name_id' => 'Dismenore (Nyeri haid)', 'name_en' => 'Dysmenorrhea, unspecified'],
            ['code' => 'T14.0', 'name_id' => 'Luka lecet / memar superfisial (Vulnus ekskoriasi)', 'name_en' => 'Superficial injury of unspecified body region'],
            ['code' => 'T14.1', 'name_id' => 'Luka terbuka / robek (Vulnus laseratum)', 'name_en' => 'Open wound of unspecified body region'],
            ['code' => 'T14.3', 'name_id' => 'Keseleo / terkilir (Sprain & strain)', 'name_en' => 'Dislocation, sprain and strain of unspecified body region'],
            ['code' => 'T30.0', 'name_id' => 'Luka bakar ringan tidak spesifik', 'name_en' => 'Burn of unspecified body region, unspecified degree'],
            ['code' => 'R55', 'name_id' => 'Sinkop dan kolaps (Pingsan)', 'name_en' => 'Syncope and collapse'],
            ['code' => 'E86', 'name_id' => 'Deplesi volume cairan (Dehidrasi)', 'name_en' => 'Volume depletion'],
        ];

        foreach ($codes as $code) {
            Icd10Code::updateOrCreate(['code' => $code['code']], $code);
        }
    }
}
