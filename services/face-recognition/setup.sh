#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

PYTHON_BIN="${PYTHON_BIN:-python3}"
if ! command -v "$PYTHON_BIN" >/dev/null 2>&1; then
    echo "❌ Python 3 belum terpasang. Pasang python3 & python3-venv terlebih dahulu."
    exit 1
fi

echo "🐍 [1/4] Membuat virtual environment (.venv)..."
"$PYTHON_BIN" -m venv .venv
source .venv/bin/activate

echo "📦 [2/4] Memperbarui pip & memasang dependensi Face Recognition..."
pip install --upgrade pip wheel setuptools
pip install -r requirements.txt

if [ ! -f ".env" ]; then
    echo "⚙️  [3/4] Menyalin .env dari .env.example..."
    cp .env.example .env
fi

echo "🧠 [4/4] Mengunduh & menghangatkan model InsightFace ONNX..."
python -c "from app import load_face_analyzer; load_face_analyzer()"

echo "✅ Sidecar Face Recognition siap dijalankan!"
echo "Jalankan: .venv/bin/uvicorn app:app --host 127.0.0.1 --port 8001 --workers 2"
