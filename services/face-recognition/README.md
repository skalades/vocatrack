# VokaTrack Face Recognition Sidecar Service

Sidecar mikroservis berbasis **Python FastAPI + InsightFace (ArcFace ONNX Runtime)** untuk ekstraksi vektor wajah (*face embedding* 512 dimensi) dan verifikasi 1:1 pada presensi siswa VokaTrack.

## Spesifikasi & Optimasi VPS
- Dirancang untuk berjalan di server lokal (`127.0.0.1:8001`) tanpa terekspos ke publik.
- Pada VPS **4 Core CPU / 40 GB RAM / 1 TB SSD**, konfigurasi optimal adalah `--workers 2` dengan `FACE_OMP_THREADS=2` (RAM ± 1.0–1.5 GB, latensi ± 150–300 ms per foto).
- Mendukung pembacaan langsung dari path disk lokal (`FACE_ALLOWED_STORAGE_ROOT`) maupun payload `image_base64`.

## Instalasi di Server Live (Ubuntu / Debian / aaPanel)

```bash
cd /www/wwwroot/vocatrack.nadirlabs.net/services/face-recognition
bash setup.sh
```

Sesuaikan token di `.env` sidecar agar sama dengan `FACE_RECOGNITION_TOKEN` pada `.env` Laravel utama.

## Menjalankan dengan Supervisor (aaPanel Supervisor Manager)

Tambahkan daemon baru di Supervisor:
- **Name:** `vokatrack-face`
- **Run User:** `www`
- **Run Dir:** `/www/wwwroot/vocatrack.nadirlabs.net/services/face-recognition`
- **Start Command:**
  ```bash
  /www/wwwroot/vocatrack.nadirlabs.net/services/face-recognition/.venv/bin/uvicorn app:app --host 127.0.0.1 --port 8001 --workers 2
  ```

## Endpoint Internal
- `GET /health` — Pemeriksaan kesiapan model ONNX.
- `POST /extract` — Ekstraksi 1 wajah utama (`embedding`, `quality_score`, `face_count`, `model_version`). Header: `X-Internal-Token`.
- `POST /verify` — Pencocokan 1:1 terhadap `reference_embedding` dengan skor terkalibrasi `0..100%` (ambang ArcFace `0.36` = `60.0%`). Header: `X-Internal-Token`.
