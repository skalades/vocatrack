# VokaTrack — WhatsApp Gateway Mandiri (Self-Hosted)

Microservice pengiriman notifikasi WhatsApp darurat (SOS) dan transaksional untuk VokaTrack secara mandiri tanpa pihak ketiga. Dibangun menggunakan Node.js, Express, dan `whatsapp-web.js` (automasi Chromium headless via Puppeteer dengan sesi `LocalAuth`).

---

## 🚀 Keunggulan
- **100% Mandiri:** Berjalan di server Anda sendiri, tanpa biaya langganan pihak ketiga.
- **Privasi Data Penuh:** Pesan dan nomor HP siswa/guru tidak melewati server perantara komersial.
- **Otorisasi Ketat:** Seluruh endpoint operasional (`/send-message`, `/status`, `/qr-data`, `/logout`) dilindungi `Authorization: Bearer <API_KEY>` dengan perbandingan digest SHA-256 `crypto.timingSafeEqual` dan rate limiter 60 req/menit per IP.
- **Web UI Terproteksi:** Antarmuka lokal di `http://127.0.0.1:3005` tidak menampilkan data akun maupun QR Code sebelum admin memasukkan `API_KEY`.
- **Terintegrasi Otomatis:** Langsung tersambung dengan sistem SOS & notifikasi VokaTrack Laravel.

---

## 🛠️ Persiapan & Cara Menjalankan

### 1. Masuk ke Direktori & Pasang Dependensi
```bash
cd services/whatsapp-gateway
npm ci --omit=dev
```
*(Pastikan dependensi sistem Chromium headless tersedia di server Linux Anda jika belum terpasang.)*

### 2. Konfigurasi `.env` dengan Token Acak
Salin `.env.example` menjadi `.env`, lalu isi `API_KEY` menggunakan token acak minimal 16 karakter (disarankan 32 byte hex):
```bash
cp .env.example .env
node -e "console.log('API_KEY=' + require('crypto').randomBytes(32).toString('hex'))" >> .env
```
*(Gateway akan menolak startup bila `API_KEY` kosong, kurang dari 16 karakter, atau masih memakai placeholder lama.)*

### 3. Jalankan Microservice
```bash
npm start
```
*(Atau gunakan process manager seperti PM2 / Supervisor agar otomatis restart dan menerima `SIGTERM` dengan bersih.)*

### 4. Scan QR Code WhatsApp
- Scan QR yang tampil langsung di terminal SSH **atau** buka `http://127.0.0.1:3005` (via SSH tunnel / panel Super Admin VokaTrack) lalu masukkan `API_KEY` Anda untuk memuat QR Code.
- Buka aplikasi WhatsApp di HP pengirim (nomor sekolah / bot).
- Masuk ke **Pengaturan > Perangkat Tertaut > Tautkan Perangkat** dan scan QR Code.

---

## ⚙️ Konfigurasi di VokaTrack Laravel (`.env`)
Di berkas `.env` root VokaTrack, atur variabel berikut menggunakan nilai `API_KEY` acak yang sama:
```env
WHATSAPP_GATEWAY_PROVIDER=custom
WHATSAPP_GATEWAY_URL=http://127.0.0.1:3005/send-message
WHATSAPP_GATEWAY_TOKEN=<TEMPEL_API_KEY_ACAK_YANG_SAMA>
```

---

## 🧪 Uji Coba dari Terminal Laravel
Jalankan perintah berikut di root project:
```bash
php artisan vokatrack:test-whatsapp 08xxxxxxxxxx
```
Pesan akan langsung terkirim ke nomor target melalui WhatsApp Gateway Mandiri Anda.
