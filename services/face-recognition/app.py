import base64
import hmac
import logging
import math
import os
import threading
from contextlib import asynccontextmanager
from typing import List, Optional

os.environ.setdefault("OPENCV_IO_MAX_IMAGE_PIXELS", str(4096 * 4096))

import cv2
import numpy as np
from dotenv import load_dotenv
from fastapi import Depends, FastAPI, Header, HTTPException, Request, status
from pydantic import BaseModel, Field

load_dotenv()

# Batasi thread OpenMP/ONNX per worker agar tidak oversubscribe pada VPS 4 Core
os.environ.setdefault("OMP_NUM_THREADS", os.getenv("FACE_OMP_THREADS", "2"))
os.environ.setdefault("OPENBLAS_NUM_THREADS", os.getenv("FACE_OMP_THREADS", "2"))

logging.basicConfig(
    level=getattr(logging, os.getenv("FACE_LOG_LEVEL", "INFO").upper(), logging.INFO),
    format="%(asctime)s [%(levelname)s] %(name)s: %(message)s",
)
logger = logging.getLogger("vokatrack-face")

MODEL_NAME = os.getenv("FACE_MODEL_NAME", "buffalo_l").strip() or "buffalo_l"
MODEL_VERSION = f"{MODEL_NAME}_v1"
DET_SIZE = int(os.getenv("FACE_DET_SIZE", "640"))
MIN_DET_SCORE = float(os.getenv("FACE_MIN_DET_SCORE", "0.52"))
# Abaikan wajah latar belakang yang luasnya < 18% dari wajah utama di kamera depan
SECONDARY_FACE_AREA_RATIO = float(os.getenv("FACE_SECONDARY_AREA_RATIO", "0.18"))
INTERNAL_TOKEN = os.getenv("FACE_INTERNAL_TOKEN", "").strip()
ALLOWED_STORAGE_ROOT = os.getenv("FACE_ALLOWED_STORAGE_ROOT", "").strip()
MAX_IMAGE_BYTES = int(os.getenv("FACE_MAX_IMAGE_BYTES", str(8 * 1024 * 1024)))
MAX_IMAGE_DIM = int(os.getenv("FACE_MAX_IMAGE_DIM", "1600"))

face_analyzer = None
startup_error: Optional[str] = None
PLACEHOLDER_TOKEN = "ganti_dengan_token_internal_acak_minimal_32_karakter"
INFERENCE_SEMAPHORE = threading.Semaphore(1)


def load_face_analyzer():
    global face_analyzer, startup_error
    if not INTERNAL_TOKEN or INTERNAL_TOKEN == PLACEHOLDER_TOKEN:
        logger.warning(
            "FACE_INTERNAL_TOKEN belum diatur dengan token acak yang valid! Request ditolak kecuali FACE_ALLOW_INSECURE_LOCAL=1."
        )
    try:
        from insightface.app import FaceAnalysis

        providers = ["CPUExecutionProvider"]
        app_instance = FaceAnalysis(name=MODEL_NAME, providers=providers)
        app_instance.prepare(ctx_id=0, det_size=(DET_SIZE, DET_SIZE))
        face_analyzer = app_instance
        startup_error = None
        logger.info("InsightFace model '%s' siap (det_size=%d).", MODEL_NAME, DET_SIZE)
    except Exception as exc:  # pragma: no cover - runtime environment check
        startup_error = str(exc)
        logger.exception("Gagal memuat model InsightFace '%s': %s", MODEL_NAME, exc)


@asynccontextmanager
async def lifespan(_app: FastAPI):
    load_face_analyzer()
    yield


app = FastAPI(
    title="VokaTrack Face Recognition Sidecar",
    version="1.0.0",
    docs_url=None,
    redoc_url=None,
    lifespan=lifespan,
)


def verify_internal_token(
    request: Request,
    x_internal_token: Optional[str] = Header(default=None),
):
    is_test_client = bool(request.client and request.client.host == "testclient")
    allow_insecure_local = os.getenv("FACE_ALLOW_INSECURE_LOCAL") == "1"

    if not INTERNAL_TOKEN or INTERNAL_TOKEN == PLACEHOLDER_TOKEN:
        if allow_insecure_local or is_test_client:
            return
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="FACE_INTERNAL_TOKEN wajib dikonfigurasi dengan token acak yang valid.",
        )

    provided = (x_internal_token or "").strip()
    if not provided or not hmac.compare_digest(provided, INTERNAL_TOKEN):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Token internal tidak valid.",
        )


def cosine_to_percentage(cosine: float) -> float:
    """
    Konversi skor cosine similarity ArcFace (-1..1) ke skala terkalibrasi 0..100%.
    Titik ambang standar ArcFace (cosine = 0.36) dipetakan tepat ke 60.0%.
    """
    if math.isnan(cosine) or cosine <= 0.0:
        return 0.0
    if cosine <= 0.36:
        score = (cosine / 0.36) * 60.0
    elif cosine <= 0.80:
        score = 60.0 + ((cosine - 0.36) / 0.44) * 38.0
    else:
        score = min(100.0, 98.0 + ((cosine - 0.80) / 0.20) * 2.0)
    return round(max(0.0, min(100.0, score)), 2)


def normalize_vector(vec: np.ndarray) -> np.ndarray:
    arr = np.asarray(vec, dtype=np.float32).flatten()
    if not np.all(np.isfinite(arr)):
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Vektor embedding mengandung nilai NaN atau Infinity.",
        )
    norm = float(np.linalg.norm(arr))
    if norm <= 1e-12:
        return arr
    return arr / norm


def decode_image(image_base64: Optional[str], file_path: Optional[str]) -> np.ndarray:
    raw_bytes: Optional[bytes] = None

    if file_path:
        if not ALLOWED_STORAGE_ROOT:
            raise HTTPException(
                status_code=status.HTTP_403_FORBIDDEN,
                detail="Akses file_path dinonaktifkan karena FACE_ALLOWED_STORAGE_ROOT belum diatur.",
            )
        real_target = os.path.realpath(file_path)
        allowed_roots = [
            os.path.realpath(p.strip())
            for p in ALLOWED_STORAGE_ROOT.split(os.pathsep)
            if p.strip()
        ]
        if not any(
            real_target == root or real_target.startswith(root + os.sep)
            for root in allowed_roots
        ):
            raise HTTPException(
                status_code=status.HTTP_403_FORBIDDEN,
                detail="Path berkas berada di luar direktori penyimpanan yang diizinkan.",
            )
        if not os.path.isfile(real_target):
            raise HTTPException(
                status_code=status.HTTP_404_NOT_FOUND,
                detail="Berkas foto tidak ditemukan di disk.",
            )
        file_size = os.path.getsize(real_target)
        if file_size > MAX_IMAGE_BYTES:
            raise HTTPException(
                status_code=status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
                detail=f"Ukuran berkas foto melebihi batas aman ({MAX_IMAGE_BYTES} bytes).",
            )
        with open(real_target, "rb") as fh:
            raw_bytes = fh.read(MAX_IMAGE_BYTES + 1)
    elif image_base64:
        cleaned = image_base64.strip()
        if "," in cleaned and cleaned.lower().startswith("data:"):
            cleaned = cleaned.split(",", 1)[1]
        if len(cleaned) > int(MAX_IMAGE_BYTES * 1.4):
            raise HTTPException(
                status_code=status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
                detail="Payload base64 gambar melebihi batas aman.",
            )
        try:
            raw_bytes = base64.b64decode(cleaned, validate=False)
        except Exception as exc:
            raise HTTPException(
                status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
                detail=f"Base64 gambar tidak valid: {exc}",
            ) from exc
    else:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Harus menyertakan image_base64 atau file_path.",
        )

    if not raw_bytes:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Data gambar kosong.",
        )
    if len(raw_bytes) > MAX_IMAGE_BYTES:
        raise HTTPException(
            status_code=status.HTTP_413_REQUEST_ENTITY_TOO_LARGE,
            detail="Ukuran data gambar terdekode melebihi batas aman.",
        )

    buf = np.frombuffer(raw_bytes, dtype=np.uint8)
    img = cv2.imdecode(buf, cv2.IMREAD_COLOR)
    if img is None:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Format gambar tidak dapat didekode oleh OpenCV.",
        )

    h, w = img.shape[:2]
    if max(h, w) > MAX_IMAGE_DIM:
        scale = float(MAX_IMAGE_DIM) / float(max(h, w))
        new_w = max(1, int(round(w * scale)))
        new_h = max(1, int(round(h * scale)))
        img = cv2.resize(img, (new_w, new_h), interpolation=cv2.INTER_AREA)

    return img


def compute_face_quality(img: np.ndarray, face) -> float:
    """
    Hitung skor kualitas sampel wajah (0..100) berdasarkan:
    1. Confidence deteksi wajah (35%)
    2. Proporsi ukuran wajah terhadap frame (25%)
    3. Ketajaman area wajah / Laplacian variance (25%)
    4. Pencahayaan area wajah (15%)
    """
    h, w = img.shape[:2]
    frame_area = max(1.0, float(h * w))

    x1, y1, x2, y2 = [int(round(v)) for v in face.bbox]
    x1, y1 = max(0, x1), max(0, y1)
    x2, y2 = min(w, x2), min(h, y2)

    bw = max(1, x2 - x1)
    bh = max(1, y2 - y1)
    face_area = float(bw * bh)

    det_score = float(getattr(face, "det_score", 0.0))
    det_component = min(1.0, max(0.0, (det_score - 0.45) / 0.45))

    area_ratio = face_area / frame_area
    size_component = min(1.0, area_ratio / 0.05)

    crop = img[y1:y2, x1:x2]
    if crop.size > 0:
        gray = cv2.cvtColor(crop, cv2.COLOR_BGR2GRAY)
        lap_var = float(cv2.Laplacian(gray, cv2.CV_64F).var())
        sharp_component = min(1.0, lap_var / 110.0)

        mean_brightness = float(gray.mean())
        if 65.0 <= mean_brightness <= 205.0:
            bright_component = 1.0
        elif mean_brightness < 65.0:
            bright_component = max(0.0, mean_brightness / 65.0)
        else:
            bright_component = max(0.0, (255.0 - mean_brightness) / 50.0)
    else:
        sharp_component = 0.0
        bright_component = 0.0

    quality = (
        det_component * 35.0
        + size_component * 25.0
        + sharp_component * 25.0
        + bright_component * 15.0
    )
    return round(max(0.0, min(100.0, quality)), 2)


def extract_significant_faces(img: np.ndarray):
    if face_analyzer is None:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Model Face Recognition belum siap.",
        )

    with INFERENCE_SEMAPHORE:
        raw_faces = face_analyzer.get(img) or []
    valid_faces = [
        f for f in raw_faces if float(getattr(f, "det_score", 0.0)) >= MIN_DET_SCORE
    ]
    if not valid_faces:
        return []

    def bbox_area(f) -> float:
        x1, y1, x2, y2 = f.bbox
        return max(0.0, float(x2 - x1)) * max(0.0, float(y2 - y1))

    valid_faces.sort(key=bbox_area, reverse=True)
    largest_area = max(1.0, bbox_area(valid_faces[0]))

    significant = [
        f
        for f in valid_faces
        if (bbox_area(f) / largest_area) >= SECONDARY_FACE_AREA_RATIO
    ]
    return significant


class ExtractRequest(BaseModel):
    image_base64: Optional[str] = Field(default=None, max_length=12_000_000)
    file_path: Optional[str] = None


class VerifyRequest(BaseModel):
    image_base64: Optional[str] = Field(default=None, max_length=12_000_000)
    file_path: Optional[str] = None
    reference_embedding: List[float] = Field(..., min_length=64, max_length=2048)
    threshold: float = Field(default=60.0, ge=1.0, le=99.0)


@app.get("/health")
def health():
    return {
        "status": "ok" if face_analyzer is not None else "degraded",
        "ready": face_analyzer is not None,
        "model": MODEL_NAME,
        "model_version": MODEL_VERSION,
        "det_size": DET_SIZE,
        "error": "initialization_failed" if startup_error else None,
    }


@app.post("/extract", dependencies=[Depends(verify_internal_token)])
def extract_face(payload: ExtractRequest):
    img = decode_image(payload.image_base64, payload.file_path)
    faces = extract_significant_faces(img)
    face_count = len(faces)

    if face_count == 0:
        return {
            "status": "no_face",
            "face_count": 0,
            "quality_score": 0.0,
            "det_score": 0.0,
            "embedding": None,
            "model_version": MODEL_VERSION,
        }

    if face_count > 1:
        return {
            "status": "multiple_faces",
            "face_count": face_count,
            "quality_score": 0.0,
            "det_score": round(float(getattr(faces[0], "det_score", 0.0)), 4),
            "embedding": None,
            "model_version": MODEL_VERSION,
        }

    primary = faces[0]
    normed_emb = normalize_vector(primary.embedding)
    quality = compute_face_quality(img, primary)

    return {
        "status": "ok",
        "face_count": 1,
        "quality_score": quality,
        "det_score": round(float(getattr(primary, "det_score", 0.0)), 4),
        "bbox": [round(float(v), 2) for v in primary.bbox],
        "embedding": [round(float(v), 6) for v in normed_emb.tolist()],
        "model_version": MODEL_VERSION,
    }


@app.post("/verify", dependencies=[Depends(verify_internal_token)])
def verify_face(payload: VerifyRequest):
    img = decode_image(payload.image_base64, payload.file_path)
    faces = extract_significant_faces(img)
    face_count = len(faces)

    if face_count == 0:
        return {
            "status": "no_face",
            "matched": False,
            "face_count": 0,
            "similarity_score": 0.0,
            "raw_cosine": 0.0,
            "quality_score": 0.0,
            "embedding": None,
            "model_version": MODEL_VERSION,
        }

    if face_count > 1:
        return {
            "status": "multiple_faces",
            "matched": False,
            "face_count": face_count,
            "similarity_score": 0.0,
            "raw_cosine": 0.0,
            "quality_score": 0.0,
            "embedding": None,
            "model_version": MODEL_VERSION,
        }

    primary = faces[0]
    live_emb = normalize_vector(primary.embedding)
    ref_emb = normalize_vector(np.asarray(payload.reference_embedding, dtype=np.float32))

    if live_emb.shape != ref_emb.shape:
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail=f"Dimensi embedding tidak cocok ({live_emb.shape[0]} vs {ref_emb.shape[0]}).",
        )

    raw_cosine = float(np.dot(live_emb, ref_emb))
    similarity_score = cosine_to_percentage(raw_cosine)
    quality = compute_face_quality(img, primary)
    matched = similarity_score >= payload.threshold

    return {
        "status": "matched" if matched else "mismatch",
        "matched": matched,
        "face_count": 1,
        "similarity_score": similarity_score,
        "raw_cosine": round(raw_cosine, 5),
        "quality_score": quality,
        "embedding": [round(float(v), 6) for v in live_emb.tolist()],
        "model_version": MODEL_VERSION,
    }


if __name__ == "__main__":
    import uvicorn

    host = os.getenv("FACE_SERVICE_HOST", "127.0.0.1").strip() or "127.0.0.1"
    port = int(os.getenv("FACE_SERVICE_PORT", "8001"))
    uvicorn.run(app, host=host, port=port)
