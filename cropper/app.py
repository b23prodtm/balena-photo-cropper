#!/usr/bin/env python3
from flask import Flask, request, jsonify
import cv2
import numpy as np
import io
import os
import threading
import logging
from pathlib import Path
from PIL import Image
import pypdfium2 as pdfium
import base64

logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

app = Flask(__name__)

# Headless mode: skip GUI validation in Docker/CI
HEADLESS_MODE = os.environ.get("HEADLESS_MODE", "true").lower() == "true"

# Global state for window validation with crop modification
validation_state = {
    'crops': [],
    'current_index': 0,
    'approved': [],
    'display_thread': None,
    'modifications': {}
}

class ScannerProcessor:
    """Handle multiformat scanner input with interactive validation"""

    def __init__(self):
        self.min_area_ratio = 0.01
        self.edge_threshold_low = 30
        self.edge_threshold_high = 150
        self.jpeg_quality = 100

    def detect_crops(self, img):
        """Detect individual photos"""
        if img is None:
            return []

        gray = cv2.cvtColor(img, cv2.COLOR_BGR2GRAY)
        blurred = cv2.GaussianBlur(gray, (7, 7), 0)
        edged = cv2.Canny(blurred, self.edge_threshold_low, self.edge_threshold_high)
        kernel = np.ones((5, 5), np.uint8)
        dilated = cv2.dilate(edged, kernel, iterations=2)
        contours, _ = cv2.findContours(dilated, cv2.RETR_EXTERNAL, cv2.CHAIN_APPROX_SIMPLE)

        h_img, w_img = img.shape[:2]
        min_area = (h_img * w_img) * self.min_area_ratio

        boxes = []
        for cnt in contours:
            if cv2.contourArea(cnt) > min_area:
                x, y, w, h = cv2.boundingRect(cnt)
                # Skip the page border itself: a scan holding several
                # photos must yield one crop per photo, not the page.
                if w < w_img * 0.98 and h < h_img * 0.98:
                    boxes.append((x, y, w, h))

        # Drop near-duplicate boxes (same photo detected twice),
        # keeping the largest of each overlapping pair.
        boxes.sort(key=lambda b: b[2] * b[3], reverse=True)
        kept = []
        for box in boxes:
            x, y, w, h = box
            duplicate = False
            for kx, ky, kw, kh in kept:
                ix = max(0, min(x + w, kx + kw) - max(x, kx))
                iy = max(0, min(y + h, ky + kh) - max(y, ky))
                inter = ix * iy
                union = w * h + kw * kh - inter
                if union > 0 and inter / union > 0.8:
                    duplicate = True
                    break
            if not duplicate:
                kept.append(box)

        # Reading order: top-to-bottom rows, left-to-right in a row.
        kept.sort(key=lambda b: (b[1] // max(1, h_img // 10), b[0]))

        crops = []
        for x, y, w, h in kept:
            roi = img[y:y+h, x:x+w]
            if h > w * 1.1:
                roi = cv2.rotate(roi, cv2.ROTATE_90_CLOCKWISE)
            crops.append(roi)
        return crops

    def pdf_to_images(self, pdf_bytes):
        """Convert multipage PDF to image list (via pypdfium2 / libpdfium.so)"""
        try:
            pdf = pdfium.PdfDocument(pdf_bytes)
            images = []
            for page in pdf:
                bitmap = page.render(scale=2)
                pil_image = bitmap.to_pil()
                img_array = cv2.cvtColor(np.array(pil_image), cv2.COLOR_RGB2BGR)
                images.append(img_array)
                page.close()
            pdf.close()
            return images
        except Exception as e:
            logger.error(f"PDF conversion error: {e}")
            raise ValueError(f"Unreadable PDF: {e}") from e

    def tiff_to_images(self, tiff_bytes):
        """Convert multipage TIFF to image list"""
        try:
            img = Image.open(io.BytesIO(tiff_bytes))
            images = []
            frame_idx = 0
            while True:
                try:
                    img.seek(frame_idx)
                    img_cv = cv2.cvtColor(np.array(img.convert('RGB')), cv2.COLOR_RGB2BGR)
                    images.append(img_cv)
                    frame_idx += 1
                except EOFError:
                    break
            return images
        except Exception as e:
            logger.error(f"TIFF conversion error: {e}")
            raise ValueError(f"Unreadable TIFF: {e}") from e

    def encode_jpeg(self, img):
        """Encode image as JPEG with 100% quality"""
        _, buffer = cv2.imencode('.jpg', img, [cv2.IMWRITE_JPEG_QUALITY, self.jpeg_quality])
        return buffer

    def display_validation_window(self, crops):
        """Interactive validation window (skipped in headless mode)"""
        if HEADLESS_MODE:
            logger.info("Skipping GUI validation (headless mode)")
            return
        # ... (keep the rest of the GUI code if needed for local testing)

    SUPPORTED_EXTENSIONS = ('jpg', 'jpeg', 'png', 'bmp', 'pdf', 'tif', 'tiff')

    def batch_process(self, file_bytes, file_ext, mode='multi'):
        """Process any supported input and return detected crops.

        mode 'multi' (default): every photo detected on every page,
        e.g. a scan holding several photos on one page, a multipage
        PDF or a multipage TIFF. mode 'single': first crop only.
        Raises ValueError with a user-readable detail on bad input.
        """
        if file_bytes is None or len(file_bytes) == 0:
            raise ValueError("Empty file received")
        ext = (file_ext or '').lower().lstrip('.')
        if ext not in self.SUPPORTED_EXTENSIONS:
            raise ValueError(
                f"Unsupported file type '.{ext or '?'}'. Supported: "
                + ", ".join(self.SUPPORTED_EXTENSIONS)
            )
        if mode not in ('single', 'multi'):
            raise ValueError(f"Unknown mode '{mode}'. Use 'single' or 'multi'.")

        all_crops = []
        if ext == 'pdf':
            images = self.pdf_to_images(file_bytes)
        elif ext in ('tiff', 'tif'):
            images = self.tiff_to_images(file_bytes)
        else:
            img = cv2.imdecode(np.frombuffer(file_bytes, np.uint8), cv2.IMREAD_COLOR)
            if img is None:
                raise ValueError(
                    f"Could not decode '.{ext}' image: file is corrupt "
                    "or not really an image of that type"
                )
            images = [img]

        if not images:
            raise ValueError(f"No page could be read from '.{ext}' file")
        for img in images:
            all_crops.extend(self.detect_crops(img))
        if mode == 'single':
            return all_crops[:1]
        return all_crops

processor = ScannerProcessor()

@app.route('/health', methods=['GET'])
def health_check():
    """Health check endpoint"""
    return jsonify({"status": "healthy", "service": "cropper-flask", "version": "1.0.0"}), 200

@app.route('/crop', methods=['POST'])
def crop_image():
    """Crop a base64-encoded image to the requested rectangle.

    The CakePHP /uploads/crop action proxies JSON here. Without an
    image there is nothing to crop: answer 400, like /process does,
    instead of Flask's default 404 for a missing route.
    """
    import base64

    data = request.get_json(silent=True) or {}
    image_b64 = data.get('image')
    if not image_b64:
        return _error("No image provided", "Expected JSON with a base64 'image' field", 400)

    try:
        x = int(data.get('x', 0))
        y = int(data.get('y', 0))
        width = int(data.get('width', 0))
        height = int(data.get('height', 0))
    except (TypeError, ValueError):
        return _error("Invalid crop coordinates", "x, y, width, height must be integers with width/height > 0", 400)
    if width <= 0 or height <= 0 or x < 0 or y < 0:
        return _error("Invalid crop coordinates", "x, y, width, height must be integers with width/height > 0", 400)

    try:
        raw = base64.b64decode(image_b64, validate=True)
    except Exception:
        return _error("Invalid image encoding", "The 'image' field is not valid base64", 400)
    img = cv2.imdecode(np.frombuffer(raw, np.uint8), cv2.IMREAD_COLOR)
    if img is None:
        return _error("Invalid image", "The decoded bytes are not a readable image", 400)

    cropped = img[y:y + height, x:x + width]
    if cropped.size == 0:
        return _error("Crop rectangle outside image", "The requested rectangle does not intersect the image", 400)

    return jsonify({
        "status": "success",
        "width": int(cropped.shape[1]),
        "height": int(cropped.shape[0]),
        "image": base64.b64encode(processor.encode_jpeg(cropped)).decode('ascii'),
    }), 200


def _error(message, detail, status):
    """Structured error: short message plus a user-readable detail."""
    logger.error("%s: %s", message, detail)
    return jsonify({"success": False, "error": message, "detail": detail}), status


def _crops_response(crops, mode, message):
    """Return every crop as base64 JPEG.

    Crops used to be written to a temp file in this container and
    only the first path returned, which the web container cannot
    read. The caller now receives all crops and saves them itself.
    """
    return jsonify({
        "status": "success",
        "success": True,
        "message": message,
        "mode": mode,
        "num_crops": len(crops),
        "crops": [
            {
                "index": i,
                "width": int(crop.shape[1]),
                "height": int(crop.shape[0]),
                "image": base64.b64encode(processor.encode_jpeg(crop)).decode('ascii'),
            }
            for i, crop in enumerate(crops)
        ],
    }), 200


def _process_upload(field_names, forced_ext=None):
    """Shared upload handling for /process* endpoints.

    Accepts the historical field names ('image', 'scan', 'pdf',
    'tiff', 'file') so older clients keep working, plus a 'mode'
    form field: 'single' (first crop) or 'multi' (default, every
    photo on every page).
    """
    file = None
    for name in field_names:
        if name in request.files and request.files[name].filename:
            file = request.files[name]
            break
    if file is None:
        return _error(
            "No file provided",
            f"Expected a multipart file field named one of: {', '.join(field_names)}",
            400,
        )
    mode = request.form.get('mode', 'multi')
    ext = forced_ext or Path(file.filename).suffix.lstrip('.')
    try:
        crops = processor.batch_process(file.read(), ext, mode=mode)
    except ValueError as e:
        return _error("Could not process file", str(e), 400)
    except Exception as e:
        logger.exception("Processing failed for %s", file.filename)
        return _error("Processing failed", f"{type(e).__name__}: {e}", 500)
    if not crops:
        return _error(
            "No photo detected",
            "No photo contour found in the uploaded file. "
            "Check the scan contrast, or crop manually in single mode.",
            404,
        )
    return _crops_response(crops, mode, f"{len(crops)} photo(s) extracted")


@app.route('/process', methods=['POST'])
def process_image():
    """Process one image (single or multi-photo scan)."""
    return _process_upload(['image', 'scan', 'file'])


@app.route('/process-pdf', methods=['POST'])
def process_pdf():
    """Process a (multipage) PDF, every photo on every page."""
    return _process_upload(['pdf', 'file'], forced_ext='pdf')


@app.route('/process-tiff', methods=['POST'])
def process_tiff():
    """Process a (multipage) TIFF, every photo on every page."""
    return _process_upload(['tiff', 'file'], forced_ext='tiff')


@app.route('/process-batch', methods=['POST'])
def process_batch():
    """Process any supported input: image, PDF or TIFF.

    mode=multi (default) returns one crop per detected photo;
    mode=single returns only the first.
    """
    return _process_upload(['file', 'image', 'scan'])


@app.route('/approved-crops', methods=['GET'])
def get_approved_crops():
    """Get list of approved crops"""
    return jsonify({
        "total_detected": len(validation_state['crops']),
        "approved_count": len(validation_state['approved']),
        "modified_indices": list(validation_state['modifications'].keys())
    })

if __name__ == '__main__':
    app.run(host='0.0.0.0', port=5000)
