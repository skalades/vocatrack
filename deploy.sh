#!/bin/bash
# ==============================================================================
# Vocatrack Production Deployment Script
# Digunakan untuk automated pull & reload di /www/wwwroot/vocatrack.nadirlabs.net
# ==============================================================================

# CATATAN: skrip ini adalah cara deploy lama (in-place, ada downtime, tanpa rollback).
# Gunakan scripts/deploy-release.sh setelah migrasi struktur server — lihat RENCANA/RUNBOOK-OPERASIONAL.md.

set -e

# Jika ada langkah yang gagal, jangan biarkan situs tertahan di mode pemeliharaan.
trap 'echo "❌ Deploy gagal — menonaktifkan mode pemeliharaan."; php artisan up || true' ERR

echo "🚀 [1/7] Mengaktifkan Mode Pemeliharaan..."
php artisan down --render="errors::503" --retry=60 || true

echo "📥 [2/7] Menarik Kode Terbaru dari GitHub (branch: main)..."
git fetch origin main
git reset --hard origin/main

echo "📦 [3/7] Menginstal Dependensi PHP (Production No-Dev)..."
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

NODE_MAJOR=$(node -v 2>/dev/null | sed -E 's/^v([0-9]+).*/\1/' || echo 0)
NODE_MINOR=$(node -v 2>/dev/null | sed -E 's/^v[0-9]+\.([0-9]+).*/\1/' || echo 0)
CAN_BUILD_VITE=0
if command -v npm &> /dev/null && command -v node &> /dev/null; then
    if [ "${NODE_MAJOR:-0}" -gt 20 ] || { [ "${NODE_MAJOR:-0}" -eq 20 ] && [ "${NODE_MINOR:-0}" -ge 19 ]; }; then
        CAN_BUILD_VITE=1
    fi
fi

if [ "$CAN_BUILD_VITE" -eq 1 ]; then
    echo "🎨 [4/7] Terdeteksi Node $(node -v) & NPM: Mengompilasi Asset Frontend (Vite)..."
    npm ci --no-audit --no-fund
    npm run build
elif [ -f "public/build/manifest.json" ]; then
    echo "⚠️  [4/7] Node.js ($(node -v 2>/dev/null || echo 'tidak terpasang')) < v20.19 yang dibutuhkan Vite 7. Menggunakan public/build yang sudah ter-commit."
else
    echo "❌ [4/7] Node.js >= v20.19 tidak tersedia dan public/build/manifest.json tidak ditemukan."
    exit 1
fi

echo "🗄️  [5/7] Cadangan pra-deploy lalu Migrasi Database..."
php artisan vokatrack:backup --prefix=pre_deploy_vokatrack --no-prune
php artisan migrate --force
# Pindahkan berkas pribadi siswa lama dari disk publik ke disk privat (idempoten)
php artisan vokatrack:migrate-private-files
# Audit dan kompresi foto jurnal lama berukuran besar (idempoten)
php artisan vokatrack:compress-journal-photos --threshold=300 || true

echo "⚡ [6/7] Mengoptimalkan Cache Laravel (Config, Route, View, Event)..."
rm -f public/hot
php artisan optimize:clear
php artisan optimize
php artisan view:cache
php artisan event:cache
php artisan storage:link --quiet || true
php artisan vokatrack:sync-pwa || true

echo "🔒 [7/7] Menyesuaikan Izin File (Ownership & Permissions)..."
chown -R www:www storage bootstrap/cache public/build 2>/dev/null || true
find storage -path 'storage/app/backups*' -prune -o -type d -exec chmod 775 {} +
find storage -path 'storage/app/backups*' -prune -o -type f -exec chmod 664 {} +
chmod -R 775 bootstrap/cache
mkdir -p storage/app/backups
chmod 700 storage/app/backups
chmod 600 storage/app/backups/*.vtbak 2>/dev/null || true

php artisan queue:restart || true
php artisan reverb:restart || true

echo "✨ Menonaktifkan Mode Pemeliharaan..."
php artisan up

echo "=============================================================================="
echo "✅ DEPLOYMENT BERHASIL! Vocatrack sudah live dan teroptimasi."
echo "=============================================================================="
