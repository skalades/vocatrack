# Dokumen Perencanaan Pengembangan
## Fitur Face Recognition (Verifikasi Wajah Presensi Siswa) — VokaTrack

| Atribut | Nilai |
|---|---|
| **Aplikasi** | VokaTrack (`pkl`) |
| **Status Dokumen** | Draft Perencanaan (Siap Review Sebelum Implementasi) |
| **Target Infrastruktur** | VPS Live: 40 GB RAM, 4 Core CPU, 1 TB SSD (Local Storage via `SecureFileService`) |
| **Arsitektur Inti** | Laravel 12 (Multi-Tenant) + Sidecar Python FastAPI (ONNX Runtime / InsightFace) |
| **Prinsip Desain** | Scalable, Modular, Maintainable, Konsisten UI, Zero-Downtime Rollout |

---

## 1. Latar Belakang & Tujuan

Aplikasi VokaTrack saat ini sudah berjalan lancar di live server dengan verifikasi lokasi (geofencing & anti-fake GPS) serta dokumentasi foto selfie presensi (`checkin_photo_path` dan `checkout_photo_path`) yang tersimpan di penyimpanan lokal privat melalui `App\Services\SecureFileService`.

Upgrade ini bertujuan menambahkan **verifikasi pengenalan wajah (1:1 Face Verification)** dengan memanfaatkan aset foto presensi historis yang sudah terkumpul di database live server, sehingga:
1. Sistem mampu memverifikasi bahwa wajah yang melakukan check-in/check-out adalah benar siswa pemilik akun tersebut.
2. Tidak membebani siswa untuk mendaftar ulang dari nol (memanfaatkan riwayat foto dari hari pertama sampai hari ini).
3. Tidak mengganggu operasional sekolah yang sudah berjalan mulus melalui mekanisme kontrol 2 lapis dan *Soft Flagging*.

---

## 2. Keputusan Desain (Hasil Diskusi)

| Aspek | Keputusan | Penjelasan |
|---|---|---|
| **Metode Pengenalan** | *Pre-trained Face Embedding* (1:1 Verification) | Bukan *training* klasifikasi per nama siswa. Foto diubah menjadi vektor fitur (*embedding*) lalu dicocokkan ke profil siswa pemilik akun. *Scalable* untuk multi-tenant dan siswa baru. |
| **Kebijakan Penegakan** | **Soft Flagging (Default)** + **Configurable per Sekolah** | Default: presensi tetap masuk agar tidak menghambat operasional, namun muncul badge peringatan merah (misal `[FLAG] Wajah Tidak Cocok - 38%`) lengkap dengan foto perbandingan. Sekolah juga dapat memilih **OFF**, **Soft Mode**, atau **Strict Mode**. |
| **Kontrol Fitur** | **2 Lapis (SuperAdmin → Admin Sekolah)** | SuperAdmin mengaktifkan hak akses per sekolah (`feature_face_recognition`) + *global kill-switch*. Admin Sekolah menentukan apakah fitur diterapkan di sekolahnya serta memilih modenya. |
| **Kurasi & Analisis Foto** | **Hanya oleh Admin Sekolah** | Halaman khusus analisis dari hari pertama sampai hari ini, kurasi sampel anomali, dan tombol hitung ulang berada di panel Admin Sekolah. |
| **Cakupan Fase 1** | **Face Matching** (tanpa Anti-Spoofing dulu) | Fase 1 fokus pada akurasi pencocokan wajah & kalibrasi data historis. *Liveness / Anti-Spoofing* masuk ke Fase 2. |

---

## 3. Arsitektur Tingkat Tinggi

### 3.1 Alur Kontrol 2 Lapis (Multi-Tenant Gating)

Mengikuti pola existing di `App\Models\School::isFeatureEnabled()`, `SuperAdmin\TenantController`, `PlatformSetting`, dan `AdminSekolah\SettingController`:

```mermaid
flowchart TD
    A["Global Switch (PlatformSetting)<br/>face_recognition_global_enabled"] -->|OFF| Z["Face Verification Tidak Dijalankan<br/>(Presensi Normal)"]
    A -->|ON| B["Entitlement Sekolah (School Setting)<br/>feature_face_recognition oleh SuperAdmin"]
    B -->|OFF| Z
    B -->|ON| C["Kebijakan Admin Sekolah<br/>face_recognition_mode"]
    C -->|off| Z
    C -->|soft| D["Soft Mode:<br/>Presensi tetap masuk + Flag & Skor di Monitoring"]
    C -->|strict| E["Strict Mode:<br/>Tolak presensi jika skor di bawah threshold"]
```

### 3.2 Pemisahan Sidecar AI (`services/face-recognition/`)

Mengikuti pola sidecar `services/whatsapp-gateway/` yang sudah ada di repositori:
- **Teknologi:** Python + FastAPI + ONNX Runtime + InsightFace (`buffalo_s` atau `buffalo_l`).
- **Binding:** Hanya mendengarkan di `127.0.0.1:8001` (tidak terekspos ke publik) dengan header autentikasi `X-Internal-Token`.
- **Estimasi Resource pada Server Live (40 GB RAM / 4 Core / 1 TB SSD):**
  - Konsumsi RAM: ± 1.0 – 1.5 GB (dengan 2 worker).
  - Waktu inferensi CPU: ± 150 – 300 ms per foto verifikasi.
  - Akses file historis: langsung membaca dari disk SSD lokal (`storage/app/private` / fallback `storage/app/public`).

### 3.3 Arsitektur 2-Level Embedding (Agar Hitung Ulang Cepat & Anti-Drift)

Agar fitur **"Hitung Ulang Semua Sampel"** tetap super cepat meski foto presensi siswa sudah menumpuk ratusan:

```mermaid
flowchart LR
    F["Foto Presensi<br/>(JPG/PNG/WEBP di SSD)"] -->|"Ekstraksi AI 1x saja"| S["student_face_samples<br/>(embedding vektor, quality_score, face_count)"]
    S -->|"Filter Outlier + Top-K"| C["student_face_profiles<br/>(centroid_embedding, consistency_score, status)"]
    N["Foto Absen Hari Ini"] -->|"Ekstrak embedding"| V["Bandingkan 1:1 dengan Centroid"]
    V -->|"Lolos Confidence Tinggi + Kualitas Bagus"| S
```

1. **Level 1 (`student_face_samples`):** Ekstraksi gambar mentah oleh model AI hanya dilakukan **1 kali per foto**. Hasil vektor (*embedding*) dan skor kualitas disimpan di DB.
2. **Level 2 (`student_face_profiles`):** Proses *"Hitung Ulang"* hanya mengkalkulasi ulang kumpulan vektor angka di database (membuang *outlier* dan menghitung rata-rata *centroid*) — selesai dalam hitungan milidetik tanpa membaca ulang gambar JPG di SSD.

---

## 4. Rancangan Perubahan Database

### 4.1 Tabel Baru: `student_face_profiles`
Menyimpan profil wajah master aktif per penempatan/siswa (`school_id`, `student_pkl_id` atau `student_id`).
- `id`, `school_id`, `student_pkl_id` (unique per `student_pkl_id` atau terikat `student_id` agar terbawa lintas periode)
- `status`: enum (`uncalibrated`, `ready`, `needs_review`, `no_valid_sample`)
- `centroid_embedding`: JSON / binary float vector (512 dimensi)
- `anchor_sample_id`: nullable FK ke `student_face_samples` (foto referensi terbaik untuk preview perbandingan di monitoring)
- `samples_count`: integer (jumlah sampel aktif yang ikut membentuk centroid)
- `consistency_score`: float (0–100, rata-rata kemiripan internal antar sampel)
- `model_version`: string (misal `buffalo_s_v1`, berguna jika suatu saat upgrade model)
- `last_calibrated_at`: timestamp

### 4.2 Tabel Baru: `student_face_samples`
Menyimpan hasil ekstraksi per foto agar tidak perlu scan gambar ulang saat kalkulasi ulang.
- `id`, `school_id`, `student_pkl_id`
- `attendance_id`: nullable FK ke `attendances`
- `photo_source`: enum (`checkin`, `checkout`, `manual_enrollment`)
- `photo_path`: string (path di `SecureFileService`)
- `captured_date`: date
- `embedding`: JSON / binary vector (nullable jika `face_count != 1`)
- `face_count`: integer (0 = tidak ada wajah, 1 = valid, >1 = lebih dari 1 wajah)
- `quality_score`: float (ketajaman, kecerahan, ukuran bbox wajah, pose)
- `similarity_to_centroid`: float (skor kemiripan terhadap centroid siswa saat kalibrasi terakhir)
- `is_included`: boolean (ikut dihitung dalam centroid atau tidak)
- `is_anchor`: boolean (dikunci Admin sebagai sampel jangkar tepercaya)
- `excluded_reason`: nullable string (`no_face`, `multiple_faces`, `low_quality`, `outlier_mismatch`, `excluded_by_admin`)

### 4.3 Tabel Baru: `face_calibration_runs`
Mencatat riwayat proses batch analisis dari panel Admin Sekolah untuk progress bar real-time dan audit.
- `id`, `school_id`, `triggered_by` (user_id Admin Sekolah)
- `run_type`: enum (`analyze_new_photos`, `recalculate_centroids`, `full_rescan_raw`)
- `status`: enum (`queued`, `running`, `completed`, `failed`)
- `total_photos`, `processed_photos`, `valid_samples`, `flagged_students`
- `started_at`, `finished_at`, `error_message`

### 4.4 Penambahan Kolom pada `attendances`
Menyimpan hasil verifikasi wajah pada saat check-in dan check-out (konsisten dengan pola `is_mock_detected` & `is_checkout_mock_detected` di `App\Models\Attendance`):
- `checkin_face_status`: nullable enum (`matched`, `mismatch`, `no_face`, `multiple_faces`, `uncalibrated`, `service_unavailable`, `skipped`)
- `checkin_face_score`: nullable decimal(5,2) (skor kemiripan `0.00` – `100.00`)
- `checkin_face_matched_sample_id`: nullable FK (referensi foto pembanding saat itu)
- `checkout_face_status`: nullable enum (sama seperti check-in)
- `checkout_face_score`: nullable decimal(5,2)
- `checkout_face_matched_sample_id`: nullable FK

---

## 5. Rancangan Modul & Antarmuka Pengguna (UI/UX)

### 5.1 Panel SuperAdmin
1. **Manajemen Fitur Sekolah (`SuperAdmin\TenantController::updateSchoolFeatures`):**
   - Menambahkan toggle `feature_face_recognition` (default: `false` / OFF).
   - SuperAdmin dapat menyalakan fitur ini per sekolah (misal sebagai fitur paket/add-on atau rollout bertahap).
2. **Pengaturan Global (`SuperAdmin\SettingController`):**
   - Menambahkan toggle `face_recognition_global_enabled` dan status kesehatan koneksi ke Face Service (`GET /health`).

### 5.2 Panel Admin Sekolah
1. **Pengaturan Penerapan (`AdminSekolah\SettingController`):**
   - Jika `feature_face_recognition` dari SuperAdmin = **OFF**, bagian ini menampilkan status terkunci dengan keterangan fitur belum diaktifkan oleh SuperAdmin.
   - Jika **ON**, Admin Sekolah dapat mengatur:
     - **Status Penerapan:** `Nonaktif (OFF)`, `Soft Mode (Tandai & Peringatkan — Rekomendasi)`, atau `Strict Mode (Tolak Otomatis)`.
     - **Cakupan Verifikasi:** `Check-in Saja` atau `Check-in & Check-out`.
     - **Ambang Batas Kemiripan (Threshold):** default disarankan `60%` (dapat disetel dalam rentang aman, misal `50% – 75%`).
     - **Auto-Sample Update:** aktif/nonaktif otomatis menambah sampel baru saat siswa absen dengan skor sangat tinggi (≥ `80%`) & kualitas bagus.

2. **Halaman Khusus "Analisis & Kalibrasi Wajah" (Khusus Admin Sekolah):**
   - **Ringkasan Statistik Sekolah:** Total Siswa Aktif, Profil Siap (`ready`), Perlu Review Anomali (`needs_review`), Belum Ada Sampel Layak (`no_valid_sample` / `uncalibrated`), dan Total Foto Sampel Terindeks.
   - **Panel Aksi Batch (dengan Progress Bar Real-Time):**
     - **"Mulai Analisis Foto (Hari 1 – Hari Ini)"**: Memindai foto presensi (`checkin_photo_path` & `checkout_photo_path`) yang belum pernah diekstrak ke `student_face_samples`, lalu membentuk centroid awal.
     - **"Hitung Ulang Profil dari Semua Sampel"**: Mengkalkulasi ulang centroid & deteksi *outlier* untuk seluruh siswa berdasarkan data sampel terkini (sangat cepat).
     - **"Scan Ulang Gambar Mentah"** *(opsional/advanced)*: Dipakai jika ada pembaruan model AI.
   - **Tabel & Detail Kurasi per Siswa:**
     - Filter status (`Semua`, `Siap`, `Perlu Review / Anomali`, `Belum Layak`).
     - Modal/Halaman Detail Siswa menampilkan seluruh galeri foto sampel dari hari pertama hingga hari ini beserta tanggal, kualitas, dan skor kemiripan.
     - Aksi Admin per foto sampel: **Kecualikan Sampel** (misal jika foto tanggal tertentu ternyata titip absen/pakai masker), **Sertakan Kembali**, atau **Kunci sebagai Foto Anchor**, lalu klik **Hitung Ulang Siswa Ini**.

3. **Monitoring Presensi (`AdminSekolah\AttendanceMonitoringController`):**
   - Menampilkan badge merah pada baris presensi yang bermasalah, misalnya:
     `[FLAG] Wajah Tidak Cocok (38%)` atau `[FLAG] Wajah Tidak Terdeteksi`.
   - Klik badge / foto membuka **Modal Perbandingan Wajah Side-by-Side**:
     - **Kiri:** Foto Master/Anchor Siswa (tanggal sampel diambil).
     - **Kanan:** Foto Selfie Presensi Hari Ini + skor kemiripan + catatan GPS/radius.

### 5.3 Panel Guru Pembimbing
- Pada halaman monitoring (`TeacherController::monitoring` / `TeacherMonitoringService`):
  - Menampilkan badge peringatan merah `[FLAG] Wajah Tidak Cocok - XX%` dan modal **Foto Perbandingan Side-by-Side** yang sama persis dengan Admin Sekolah agar guru pembimbing langsung tahu saat membina siswa.
  - Guru tidak melakukan kurasi profil wajah (kurasi tetap terpusat di Admin Sekolah sesuai keputusan desain).

### 5.4 Alur Presensi Siswa (`StudentController` & `AttendanceService`)
Saat siswa menekan Check-in (atau Check-out jika diaktifkan):
1. Foto selfie divalidasi & disimpan melalui `StudentController::processSelfieUpload()` seperti alur existing.
2. Jika fitur aktif untuk sekolah tersebut (`global ON` + `tenant ON` + `school mode != off`):
   - **Kasus A — Profil siswa sudah `ready`:**
     - Panggil `FaceRecognitionService::verify($photoBinary, $profile->centroid_embedding)`.
     - **Soft Mode:** Presensi tetap tersimpan. Jika skor < threshold (atau `face_count != 1`), catat status `mismatch`/`no_face` + tambahkan penanda `[FLAG] Wajah Tidak Cocok (XX%)` di `checkout_notes` & kolom terstruktur `attendances`.
     - **Strict Mode:** Jika skor < threshold atau wajah tidak terdeteksi, hapus foto terunggah (kembalikan kuota via `StorageQuotaService`), dan kembalikan pesan error validasi yang jelas agar siswa foto ulang dengan pencahayaan lebih baik.
     - **Auto-Evolution (jika lolos dengan skor tinggi ≥ 80% & kualitas tinggi):** Dispatch job ringan untuk menyimpan sampel baru ke `student_face_samples` dan memperbarui centroid (dengan batas maksimal sampel aktif, misal Top 20 sampel terbaik + terbaru + anchor agar tidak terjadi *drift*).
   - **Kasus B — Profil siswa belum siap (`uncalibrated` / `no_valid_sample`):**
     - Di **Soft Mode**, presensi tetap masuk dengan status `uncalibrated` dan foto hari ini otomatis dicoba diekstrak di background sebagai calon sampel pertama.
   - **Kasus C — Face Service sedang gangguan / timeout:**
     - *Fail-safe*: jangan sampai layanan absen macet total. Catat `service_unavailable` (pada Soft Mode presensi tetap masuk dan bisa dianalisis ulang nanti lewat halaman Analisis Wajah).

---

## 6. Pencegahan Risiko & Edge Cases

| Risiko | Mitigasi |
|---|---|
| **Profile Poisoning / Drift** (foto titip absen masuk ke rata-rata profil) | 1. *Outlier rejection* saat kalibrasi awal (sampel yang jauh berbeda dari klaster mayoritas otomatis ditandai `outlier_mismatch`).<br>2. Auto-update sampel hanya menerima foto ber-skor tinggi (≥ 80%) & kualitas bagus.<br>3. *Anchor sample* tidak pernah tertimpa otomatis.<br>4. Admin bisa mengecualikan foto bermasalah secara manual. |
| **Kondisi Lapangan Gelap / Bengkel / Kamera Buram** | Default menggunakan **Soft Mode**, sehingga siswa tidak terblokir absen; guru/admin cukup memverifikasi lewat modal foto perbandingan. |
| **Perubahan Penampilan (Potong Rambut / Kacamata)** | Sampel valid terbaru terus terakumulasi secara aman (*Top-K + terbaru*), dan Admin dapat menekan **"Hitung Ulang"** kapan saja. |
| **Timeout Request Saat Analisis Ribuan Foto** | Eksekusi batch wajib via **Laravel Queue Worker** dengan *chunking* dan *progress tracking* di database. |
| **Privasi Data Wajah Siswa** | Seluruh vektor *embedding* disimpan di database internal server sendiri (bukan cloud eksternal) dan seluruh akses foto tetap melalui `SecureFileService` yang terisolasi per `school_id`. |

---

## 7. Rencana Implementasi Bertahap

### Fase 1 — Fondasi & Face Matching (Fokus Saat Ini)
1. **Setup Sidecar Face Service (`services/face-recognition/`):** FastAPI + InsightFace ONNX (`/health`, `/extract`, `/verify`, `/recalculate`), dijalankan sebagai daemon/service di server (misal via Supervisor / PM2 / systemd).
2. **Migrasi Database & Model:** Buat tabel `student_face_profiles`, `student_face_samples`, `face_calibration_runs`, serta kolom status/skor wajah di `attendances`.
3. **Service Layer Laravel (`FaceRecognitionService`, `FaceCalibrationService`):** Client HTTP ke sidecar + logika *outlier rejection*, *Top-K centroid calculation*, dan Queue Job batch analisis historis.
4. **Kontrol 2 Lapis:** Tambah `feature_face_recognition` di SuperAdmin dan konfigurasi mode (`off`/`soft`/`strict`) di Admin Sekolah.
5. **Halaman Analisis & Kalibrasi Wajah (Admin Sekolah):** UI trigger analisis hari 1–hari ini, progress real-time, tabel status siswa, detail galeri sampel & kurasi manual, tombol hitung ulang.
6. **Integrasi Presensi & Monitoring:** Hook ke `StudentController` / `AttendanceService` + badge `[FLAG]` & modal foto perbandingan side-by-side di monitoring Admin Sekolah & Guru Pembimbing.
7. **Pengujian & Kalibrasi Threshold:** Uji akurasi pada 1 sekolah percontohan dengan **Soft Mode** menggunakan data riil sebelum dibuka ke sekolah lain.

### Fase 2 — Pengembangan Lanjutan (Setelah Fase 1 Stabil)
1. **Anti-Spoofing / Passive Liveness:** Deteksi foto layar HP / foto cetak langsung di sidecar Python (misal MiniFASNet ONNX).
2. **Panduan Kamera Real-Time di Frontend Siswa:** Deteksi posisi wajah & kecerahan di browser sebelum tombol capture ditekan untuk meminimalkan foto buram/kepotong.
3. **Rekapitulasi & Filter Anomali Wajah:** Filter khusus "Presensi Terindikasi Wajah Tidak Cocok" di laporan kepatuhan sekolah.
