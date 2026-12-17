"""Automated security and functional regression tests for the mitigated CWE-434 service."""

from __future__ import annotations

import base64
import http.client
import os
import re
import unittest
import urllib.parse

DEFAULT_BASE_URL = "http://127.0.0.1:8083"

# Valid 1x1 transparent PNG (67 bytes)
VALID_PNG = (
    b"\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01\x00\x00\x00\x01"
    b"\x08\x06\x00\x00\x00\x1f\x15\xc4\x89\x00\x00\x00\nIDATx\x9cc\x00\x01"
    b"\x00\x00\x05\x00\x01\r\n-\xb4\x00\x00\x00\x00IEND\xaeB`\x82"
)

# Valid 1x1 GIF89a (42 bytes)
VALID_GIF = base64.b64decode(
    "R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7"
)

# Valid 1x1 JPEG (160 bytes)
VALID_JPEG = base64.b64decode(
    "/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsK"
    "CwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/wAALCAABAAEBAREA/8QAFAABAAAAAAAA"
    "AAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q=="
)

# Harmless non-image text stub used to test rejection of executable script types
BENIGN_PHP_STUB = b"<?php echo 'NOT_AN_IMAGE'; ?>\n"

STORED_LINK_RE = re.compile(r"/file\.php\?name=([a-f0-9]{32}\.(?:jpg|png|gif))")


def parse_target() -> tuple[str, int]:
    raw_url = os.environ.get("MITIGATED_URL", DEFAULT_BASE_URL)
    parsed = urllib.parse.urlparse(raw_url)
    host = parsed.hostname or "127.0.0.1"
    port = parsed.port or (443 if parsed.scheme == "https" else 80)
    return host, port


def send_request(
    method: str,
    path: str,
    body: bytes | None = None,
    headers: dict[str, str] | None = None,
) -> tuple[int, dict[str, str], bytes]:
    host, port = parse_target()
    conn = http.client.HTTPConnection(host, port, timeout=10)
    try:
        conn.request(method, path, body=body, headers=headers or {})
        response = conn.getresponse()
        data = response.read()
        resp_headers = {k.lower(): v for k, v in response.getheaders()}
        return response.status, resp_headers, data
    finally:
        conn.close()


def build_multipart(
    field: str,
    filename: str,
    content_type: str,
    content: bytes,
    boundary: str = "----MitigatedUploadTestBoundary9876",
) -> tuple[bytes, dict[str, str]]:
    parts = [
        f"--{boundary}\r\n".encode("utf-8"),
        f'Content-Disposition: form-data; name="{field}"; filename="{filename}"\r\n'.encode(
            "utf-8"
        ),
        f"Content-Type: {content_type}\r\n\r\n".encode("utf-8"),
        content,
        f"\r\n--{boundary}--\r\n".encode("utf-8"),
    ]
    return b"".join(parts), {"Content-Type": f"multipart/form-data; boundary={boundary}"}


class MitigatedFileUploadTests(unittest.TestCase):
    """Verify CWE-434 controls and legitimate image upload functionality."""

    def test_index_renders_upload_form(self) -> None:
        status, headers, body = send_request("GET", "/")
        text = body.decode("utf-8", errors="replace")
        self.assertEqual(status, 200)
        self.assertIn('action="/upload.php"', text)
        self.assertIn("text/html", headers.get("content-type", ""))
        self.assertEqual(headers.get("server"), "Apache")
        self.assertNotIn("x-powered-by", headers)

    def test_accepts_valid_png_with_random_name_and_security_headers(self) -> None:
        payload, headers = build_multipart("file", "sample.png", "image/png", VALID_PNG)
        status, _, body = send_request("POST", "/upload.php", payload, headers)
        text = body.decode("utf-8", errors="replace")

        self.assertEqual(status, 201, text)
        match = STORED_LINK_RE.search(text)
        self.assertIsNotNone(match, f"Expected randomized /file.php link in: {text}")
        stored_name = match.group(1)
        self.assertTrue(stored_name.endswith(".png"))
        self.assertNotEqual(stored_name, "sample.png")

        dl_status, dl_headers, dl_body = send_request("GET", f"/file.php?name={stored_name}")
        self.assertEqual(dl_status, 200)
        self.assertEqual(dl_body, VALID_PNG)
        self.assertEqual(dl_headers.get("content-type"), "image/png")
        self.assertEqual(dl_headers.get("x-content-type-options"), "nosniff")
        self.assertEqual(
            dl_headers.get("content-security-policy"),
            "default-src 'none'; sandbox",
        )

        # HEAD must return headers with empty body
        head_status, head_headers, head_body = send_request("HEAD", f"/file.php?name={stored_name}")
        self.assertEqual(head_status, 200)
        self.assertEqual(head_body, b"")
        self.assertEqual(head_headers.get("content-type"), "image/png")

        # Index lists the stored filename safely
        _, _, index_body = send_request("GET", "/")
        self.assertIn(stored_name, index_body.decode("utf-8", errors="replace"))

    def test_accepts_valid_gif_and_jpeg(self) -> None:
        cases = [
            ("pixel.gif", "image/gif", VALID_GIF, ".gif", "image/gif"),
            ("photo.jpeg", "image/jpeg", VALID_JPEG, ".jpg", "image/jpeg"),
        ]
        for filename, sent_mime, raw_bytes, expected_ext, expected_mime in cases:
            with self.subTest(filename=filename):
                payload, headers = build_multipart("file", filename, sent_mime, raw_bytes)
                status, _, body = send_request("POST", "/upload.php", payload, headers)
                text = body.decode("utf-8", errors="replace")
                self.assertEqual(status, 201, text)

                match = STORED_LINK_RE.search(text)
                self.assertIsNotNone(match, text)
                stored_name = match.group(1)
                self.assertTrue(stored_name.endswith(expected_ext))

                dl_status, dl_headers, dl_body = send_request(
                    "GET", f"/file.php?name={stored_name}"
                )
                self.assertEqual(dl_status, 200)
                self.assertEqual(dl_body, raw_bytes)
                self.assertEqual(dl_headers.get("content-type"), expected_mime)

    def test_rejects_php_extension_with_spoofed_image_mime(self) -> None:
        payload, headers = build_multipart("file", "Test3.php", "image/png", BENIGN_PHP_STUB)
        status, _, body = send_request("POST", "/upload.php", payload, headers)
        self.assertEqual(status, 415)
        self.assertIsNone(STORED_LINK_RE.search(body.decode("utf-8", errors="replace")))

        # Must not exist under webroot /uploads/
        direct_status, _, _ = send_request("GET", "/uploads/Test3.php")
        self.assertEqual(direct_status, 404)

    def test_rejects_non_image_bytes_with_png_extension(self) -> None:
        payload, headers = build_multipart("file", "Test3.png", "image/png", BENIGN_PHP_STUB)
        status, _, body = send_request("POST", "/upload.php", payload, headers)
        self.assertEqual(status, 415)
        self.assertIsNone(STORED_LINK_RE.search(body.decode("utf-8", errors="replace")))

    def test_rejects_php_extension_with_valid_png_bytes(self) -> None:
        payload, headers = build_multipart("file", "poly.php", "image/png", VALID_PNG)
        status, _, body = send_request("POST", "/upload.php", payload, headers)
        self.assertEqual(status, 415)
        self.assertIsNone(STORED_LINK_RE.search(body.decode("utf-8", errors="replace")))

    def test_rejects_extension_and_content_mime_mismatch(self) -> None:
        payload, headers = build_multipart("file", "mismatch.png", "image/png", VALID_GIF)
        status, _, body = send_request("POST", "/upload.php", payload, headers)
        self.assertEqual(status, 415)
        self.assertIsNone(STORED_LINK_RE.search(body.decode("utf-8", errors="replace")))

    def test_rejects_magic_byte_gif_header_with_invalid_image_structure(self) -> None:
        # Passes extension allowlist + finfo(FILEINFO_MIME_TYPE) as image/gif;
        # must be rejected by structural image validation (getimagesize + GD decode).
        for stub_name, stub_bytes in (
            ("fake.gif", b"GIF89a" + BENIGN_PHP_STUB),
            ("fake1x1.gif", b"GIF89a\x01\x00\x01\x00" + BENIGN_PHP_STUB),
        ):
            with self.subTest(stub_name=stub_name):
                payload, headers = build_multipart("file", stub_name, "image/gif", stub_bytes)
                status, _, body = send_request("POST", "/upload.php", payload, headers)
                text = body.decode("utf-8", errors="replace")
                self.assertEqual(status, 415)
                self.assertIn("failed server-side image validation", text)
                self.assertIsNone(STORED_LINK_RE.search(text))

    def test_file_endpoint_blocks_traversal_invalid_names_and_non_get(self) -> None:
        for bad_query in (
            "/file.php",
            "/file.php?name=",
            "/file.php?name=../../etc/passwd",
            "/file.php?name=../lab-marker.txt",
            "/file.php?name=Test3.php",
            "/file.php?name[]=00000000000000000000000000000000.png",
        ):
            with self.subTest(query=bad_query):
                status, _, _ = send_request("GET", bad_query)
                self.assertEqual(status, 400)

        missing_status, _, _ = send_request(
            "GET", "/file.php?name=00000000000000000000000000000000.png"
        )
        self.assertEqual(missing_status, 404)

        post_status, post_headers, _ = send_request(
            "POST", "/file.php?name=00000000000000000000000000000000.png"
        )
        self.assertEqual(post_status, 405)
        self.assertEqual(post_headers.get("allow"), "GET, HEAD")

    def test_enforces_http_method_empty_array_dotfile_and_size_limits(self) -> None:
        get_status, get_headers, _ = send_request("GET", "/upload.php")
        self.assertEqual(get_status, 405)
        self.assertEqual(get_headers.get("allow"), "POST")

        empty_status, _, _ = send_request(
            "POST", "/upload.php", b"", {"Content-Type": "application/x-www-form-urlencoded"}
        )
        self.assertEqual(empty_status, 400)

        arr_payload, arr_headers = build_multipart("file[]", "a.png", "image/png", VALID_PNG)
        arr_status, _, _ = send_request("POST", "/upload.php", arr_payload, arr_headers)
        self.assertEqual(arr_status, 400)

        for bad_name in (".", "..", ".hidden.png", "   "):
            with self.subTest(bad_name=bad_name):
                payload, headers = build_multipart("file", bad_name, "image/png", VALID_PNG)
                status, _, _ = send_request("POST", "/upload.php", payload, headers)
                self.assertEqual(status, 400)

        # >2 MiB upload triggers UPLOAD_ERR_INI_SIZE -> 413
        big22, h22 = build_multipart("file", "big.png", "image/png", VALID_PNG + b"\x00" * 2_200_000)
        s22, _, _ = send_request("POST", "/upload.php", big22, h22)
        self.assertEqual(s22, 413)

        # >3 MiB upload exceeds post_max_size (empties $_FILES/$_POST) -> 413
        big35, h35 = build_multipart("file", "huge.png", "image/png", VALID_PNG + b"\x00" * 3_500_000)
        s35, _, _ = send_request("POST", "/upload.php", big35, h35)
        self.assertEqual(s35, 413)

    def test_escapes_html_and_hides_direct_uploads_and_marker(self) -> None:
        xss_str = "<script>alert(1)</script>"
        payload, headers = build_multipart("file", f"{xss_str}.php", xss_str, BENIGN_PHP_STUB)
        status, _, body = send_request("POST", "/upload.php", payload, headers)
        text = body.decode("utf-8", errors="replace")
        self.assertEqual(status, 415)
        self.assertNotIn(xss_str, text)

        uploads_status, _, uploads_body = send_request("GET", "/uploads/")
        self.assertEqual(uploads_status, 404)
        self.assertNotIn(b"Apache/2.", uploads_body)

        marker_status, _, _ = send_request("GET", "/lab-marker.txt")
        self.assertEqual(marker_status, 404)


if __name__ == "__main__":
    unittest.main()
