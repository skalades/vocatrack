<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class Smkn2GarutTeacherNipSyncSeeder extends Seeder
{
    public const SCHOOL_NPSN = '20209203';

    /**
     * Sinkronisasi NIP seluruh 155 guru & kepala sekolah SMKN 2 Garut secara idempoten dan aman untuk live server.
     *
     * Jaminan keamanan live server:
     * - TIDAK pernah menimpa password, role, email, plotting siswa, atau jabatan yang sudah berjalan.
     * - Mencocokkan guru yang sudah ada berdasarkan NIP atau nama ternormalisasi (bebas gelar/spasi) + alias email,
     *   lalu hanya memperbarui kolom `teachers.nip` (serta `school_settings.kepsek_nip`).
     * - Nilai NIP '-' otomatis dikonversi menjadi null.
     * - Guru dari daftar yang belum punya akun akan dibuatkan akun default (`password`) secara aman.
     *
     * Pemakaian:
     *   php artisan db:seed --class=Smkn2GarutTeacherNipSyncSeeder
     */
    public function run(): void
    {
        $school = School::where('npsn', self::SCHOOL_NPSN)->first();
        if (! $school) {
            $this->command?->warn('SMKN 2 Garut (NPSN 20209203) belum ditemukan. Seeder dilewati.');

            return;
        }

        $stats = [
            'updated_nip' => 0,
            'already_synced' => 0,
            'created_teacher' => 0,
            'without_nip' => 0,
        ];

        $defaultPasswordHash = Hash::make('password');

        DB::transaction(function () use ($school, $defaultPasswordHash, &$stats) {
            // Muat semua guru SMKN 2 Garut ke indeks memori untuk lookup cepat & bebas duplikat
            $existingUsers = User::where('school_id', $school->id)
                ->where('role', 'guru-pembimbing')
                ->with('teacher')
                ->get();

            $byEmail = [];
            $byNip = [];
            $byBaseName = [];
            $byCompactName = [];

            $indexUser = function (User $user) use (&$byEmail, &$byNip, &$byBaseName, &$byCompactName): void {
                $byEmail[Str::lower($user->email)] = $user;
                if ($user->teacher && ! empty($user->teacher->nip)) {
                    $byNip[(string) $user->teacher->nip] = $user;
                }
                [$baseKey, $compactKey] = self::normalizeNameKeys($user->name);
                if ($baseKey !== '') {
                    $byBaseName[$baseKey] ??= $user;
                }
                if ($compactKey !== '') {
                    $byCompactName[$compactKey] ??= $user;
                }
            };

            foreach ($existingUsers as $u) {
                $indexUser($u);
            }

            foreach ($this->roster() as $entry) {
                $nip = $entry['nip'];
                if ($nip === null) {
                    $stats['without_nip']++;
                }

                // Baris Kepala Sekolah: perbarui SchoolSetting kepsek_nip tanpa membuat record Teacher palsu
                if (! empty($entry['is_principal'])) {
                    if ($nip !== null) {
                        SchoolSetting::updateOrCreate(
                            ['school_id' => $school->id, 'key' => 'kepsek_nip'],
                            ['value' => $nip]
                        );
                    }
                    $stats['updated_nip']++;

                    continue;
                }

                $user = $this->findMatchedTeacherUser(
                    $entry,
                    $byNip,
                    $byEmail,
                    $byBaseName,
                    $byCompactName
                );

                if ($user) {
                    $teacher = $user->teacher ?: Teacher::firstOrCreate(
                        ['user_id' => $user->id],
                        ['nip' => $nip]
                    );

                    if ($nip !== null && $teacher->nip !== $nip) {
                        $teacher->update(['nip' => $nip]);
                        $stats['updated_nip']++;
                    } else {
                        $stats['already_synced']++;
                    }

                    $user->setRelation('teacher', $teacher);
                    $indexUser($user);

                    continue;
                }

                // Belum ada di DB -> buat akun guru baru tanpa mengganggu akun existing
                $email = $this->generateUniqueEmail($entry['name'], $entry['preferred_email'] ?? null, $byEmail);
                $user = User::create([
                    'school_id' => $school->id,
                    'name' => $entry['name'],
                    'email' => $email,
                    'password' => $defaultPasswordHash,
                    'role' => 'guru-pembimbing',
                    'is_active' => true,
                ]);

                Profile::firstOrCreate(
                    ['user_id' => $user->id],
                    [
                        'gender' => $entry['gender'] ?? self::inferGender($entry['nip'], $entry['name']),
                        'address' => 'Garut, Jawa Barat',
                    ]
                );

                $teacher = Teacher::firstOrCreate(
                    ['user_id' => $user->id],
                    ['nip' => $nip]
                );

                $user->setRelation('teacher', $teacher);
                $indexUser($user);
                $stats['created_teacher']++;
            }
        });

        $this->command?->info(
            "Smkn2GarutTeacherNipSyncSeeder selesai ({$school->name}): "
            ."{$stats['updated_nip']} NIP disinkronkan, "
            ."{$stats['already_synced']} sudah sesuai, "
            ."{$stats['created_teacher']} akun guru baru dibuat, "
            ."{$stats['without_nip']} non-ASN tanpa NIP."
        );
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, User>  $byNip
     * @param  array<string, User>  $byEmail
     * @param  array<string, User>  $byBaseName
     * @param  array<string, User>  $byCompactName
     */
    private function findMatchedTeacherUser(
        array $entry,
        array $byNip,
        array $byEmail,
        array $byBaseName,
        array $byCompactName
    ): ?User {
        if (! empty($entry['nip']) && isset($byNip[$entry['nip']])) {
            return $byNip[$entry['nip']];
        }

        foreach ($entry['email_aliases'] ?? [] as $aliasEmail) {
            $normalizedEmail = Str::lower($aliasEmail);
            if (isset($byEmail[$normalizedEmail])) {
                return $byEmail[$normalizedEmail];
            }
        }

        [$baseKey, $compactKey] = self::normalizeNameKeys($entry['name']);
        if ($baseKey !== '' && isset($byBaseName[$baseKey])) {
            return $byBaseName[$baseKey];
        }
        if ($compactKey !== '' && isset($byCompactName[$compactKey])) {
            return $byCompactName[$compactKey];
        }

        return null;
    }

    /**
     * Normalisasi nama guru tanpa gelar depan/belakang sehingga variasi penulisan tetap cocok.
     *
     * @return array{0: string, 1: string}
     */
    public static function normalizeNameKeys(string $fullName): array
    {
        $beforeComma = trim(explode(',', $fullName)[0]);
        $clean = Str::lower(str_replace(["\xc2\xa0", "\xa0"], ' ', $beforeComma));
        // Hapus gelar belakang yang tidak dipisah koma (misal: "Margo Susilo Widiarto. S.ST")
        $clean = preg_replace('/\.\s*(s\.?\s*st|s\.?\s*pd(\.?i)?|s\.?\s*t|m\.?\s*pd|m\.?\s*t|s\.?\s*e|s\.?\s*kom)\b.*$/i', '', $clean) ?? $clean;

        // Hapus gelar depan secara berulang ("Dra. Hj.", "Dr.", "Apt.", "Rd.", "H.", "Hj.")
        for ($i = 0; $i < 4; $i++) {
            $updated = preg_replace('/^(hj\.?|h\.?|drs\.?|dra\.?|ir\.?|dr\.?|apt\.?)\s+/i', '', trim($clean));
            if ($updated === null || $updated === $clean) {
                break;
            }
            $clean = $updated;
        }

        // Hapus inisial tunggal satu huruf di ujung jika ada perbedaan (e.g. "Hj. Aida Maryani S" / "H. Usman Taryat N")? Keep full cleaned words first
        $clean = str_replace(['.', "'", '`'], ['', "'", "'"], $clean);
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
        $compact = preg_replace('/[^a-z]/', '', $clean) ?? '';

        return [$clean, $compact];
    }

    private function generateUniqueEmail(string $name, ?string $preferredEmail, array $byEmail): string
    {
        $baseEmail = $preferredEmail;
        if (! $baseEmail) {
            [$baseKey] = self::normalizeNameKeys($name);
            $slug = Str::slug($baseKey, '.');
            $baseEmail = ($slug !== '' ? $slug : 'guru').'@smkn2garut.sch.id';
        }

        $candidate = Str::lower($baseEmail);
        if (! isset($byEmail[$candidate]) && ! User::where('email', $candidate)->exists()) {
            return $candidate;
        }

        [$local, $domain] = explode('@', $candidate, 2);
        $counter = 2;
        while (isset($byEmail["{$local}{$counter}@{$domain}"]) || User::where('email', "{$local}{$counter}@{$domain}")->exists()) {
            $counter++;
        }

        return "{$local}{$counter}@{$domain}";
    }

    private static function inferGender(?string $nip, string $name): string
    {
        if ($nip !== null && strlen($nip) >= 15) {
            $digit15 = substr($nip, 14, 1);
            if ($digit15 === '2') {
                return 'P';
            }
            if ($digit15 === '1') {
                return 'L';
            }
        }

        $lower = Str::lower($name);
        if (str_contains($lower, 'dra.') || str_contains($lower, 'hj.')) {
            return 'P';
        }

        return 'L';
    }

    /**
     * Daftar lengkap 155 PTK SMKN 2 Garut sesuai daftar hadir resmi 02 April 2026.
     *
     * @return array<int, array<string, mixed>>
     */
    private function roster(): array
    {
        return [
            ['nip' => '197010091997021002', 'name' => 'Nur Al Purkon, S.Pd., M.Si.', 'is_principal' => true, 'email_aliases' => ['kepsek@smkn2garut.sch.id']],
            ['nip' => '196707061998022003', 'name' => 'N. Dede Yuningsih, S.Pd.'],
            ['nip' => '197001041994122004', 'name' => 'Dra. Hj. Iceu Setiawati'],
            ['nip' => '196712121994122004', 'name' => 'Hj. Aida Maryani S, S.Pd., M.Pd.', 'email_aliases' => ['aida.maryani@smkn2garut.sch.id']],
            ['nip' => '196611281988031004', 'name' => 'Dadang Hidayat, S.Pd., M.Pd.'],
            ['nip' => '196901071995121003', 'name' => 'Kustiawan, S.Pd., MM.Pd.'],
            ['nip' => '197202131999031004', 'name' => 'Ahmad Yani, S.Pd., M.M.', 'email_aliases' => ['ahmad.yani@smkn2garut.sch.id']],
            ['nip' => '196708082007012012', 'name' => 'Dra. Hj. Atin Priatin Nur Haeni'],
            ['nip' => '196704281993032007', 'name' => 'Ema Rosilawati, S.Pd.', 'email_aliases' => ['ema.rosilawati.nasution@smkn2garut.sch.id', 'ema.rosilawati@smkn2garut.sch.id']],
            ['nip' => '196810102000031008', 'name' => 'H. Jajang Maskan, S.Pd., M.Pd.'],
            ['nip' => '197201182006042009', 'name' => 'Empong Saodah, S.Pd., MM'],
            ['nip' => '197203311999031003', 'name' => 'Isya Sapari, S.Pd., M.Pd.'],
            ['nip' => '197201212006041010', 'name' => 'Ujang Karman, S.Pd., M.Pd.'],
            ['nip' => '196711111995121002', 'name' => 'Sutanto, S.Pd., M.Pd.'],
            ['nip' => '197203232006041013', 'name' => 'H. Asep Hermawan, S.Pd., M.Pd.'],
            ['nip' => '197212202005012006', 'name' => 'Ella Rahmi Fatah, S.Pd., M.Pd.'],
            ['nip' => '197102131997022003', 'name' => 'Hj. Siti Hasanaty, S.Pd., M.Si.'],
            ['nip' => '197503142006042007', 'name' => 'Dedeh Kurniasih, S.Pd.', 'email_aliases' => ['dedeh.kurniasih@smkn2garut.sch.id']],
            ['nip' => '198007182006042008', 'name' => 'Esti Lukitasari, S.Pd.'],
            ['nip' => '197809092006042010', 'name' => 'Ai Dini Herdiani, S.Pd.'],
            ['nip' => '197405142007011009', 'name' => 'Dian Herdiana, S.Pd., M.Pd.'],
            ['nip' => '197504112007011004', 'name' => 'Zamzam, S.Pd., M.Pd., M.CE'],
            ['nip' => '197206032006041014', 'name' => 'Hilman Zaini, S.Pd., M.Pd., M.CE'],
            ['nip' => '197606192006042017', 'name' => 'Santi Susanti, S.Pd., M.Si.'],
            ['nip' => '197010141997022001', 'name' => 'Hj. Tia Setiawati, S.Ag.'],
            ['nip' => '197212311998021003', 'name' => 'H. Asep Rumiyatna, S.Pd., M.Pd.'],
            ['nip' => '197407212006042022', 'name' => 'Ella Sofia, S.Pd.'],
            ['nip' => '196908112007011007', 'name' => 'H. Usman Taryat N, S.Pd., M.M.'],
            ['nip' => '197002241998022002', 'name' => 'Ani Rushaidah, S.IP'],
            ['nip' => '196906232007011009', 'name' => 'Aris Budi Prasetyo, S.Pd.'],
            ['nip' => '197212292006042013', 'name' => 'Hj. Nanien Diani, M.Pd.', 'email_aliases' => ['nanien.diani@smkn2garut.sch.id']],
            ['nip' => '197202152006041012', 'name' => 'Ica Santana, S.Pd., M.M.'],
            ['nip' => '197705032007012009', 'name' => 'Eneng Syamsiyah, S.Pd., M.Pd.', 'email_aliases' => ['eneng.syamsiah@smkn2garut.sch.id', 'neng.syamsiah@smkn2garut.sch.id']],
            ['nip' => '197405052007011012', 'name' => 'Asep Suhendra, S.Pd., M.Pd.'],
            ['nip' => '197509062005011008', 'name' => 'Nando Susanto, S.Pd.'],
            ['nip' => '197112152006041009', 'name' => 'Anang Safari, S.Pd., M.Pd.'],
            ['nip' => '197010032000121003', 'name' => 'Dikdik Wildansyah, S.Pd., M.Pd.'],
            ['nip' => '197810042008011004', 'name' => 'Yandi Rusyandi, S.Pd., M.Pd.'],
            ['nip' => '198005102009022006', 'name' => 'Nurwita Daini Fatah, S.Pd.'],
            ['nip' => '197801042010011007', 'name' => 'Dede Rahmat, S.T., M.Pd.'],
            ['nip' => '198303042011011004', 'name' => 'Aap Solehudin, S.Pd.', 'email_aliases' => ['aap.solehudin@smkn2garut.sch.id']],
            ['nip' => '197512122009021002', 'name' => 'Rivan Zaelani, S.Pd.'],
            ['nip' => '197806272011012001', 'name' => 'Neni Setiani, S.Pd.', 'email_aliases' => ['neni.setiani@smkn2garut.sch.id']],
            ['nip' => '197807122009022001', 'name' => 'Lita Yulita Ningsih, S.Pd.'],
            ['nip' => '197712062010012004', 'name' => 'Ika Herawati, S.Pd.'],
            ['nip' => '198205312010011007', 'name' => 'Andri Riswanto, S.T., M.Pd.', 'email_aliases' => ['andri.riswanto@smkn2garut.sch.id']],
            ['nip' => '197607122014112001', 'name' => 'Epa Apipah, S.Pd.'],
            ['nip' => '197002132014091001', 'name' => 'Abdul Hakim, S.T., M.T.'],
            ['nip' => '196904272014112001', 'name' => 'Dra. Lilis Sriyantini, M.Si.'],
            ['nip' => '197604102014092002', 'name' => 'Dr. Enung Mulyati, M.Pd.', 'email_aliases' => ['enung.mulyati@smkn2garut.sch.id']],
            ['nip' => '198011182014112001', 'name' => 'Pani Indriyani, S.Pd.'],
            ['nip' => '198208182014092002', 'name' => 'Depi Gustianti, S.Pd.', 'email_aliases' => ['depi.gustianti@smkn2garut.sch.id']],
            ['nip' => '198511252014011001', 'name' => 'Denden Nurjaman, S.Pd.', 'email_aliases' => ['denden.nurjaman@smkn2garut.sch.id']],
            ['nip' => '198904182019031011', 'name' => 'Danang Kusumah, S.T.'],
            ['nip' => '199303292019032024', 'name' => 'Fitries Erinda Hapsari, S.S.T.'],
            ['nip' => '199605222019031007', 'name' => 'Robby Wildan Muharam, S.T.'],
            ['nip' => '198604142019032006', 'name' => 'Rini Anggraeni, S.Pd.I.'],
            ['nip' => '199304092020121014', 'name' => 'Adbel Yuki Edwar, S.T., M.T.'],
            ['nip' => '198408242014092002', 'name' => 'Awang Tati Hasiah, S.E.'],
            ['nip' => '196707122021212001', 'name' => 'Erna Yati, S.Pd.'],
            ['nip' => '197808172021212006', 'name' => 'Ina Marlina, S.Pd.'],
            ['nip' => '197907272021212003', 'name' => 'Irawaty Sulaeman, S.Psi.'],
            ['nip' => '197910012021212004', 'name' => 'Budiarti, S.Pd., M.E.'],
            ['nip' => '198001152021212001', 'name' => 'Asriresna, S.Pd.'],
            ['nip' => '198211012021211001', 'name' => 'Ahmad Solehudin, S.Pd.'],
            ['nip' => '197912062022212007', 'name' => 'Santi Widiastuti, S.Pd.'],
            ['nip' => '198205312022211005', 'name' => 'Anton Nugraha, S.T.'],
            ['nip' => '198209212022211006', 'name' => 'Ridwan Setiawan Darajat, S.Sos., M.I.Kom'],
            ['nip' => '198407232022212013', 'name' => 'Nia Rahmania, S.Kom.', 'email_aliases' => ['nia.rahmania@smkn2garut.sch.id']],
            ['nip' => '199106132022211005', 'name' => 'Rustandi, S.Pd.'],
            ['nip' => '199208212022211003', 'name' => 'Cahya Nugraha, S.T., M.T.'],
            ['nip' => '199302132022212017', 'name' => 'Nisa Dwi Nuranti, S.Pd.', 'email_aliases' => ['nisa.dwi.nuranti@smkn2garut.sch.id']],
            ['nip' => '199407212022211004', 'name' => 'M. Luthfi Nurkamal Abd, S.Tr.Sn'],
            ['nip' => '196708012022211003', 'name' => 'Agus Setiyarso, S.T.'],
            ['nip' => '197512222022211001', 'name' => 'Cecep Supriatna, S.T.'],
            ['nip' => '197701122022211008', 'name' => 'Margo Susilo Widiarto, S.ST.'],
            ['nip' => '197701012022211009', 'name' => 'Iman Abdul Fatah, S.ST.'],
            ['nip' => '198308012022212030', 'name' => 'Alin Rosalina, S.Pd.'],
            ['nip' => '198809012022211015', 'name' => 'Muana, S.Pd., Gr.'],
            ['nip' => '199202172022211015', 'name' => 'Rahman Dwi Saputro, S.Pd., Gr.'],
            ['nip' => '199204152022211007', 'name' => 'Deni Hidayat, S.Pd.'],
            ['nip' => '199301122022211005', 'name' => 'Ikbal Rindi Fauzi, S.Pd.'],
            ['nip' => '199302022022211014', 'name' => 'Henhen Suhendar, S.Pd.'],
            ['nip' => '199807212022212005', 'name' => 'Siti Asyifa Soraya Noordin, S.Pd.'],
            ['nip' => '198112302023211008', 'name' => 'Bhimo Rizki Wibisono, S.Kom.'],
            ['nip' => '198301202023212016', 'name' => 'Nita Sumiartini, S.Pd.'],
            ['nip' => '198405132023211002', 'name' => 'Rahmat, S.Pd.'],
            ['nip' => '198408082023212025', 'name' => 'Rina Widaningsih, S.Pd.', 'email_aliases' => ['rina.widaningsih@smkn2garut.sch.id']],
            ['nip' => '198602282023211011', 'name' => 'Taufiq Ismail, S.Tr.T.'],
            ['nip' => '199006162023212021', 'name' => 'Utami Kaniawati, S.Pd.'],
            ['nip' => '199511022023212016', 'name' => 'Erika Silviani, S.T.', 'email_aliases' => ['erika.silviani@smkn2garut.sch.id']],
            ['nip' => '198102122022212012', 'name' => 'Peti Pitriyani, S.Pd.'],
            ['nip' => '198202092022212021', 'name' => 'Sevi Sofiyanti, S.Kom.', 'email_aliases' => ['sevi.sofiyanti@smkn2garut.sch.id']],
            ['nip' => '198601202022211017', 'name' => 'Asep Nasrudin, S.T.', 'email_aliases' => ['asep.nasrudin@smkn2garut.sch.id']],
            ['nip' => '197102212024211001', 'name' => 'Asep Rosadi, S.T.', 'email_aliases' => ['asep.rosadi@smkn2garut.sch.id']],
            ['nip' => '198101062024212008', 'name' => 'Eutik Supiati, S.Si.'],
            ['nip' => '198107242024212005', 'name' => 'Sri Maladewi, S.T.'],
            ['nip' => '198507022024211006', 'name' => 'Erwin Sehabudin, S.Pd.'],
            ['nip' => '198604052024211013', 'name' => "Agus Su'Ban, S.Pd.I."],
            ['nip' => '198901152024212022', 'name' => 'Ulfah Rojiah, S.Pd.', 'email_aliases' => ['ulfah.rojiah@smkn2garut.sch.id']],
            ['nip' => '198911172024212031', 'name' => 'Dinna Ratna Aini, S.Si.'],
            ['nip' => '199206152024212033', 'name' => 'Mira Asmilawati, S.Pd.'],
            ['nip' => '199412282024212030', 'name' => 'Tiagita Tristiyanti, S.Pd.'],
            ['nip' => '199704092024211008', 'name' => 'Aziz Zulhakim, S.Pd.'],
            ['nip' => '198006052024212013', 'name' => 'Rista Rahadian, S.Pd.'],
            ['nip' => '198006272022211003', 'name' => 'Gin Gin Jeni Purnama, S.Pd.'],
            ['nip' => '197502152025212002', 'name' => 'Rina Sabariah, S.E.', 'email_aliases' => ['rina.sabariah@smkn2garut.sch.id']],
            ['nip' => '198410182025212003', 'name' => 'Lia Ratnasari, S.E.', 'email_aliases' => ['lia.ratnasari@smkn2garut.sch.id']],
            ['nip' => '198903062025211006', 'name' => 'Rusli Hamzah, S.Pd.I.', 'email_aliases' => ['rusli.hamzah@smkn2garut.sch.id']],
            ['nip' => '199110282025212012', 'name' => 'Rena Silvana, S.E.', 'email_aliases' => ['rena.silvana@smkn2garut.sch.id']],
            ['nip' => '199411062025212013', 'name' => 'Novy Nofyawati, S.Farm.'],
            ['nip' => '199509082025212006', 'name' => 'Aan Anggraeni, S.Pd.', 'email_aliases' => ['aan.anggraeni@smkn2garut.sch.id']],
            ['nip' => '199510032025211003', 'name' => 'Lukman Nurhakim, S.T.'],
            ['nip' => '199606162025212005', 'name' => 'Ana Nursyifa, S.I.Kom., M.I.Kom'],
            ['nip' => '198102122025212060', 'name' => 'Vera Indriani, S.Pd.'],
            ['nip' => '198510052025212122', 'name' => 'Apt. Wildani Inayati, S.Farm.'],
            ['nip' => '198603042025211126', 'name' => 'Mumu Munawar, S.Pd.I.'],
            ['nip' => '199006182025212129', 'name' => 'Garnita Rizky Amelia Suryana, S.Pd.', 'email_aliases' => ['garnita.rizky@smkn2garut.sch.id', 'garnita.rizky.amelia.suryana@smkn2garut.sch.id']],
            ['nip' => '199009172025211129', 'name' => 'Zafar Sidiq, S.Pd.', 'email_aliases' => ['zafar.sidiq@smkn2garut.sch.id']],
            ['nip' => '199012212025212095', 'name' => 'Desy Damayanty, S.Pd.'],
            ['nip' => '199305302025212100', 'name' => 'Yuli Aulia Rosydiani, S.Pd.I.'],
            ['nip' => '199310162025212118', 'name' => 'Gati Intan Tamara, S.Pd.'],
            ['nip' => '199402122025211138', 'name' => 'Herdi Pebryana Putra, S.T', 'email_aliases' => ['guru@smkn2garut.sch.id', 'herdi.pebryana.putra@smkn2garut.sch.id']],
            ['nip' => '199412182025212137', 'name' => 'Evie Kurniasih, S.Pd.'],
            ['nip' => '199504142025211160', 'name' => 'Ali Aji Santoso, S.Pd.'],
            ['nip' => '199507112025211118', 'name' => 'Indra Lesmana, S.Pd.'],
            ['nip' => '199510142025212143', 'name' => 'Yayu Sri Oktaviani, S.Pd.', 'email_aliases' => ['yayu.sri.oktaviani@smkn2garut.sch.id']],
            ['nip' => '199602252025212100', 'name' => 'Siti Budiarti, S.H.', 'email_aliases' => ['siti.budiarti@smkn2garut.sch.id']],
            ['nip' => '199606262025212216', 'name' => 'Temi Tri Rizki, S.Kep.'],
            ['nip' => '199608262025212107', 'name' => 'Apt. Risma Agustina, S.Farm.'],
            ['nip' => '199612152025212118', 'name' => 'Tiras Saraswati, S.T.'],
            ['nip' => '199701282025211078', 'name' => 'Hidayat Rohmatulloh, S.Pd.'],
            ['nip' => '199703162025212115', 'name' => 'Ila Lailatul Fajriyah, M.Psi., Psikolog'],
            ['nip' => '199704252025211106', 'name' => 'Kharisma Aprilia Pungkirozzeta Triputra W, S.T.', 'email_aliases' => ['kharisma.aprilia@smkn2garut.sch.id']],
            ['nip' => '199706122025212123', 'name' => 'Nisa Nurfitriani, S.T.'],
            ['nip' => '199707122025212126', 'name' => 'Sri Rahayu Ningsih, S.Pd.'],
            ['nip' => '199708012025212115', 'name' => 'Chandra Maulidya, S.Pd.'],
            ['nip' => '199709232025211094', 'name' => 'Firman Setiawan, S.Pd.'],
            ['nip' => '199805262025212107', 'name' => 'Ridlah Ilahi, S.Pd.'],
            ['nip' => '199809192025212109', 'name' => 'Siti Ratna Sari, S.Psi.'],
            ['nip' => '199811192025212065', 'name' => 'Rima Nurul Fajriyati, S.Pd.', 'email_aliases' => ['rima.nurul@smkn2garut.sch.id']],
            ['nip' => '199812182025212093', 'name' => 'Della Amelia Putri, S.Pd.'],
            ['nip' => '199901052025212092', 'name' => 'Rd. Aurelia Surya Ramadhanty, S.T.', 'gender' => 'P'],
            ['nip' => '199909032025212099', 'name' => 'Citra Islamiati Sartika, S.Pd.'],
            // Non-ASN / Tanpa NIP (-)
            ['nip' => null, 'name' => 'Mustofa, M.Pd.', 'gender' => 'L', 'email_aliases' => ['mustofa@smkn2garut.sch.id']],
            ['nip' => null, 'name' => 'Fauziah Albasith, S.Pd.', 'gender' => 'P'],
            ['nip' => null, 'name' => 'Anggara Agung Budiman, S.Pd.', 'gender' => 'L', 'email_aliases' => ['anggara.agung.budiman@smkn2garut.sch.id']],
            ['nip' => null, 'name' => 'Fadilah Rahmat, S.Pd.', 'gender' => 'L'],
            ['nip' => null, 'name' => 'Mega Lestari, S.E.', 'gender' => 'P'],
            ['nip' => null, 'name' => 'Suci Putri Nur, S.Pd.', 'gender' => 'P', 'email_aliases' => ['suci.putri@smkn2garut.sch.id']],
            ['nip' => null, 'name' => 'Zulfa Fadzlu Hudiya, S.Pd.', 'gender' => 'P'],
            ['nip' => null, 'name' => 'Hari Muhammad Fazri, S.Pd.', 'gender' => 'L'],
            ['nip' => null, 'name' => 'Hulaima Husnul Himmah, S.Farm.', 'gender' => 'P'],
            ['nip' => null, 'name' => 'Dita Julia Sagita, S.Pd.', 'gender' => 'P', 'email_aliases' => ['dita.julia@smkn2garut.sch.id']],
            ['nip' => null, 'name' => 'Aulia Nur Rahman', 'gender' => 'P'],
        ];
    }
}
