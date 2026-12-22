# VokaTrack — Sistem Manajemen PKL / Prakerin SMK Multi-Tenant

**VokaTrack** adalah platform manajemen Praktik Kerja Lapangan (PKL / Prakerin) SMK berbasis **Laravel 12**, **PHP 8.2+**, **MySQL 8.0**, **Redis**, **Tailwind CSS v4 (Vite)**, dan **Laravel Reverb**. Sistem dirancang dengan arsitektur *Single Database Scoped Multi-Tenancy* (`school_id`), antarmuka *mobile-first* PWA untuk siswa, portal pemantauan orang tua, serta layanan pendamping (*sidecar*) untuk WhatsApp Gateway, Face Recognition AI, dan On-Premise License Server.

---

## Arsitektur & Multi-Tenancy

- **Isolasi Tenant**: Model operasional memakai trait [`BelongsToSchool`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/app/Traits/BelongsToSchool.php) dengan global scope [`SchoolScope`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/app/Scopes/SchoolScope.php) dan middleware `IdentifyTenant` untuk mengisolasi data antar sekolah.
- **Layanan Terpusat**: Logika bisnis dipisahkan ke service layer di `app/Services/` (presensi, geofencing, jadwal & shift fleksibel, jurnal berjenjang, kalibrasi wajah AI, analitik kepatuhan, chat sesi tiket, sertifikat QR, backup terenkripsi, dan notifikasi multi-channel).
- **Tema Sekolah Dinamis**: [`SchoolThemeService`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/app/Services/SchoolThemeService.php) & [`config/themes.php`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/config/themes.php) mendukung palet `forest` (bawaan) dan `royal-gold` berbasis CSS custom properties di [`resources/css/themes.css`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/resources/css/themes.css).
- **Real-time & Push**: Laravel Reverb (`config/reverb.php`, default bind `127.0.0.1`) untuk pembaruan pesan/sesi dan Web Push (VAPID) untuk notifikasi PWA.

---

## Peran Pengguna (*Roles & Contexts*)

| Peran / Konteks | Prefix Rute | Tanggung Jawab Utama |
|---|---|---|
| `super-admin` | `/super-admin/*` | Manajemen tenant sekolah, paket & invoice SaaS, health check, backup/restore, WhatsApp gateway |
| `admin-sekolah` | `/admin-sekolah/*` | Master data akademik & DU/DI, plotting PKL, jadwal & grup kerja, kalibrasi wajah AI, analitik kepatuhan, sertifikat, tema |
| `kepala-sekolah` | `/kepala-sekolah/*` | Dashboard eksekutif sekolah, rekap & ekspor PKL, peta sebaran |
| `guru-pembimbing` | `/guru/*` | Monitoring kehadiran & geofence siswa binaan, review izin/sakit & jurnal tingkat 2, supervisi lapangan, SOS, nilai sekolah |
| `is-kajur` (Kajur / Kaprog) | `/kajur/*` | Analitik kepatuhan, plotting, jurnal, dan kompetensi yang terisolasi ketat pada jurusan yang dipimpin |
| `is-walikelas` (Wali Kelas) | `/wali-kelas/*` | Pemantauan kehadiran, jurnal, kendala, nilai, dan tautan orang tua khusus rombel ampuannya |
| `pembimbing-dudi` | `/dudi/*` | Validasi kehadiran & shift di industri, approval dinas luar/WFH, review jurnal tingkat 1, nilai teknis DU/DI |
| `siswa` | `/siswa/*` | PWA *mobile-first*: check-in/out kamera + GPS + verifikasi wajah, jurnal harian, permohonan izin/dinas, chat sesi, SOS, sertifikat |
| Publik | `/verify/cert/{uuid}`, `/pantau/{token}` | Verifikasi keaslian e-sertifikat QR dan portal pantau orang tua berbasis token |

---

## Layanan Pendamping (*Sidecars & License Server*)

1. **WhatsApp Gateway (`services/whatsapp-gateway/`)**
   - Node.js + Express + `whatsapp-web.js` (Chromium headless `LocalAuth`).
   - Endpoint terproteksi `Authorization: Bearer <API_KEY>` (`crypto.timingSafeEqual` SHA-256) dan rate limiter 60 req/menit per IP: `POST /send-message`, `GET /status`, `GET /qr-data`, `POST /logout`.
   - Dashboard lokal `GET /` tidak mengekspos info sesi/QR sebelum admin memasukkan `API_KEY`.
   - Lihat panduan lengkap di [`services/whatsapp-gateway/README.md`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/services/whatsapp-gateway/README.md).

2. **Face Recognition Sidecar (`services/face-recognition/`)**
   - Python FastAPI + InsightFace (`buffalo_l` ONNX) + OpenCV (`app.py`).
   - Menyediakan `/health`, `/extract`, dan `/verify` dengan autentikasi `X-Internal-Token`, validasi `FACE_ALLOWED_STORAGE_ROOT`, pembatasan resolusi/ukuran gambar, dan `INFERENCE_SEMAPHORE` untuk keamanan konkurensi ONNX.
   - Setup otomatis dengan [`services/face-recognition/setup.sh`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/services/face-recognition/setup.sh) (otomatis menghasilkan `FACE_INTERNAL_TOKEN` acak 32-byte hex).

3. **On-Premise License Server (`license-server-aapanel/`)**
   - Aplikasi mandiri PHP 8.2 + SQLite + OpenSSL ECDSA P-256 (tanpa Composer) untuk verifikasi lisensi instansi on-premise (`POST /api/v1/license/verify`, panel `/admin`, dan [`cli.php`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/license-server-aapanel/cli.php)).
   - Lihat panduan pemasangan di [`license-server-aapanel/README.md`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/license-server-aapanel/README.md).

---

## Setup Lokal

1. **Instalasi dependensi PHP & Node**:
   ```bash
   composer install
   npm ci --no-fund
   ```
2. **Konfigurasi environment**:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Sesuaikan koneksi MySQL/SQLite, Redis, serta konfigurasi opsional di [`.env.production.example`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/.env.production.example) untuk referensi produksi.
3. **Migrasi & build aset frontend**:
   ```bash
   php artisan migrate
   npm run build
   ```
4. **Jalankan mode pengembangan**:
   ```bash
   composer dev
   ```
   *(Menjalankan server HTTP, queue listener, Reverb WebSocket, Pail log, dan Vite dev server secara bersamaan.)*

---

## Pengujian & Verifikasi Kualitas

- **Suite tes Laravel**:
  ```bash
  php artisan test
  ```
- **Format kode PHP (Laravel Pint)**:
  ```bash
  ./vendor/bin/pint --test
  ```
- **Audit dependensi**:
  ```bash
  composer audit --no-interaction
  npm audit --omit=dev --audit-level=high
  ```
- **Verifikasi sintaks sidecar & license server**:
  ```bash
  node --check services/whatsapp-gateway/index.js
  python3 -m py_compile services/face-recognition/app.py
  find license-server-aapanel -name '*.php' -print0 | xargs -0 -n1 php -l
  ```

---

## Deployment Produksi

- **Zero-Downtime Release + Auto-Rollback (Direkomendasikan)**:
  Gunakan [`scripts/deploy-release.sh`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/scripts/deploy-release.sh):
  ```bash
  scripts/deploy-release.sh deploy
  scripts/deploy-release.sh rollback
  scripts/deploy-release.sh list
  ```
  Mendukung verifikasi kepemilikan `deploy.env` (`uid 0`), symlink state bersama sidecar (`auth_info_wwebjs`, `.env`, `.venv`), backup pra-deploy, reload PHP-FPM via allowlist `PHP_FPM_SERVICE`, serta rollback otomatis bila `HEALTHCHECK_URL` gagal.
- **In-Place Deploy (Legacy)**:
  [`deploy.sh`](file:///c:/Users/skala/OneDrive/Documents/project/pkl/deploy.sh) menjalankan mode pemeliharaan, `npm ci`, backup & migrasi, cache optimasi, dan menjaga izin ketat `storage/app/backups` (`700`/`600`).
