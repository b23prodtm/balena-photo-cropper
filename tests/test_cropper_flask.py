#!/usr/bin/env python3
"""
Test suite for cropper/app.py Flask endpoints
Tests: /process, /process-pdf, /process-tiff
"""

import requests
import io
import json
import time
import os
import sys
from pathlib import Path

class CropperFlaskTest:
    def __init__(self, base_url="http://localhost:8080/cropper", timeout=30):
        self.base_url = base_url
        self.timeout = timeout
        self.results = []

    def log(self, status, message, details=""):
        """Log test result"""
        symbol = "✅" if status == "PASS" else "❌" if status == "FAIL" else "⚠️"
        print(f"{symbol} [{status}] {message}")
        if details:
            print(f"    {details}")
        self.results.append({"status": status, "message": message, "details": details})

    def check_health(self):
        """Check if Flask app is running"""
        print("\n🔍 Checking Flask app health...")
        try:
            response = requests.get(f"{self.base_url}/health", timeout=self.timeout)
            if response.status_code == 200:
                self.log("PASS", "Flask app is running")
                return True
            else:
                self.log("FAIL", f"Flask app returned {response.status_code}")
                return False
        except requests.exceptions.ConnectionError:
            self.log("FAIL", f"Cannot connect to {self.base_url}")
            print("\n   Make sure to run: docker-compose up -d")
            return False
        except Exception as e:
            self.log("FAIL", f"Connection error: {str(e)}")
            return False

    def test_process_jpeg(self, image_path="test_image.jpg"):
        """Test /process endpoint with JPEG"""
        print(f"\n📸 Testing /process with JPEG...")
        if not os.path.exists(image_path):
            self.log("SKIP", f"Image not found: {image_path}")
            return False

        try:
            with open(image_path, 'rb') as f:
                files = {'image': f}
                response = requests.post(
                    f"{self.base_url}/process",
                    files=files,
                    timeout=self.timeout
                )

            # Vérifiez le statut HTTP ET le champ "status" dans le JSON
            if response.status_code == 200:
                try:
                    data = response.json()
                    if data.get("status") == "success":
                        self.log("PASS", "/process request succeeded")
                        return True
                    else:
                        self.log("FAIL", f"/process returned non-success status: {data.get('status')}")
                        return False
                except json.JSONDecodeError:
                    self.log("FAIL", f"/process returned non-JSON response: {response.text}")
                    return False
            else:
                self.log("FAIL", f"/process returned HTTP {response.status_code}: {response.text}")
                return False

        except Exception as e:
            self.log("FAIL", f"/process request failed: {str(e)}")
            return False

    def test_process_pdf(self, pdf_path="test_document.pdf"):
        """Test /process-pdf endpoint with PDF"""
        print(f"\n📄 Testing /process-pdf...")
        if not os.path.exists(pdf_path):
            self.log("SKIP", f"PDF not found: {pdf_path}")
            return False

        try:
            with open(pdf_path, 'rb') as f:
                files = {'pdf': f}
                response = requests.post(
                    f"{self.base_url}/process-pdf",
                    files=files,
                    timeout=self.timeout
                )

            if response.status_code == 200:
                try:
                    data = response.json()
                    if data.get("status") == "success":
                        self.log("PASS", "/process-pdf request succeeded")
                        return True
                    else:
                        self.log("FAIL", f"/process-pdf returned non-success status: {data.get('status')}")
                        return False
                except json.JSONDecodeError:
                    self.log("FAIL", f"/process-pdf returned non-JSON response: {response.text}")
                    return False
            else:
                self.log("FAIL", f"/process-pdf returned HTTP {response.status_code}: {response.text}")
                return False

        except Exception as e:
            self.log("FAIL", f"/process-pdf request failed: {str(e)}")
            return False

    def test_process_tiff(self, tiff_path="test_image.tiff"):
        """Test /process-tiff endpoint with TIFF"""
        print(f"\n📊 Testing /process-tiff...")
        if not os.path.exists(tiff_path):
            self.log("SKIP", f"TIFF not found: {tiff_path}")
            return False

        try:
            with open(tiff_path, 'rb') as f:
                files = {'tiff': f}
                response = requests.post(
                    f"{self.base_url}/process-tiff",
                    files=files,
                    timeout=self.timeout
                )

            if response.status_code == 200:
                try:
                    data = response.json()
                    if data.get("status") == "success":
                        self.log("PASS", "/process-tiff request succeeded")
                        return True
                    else:
                        self.log("FAIL", f"/process-tiff returned non-success status: {data.get('status')}")
                        return False
                except json.JSONDecodeError:
                    self.log("FAIL", f"/process-tiff returned non-JSON response: {response.text}")
                    return False
            else:
                self.log("FAIL", f"/process-tiff returned HTTP {response.status_code}: {response.text}")
                return False

        except Exception as e:
            self.log("FAIL", f"/process-tiff request failed: {str(e)}")
            return False


    def _multi_photo_scan_bytes(self):
        """Synthetic scan: 4 photos on one page (2x2)."""
        from PIL import Image, ImageDraw
        img = Image.new('RGB', (1200, 900), color='white')
        draw = ImageDraw.Draw(img)
        for (x, y, color) in [(60, 60, 'lightblue'), (640, 60, 'lightgreen'),
                              (60, 480, 'lightyellow'), (640, 480, 'lightcoral')]:
            draw.rectangle([x, y, x + 500, y + 360], fill=color, outline='black', width=3)
        buf = io.BytesIO()
        img.save(buf, 'JPEG', quality=95)
        return buf.getvalue()

    def test_process_batch_multi_photo_scan(self):
        """Multi batch: one crop per photo on a single scanned page."""
        print("\n🗂️ Testing /process-batch multi-photo scan...")
        try:
            files = {'file': ('scan.jpg', self._multi_photo_scan_bytes(), 'image/jpeg')}
            response = requests.post(f"{self.base_url}/process-batch",
                                     files=files, data={'mode': 'multi'},
                                     timeout=self.timeout)
            data = response.json()
            crops = data.get('crops') or []
            if response.status_code == 200 and data.get('num_crops') == 4 and len(crops) == 4 \
                    and all(c.get('image') for c in crops):
                self.log("PASS", "/process-batch extracted 4 photos from one page")
                return True
            self.log("FAIL", f"/process-batch multi: HTTP {response.status_code}, "
                             f"num_crops={data.get('num_crops')}, body={response.text[:300]}")
            return False
        except Exception as e:
            self.log("FAIL", f"/process-batch multi failed: {e}")
            return False

    def test_process_batch_single_mode(self):
        """Single mode keeps only the first detected crop."""
        print("\n🖼️ Testing /process-batch single mode...")
        try:
            files = {'file': ('scan.jpg', self._multi_photo_scan_bytes(), 'image/jpeg')}
            response = requests.post(f"{self.base_url}/process-batch",
                                     files=files, data={'mode': 'single'},
                                     timeout=self.timeout)
            data = response.json()
            if response.status_code == 200 and data.get('num_crops') == 1:
                self.log("PASS", "/process-batch single returned 1 crop")
                return True
            self.log("FAIL", f"/process-batch single: HTTP {response.status_code}, "
                             f"num_crops={data.get('num_crops')}, body={response.text[:300]}")
            return False
        except Exception as e:
            self.log("FAIL", f"/process-batch single failed: {e}")
            return False

    def test_error_details(self):
        """Errors carry a user-readable detail, not a generic message."""
        print("\n⚠️ Testing detailed error responses...")
        cases = [
            ('unsupported type', {'file': ('notes.txt', b'hello', 'text/plain')}, 'Unsupported'),
            ('corrupt image', {'file': ('scan.jpg', b'not a jpeg', 'image/jpeg')}, 'decode'),
            ('missing file', None, 'multipart'),
        ]
        ok = True
        for name, files, needle in cases:
            try:
                response = requests.post(f"{self.base_url}/process-batch",
                                         files=files, timeout=self.timeout)
                data = response.json()
                detail = data.get('detail') or ''
                if response.status_code == 400 and needle.lower() in detail.lower():
                    self.log("PASS", f"error detail for {name}: {detail}")
                else:
                    self.log("FAIL", f"error detail for {name}: HTTP {response.status_code}, body={response.text[:300]}")
                    ok = False
            except Exception as e:
                self.log("FAIL", f"error detail for {name} failed: {e}")
                ok = False
        return ok

    def run_all_tests(self, test_dir="."):
        """Run all tests"""
        print("=" * 60)
        print("🧪 CROPPER FLASK TEST SUITE")
        print("=" * 60)

        original_dir = os.getcwd()
        if test_dir != ".":
            os.chdir(test_dir)

        try:
            if not self.check_health():
                return False

            time.sleep(1)  # Give server time to settle

            results = {
                '/process (JPEG)': self.test_process_jpeg(),
                '/process-pdf': self.test_process_pdf(),
                '/process-tiff': self.test_process_tiff(),
                '/process-batch multi-photo': self.test_process_batch_multi_photo_scan(),
                '/process-batch single': self.test_process_batch_single_mode(),
                'detailed errors': self.test_error_details(),
            }

            print("\n" + "=" * 60)
            print("📊 TEST SUMMARY")
            print("=" * 60)

            passed = sum(1 for v in results.values() if v)
            total = len(results)

            for test, result in results.items():
                status = "✅ PASS" if result else "❌ FAIL"
                print(f"{status} {test}")

            print(f"\nTotal: {passed}/{total} tests passed")

            if passed == total:
                print("\n🎉 All tests passed! Ready for Balena Cloud!")
                return True
            else:
                print(f"\n⚠️  {total - passed} test(s) failed")
                return False

        finally:
            os.chdir(original_dir)

if __name__ == "__main__":
    base_url = sys.argv[1] if len(sys.argv) > 1 else "http://localhost:8080/cropper"
    test_dir = sys.argv[2] if len(sys.argv) > 2 else "."

    tester = CropperFlaskTest(base_url)
    success = tester.run_all_tests(test_dir)

    sys.exit(0 if success else 1)