# VokaTrack License Server (aaPanel Edition)

Layanan verifikasi lisensi super ringan (**PHP 8.2 + SQLite + OpenSSL**, tanpa Composer) untuk dipasang di VPS pribadi Anda yang memakai **aaPanel**.

---

## 1. Pemasangan di VPS Pribadi Anda (aaPanel)

1. Upload isi folder `services/license-server/` ke VPS Anda, misal `/www/wwwroot/license.domainanda.com`.
2. Di aaPanel → **Website → Add Site**:
   - Domain: `license.domainanda.com`
   - Document Root: `/www/wwwroot/license.domainanda.com`
   - PHP Version: `PHP-8.2` (atau `8.3`)
3. Masuk ke pengaturan situs tersebut:
   - **Site directory → Running directory**: ubah ke `/public` (agar `.env` dan `storage/` tidak pernah dapat diakses dari browser).
   - **URL Rewrite**: tambahkan aturan Nginx berikut:
     ```nginx
     location / {
         try_files $uri $uri/ /index.php?$query_string;
     }
     ```
   - **SSL**: aktifkan **Let's Encrypt** + **Force HTTPS**.
4. Salin `.env.example` menjadi `.env` lalu ganti `ADMIN_PASSWORD` dengan password kuat.
5. Buka terminal di `/www/wwwroot/license.domainanda.com`, lalu buat pasangan kunci kriptografi:
   ```bash
   php cli.php keygen
   ```
   Perintah ini akan membuat `storage/private.pem` (tetap di VPS Anda!) dan menampilkan **Public Key Base64** untuk dipasang di VokaTrack server sekolah.
6. Buka `https://license.domainanda.com/admin` di browser untuk menerbitkan lisensi sekolah pertama Anda (atau lewat CLI `php cli.php create "SMKN 1 Contoh" "20201234" "2027-06-30"`).

---

## 2. Aktivasi di Server Sekolah (aaPanel)

1. Pada `.env` VokaTrack di server sekolah, isi konfigurasi berikut:
   ```env
   INSTANCE_LICENSE_ENABLED=true
   INSTANCE_LICENSE_KEY=VKT-XXXX-XXXX-XXXX
   INSTANCE_LICENSE_SERVER_URL=https://license.domainanda.com
   INSTANCE_LICENSE_PUBLIC_KEY=<TEMPEL_PUBLIC_KEY_BASE64_DARI_VPS_ANDA>
   INSTANCE_LICENSE_GRACE_DAYS=7
   INSTANCE_LICENSE_WARNING_DAYS=7
   INSTANCE_LICENSE_BIND_DOMAIN=true
   INSTANCE_LICENSE_SUPPORT_CONTACT="WhatsApp 08xx-xxxx-xxxx"
   ```
2. Jalankan aktivasi pertama di terminal server sekolah:
   ```bash
   php artisan license:activate
   ```
   Server sekolah akan otomatis terikat (*fingerprint* + *domain*) ke License Server Anda dan menyimpan token lokal di `storage/app/license.lic`.
3. Pastikan Cron Job Laravel Scheduler aktif di aaPanel (**Cron → Shell Script**, tiap 1 menit):
   ```bash
   cd /www/wwwroot/domain-sekolah.sch.id && php artisan schedule:run >> /dev/null 2>&1
   ```
   VokaTrack otomatis menyinkronkan lisensi harian tiap pukul `01:15` WIB tanpa mengganggu jam operasional.

---

## 3. Penguatan Anti-Bypass (Menghadapi Akses Root Tim Sekolah)

Karena tim sekolah juga memiliki akses `root` di VPS sekolah, lakukan langkah berikut sebelum rilis produksi:

1. **Hapus folder `.git`** di server sekolah dan pastikan `APP_DEBUG=false`.
2. **Aktifkan ionCube Loader di aaPanel sekolah**:
   - Buka **App Store → PHP 8.2 → Settings → Install Extensions → `ionCube`**.
3. **Kunci konstanta internal sebelum encode**:
   - Di `app/Services/InstanceLicenseService.php`, ubah `FORCE_ENFORCE = true;` dan tempelkan Public Key Base64 Anda ke `EMBEDDED_PUBLIC_KEY`.
   - Encode berkas berikut menggunakan **ionCube Encoder**:
     - `app/Services/InstanceLicenseService.php`
     - `app/Http/Middleware/EnsureValidInstanceLicense.php`
     - (Opsional) 1–2 service inti seperti generator sertifikat/PDF.
   - Upload berkas hasil encode tersebut ke server sekolah. Dengan begitu, meskipun seseorang mengubah `.env` menjadi `INSTANCE_LICENSE_ENABLED=false`, proteksi tetap aktif.
