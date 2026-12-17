# Unrestricted File Upload (CWE-434)

This PHP and Apache Docker environment demonstrates **Unrestricted Upload of File with Dangerous Type (CWE-434)** and verifies a defense-in-depth mitigation through side-by-side vulnerable and hardened containers plus automated regression tests.

## Run locally

Start both services from this directory:

```bash
docker compose up --build -d
```

| Instance | Local URL | Storage path | Role |
| --- | --- | --- | --- |
| Vulnerable | [http://127.0.0.1:8082](http://127.0.0.1:8082) | `/var/www/html/uploads/` | Baseline trusting client `$_FILES['file']['type']` |
| Mitigated | [http://127.0.0.1:8083](http://127.0.0.1:8083) | `/var/www/uploads/` (outside `DocumentRoot`) | Hardened upload validation and static delivery |

Run the automated security and regression test suite against the mitigated service (requires Python 3, standard library only):

```bash
python3 -m unittest discover -s tests -v
```

To inspect stored files or stop and remove both containers:

```bash
docker compose exec vulnerable ls -la /var/www/html/uploads
docker compose exec mitigated ls -la /var/www/uploads
docker compose down
```

## Root cause (vulnerable baseline)

The upload handler in [vulnerable/src/upload.php](vulnerable/src/upload.php) checks only the client-supplied `Content-Type` header (`$_FILES['file']['type']`) against `image/jpeg`, `image/png`, and `image/gif`. It does not enforce an extension allowlist or inspect file bytes, and writes accepted files under their client-supplied basename inside `/var/www/html/uploads/`, where Apache executes `.php` scripts via `mod_php`.

## Mitigation controls

The hardened service in `mitigated/` applies layered server-side controls in [mitigated/src/upload.php](mitigated/src/upload.php), [mitigated/src/file.php](mitigated/src/file.php), and [mitigated/apache-lab.conf](mitigated/apache-lab.conf):

| Control | Implementation | Purpose |
| --- | --- | --- |
| Extension allowlist | `ALLOWED_EXTENSION_TO_MIME` (`jpg`, `jpeg`, `png`, `gif`); client `$_FILES['file']['type']` ignored | Reject `.php` and other executable extensions |
| Server-side MIME check | `finfo(FILEINFO_MIME_TYPE)` + extension-to-MIME consistency check | Verify file magic bytes instead of client headers |
| Image structure check | `getimagesize()` (dimension bounds + MIME agreement) + full GD decode (`imagecreatefrom*`) | Reject disguised non-image payloads and magic-byte header spoofing |
| Randomized filenames | `bin2hex(random_bytes(16)) . '.' . $canonicalExt` | Remove user control over stored names and prevent overwrites |
| Non-executable storage | `/var/www/uploads` outside `DocumentRoot` + Apache `php_flag engine off` & `Require all denied` | Prevent direct web access and PHP execution |
| Safe static delivery | `file.php?name=<32-hex>.<ext>` using `readfile()`, `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; sandbox` | Serve legitimate images safely without traversal or MIME-sniffing |

## Automated tests

Eleven `unittest` cases in [tests/test_file_upload.py](tests/test_file_upload.py) verify:
- Legitimate PNG, GIF, and JPEG uploads succeed (`201`), receive randomized hex filenames, and download via `/file.php?name=...` with exact bytes and security headers.
- Disguised `.php` files with spoofed `image/png`, non-image bytes renamed to `.png`, valid PNG bytes with `.php` extension, extension/content mismatches, and spoofed `GIF89a` magic-byte stubs are rejected (`415`).
- Path traversal and malformed queries on `/file.php` return `400`/`404`/`405`; HTTP method, empty/array, dotfile/whitespace, HTML-escaping, and 2 MiB size limits are enforced.

## Safety boundaries

- Both containers bind exclusively to loopback (`127.0.0.1:8082` and `127.0.0.1:8083`).
- No host filesystem bind-mounts and `no-new-privileges:true`.
- Apache workers run as `www-data`; application code is `root:root` (`0644`); directory listing is disabled (`Options -Indexes`, `AllowOverride None`); uploads are capped at 2 MiB.

## Repository layout

```text
file-upload/
├── compose.yaml
├── README.md
├── tests/
│   └── test_file_upload.py
├── vulnerable/
└── mitigated/
```
