# Unrestricted File Upload (CWE-434)

This PHP and Apache Docker lab provides an isolated local baseline for investigating Unrestricted File Upload (CWE-434).

## Run locally

Start the vulnerable service from this directory:

```bash
docker compose up --build -d
```

Open the lab at [http://127.0.0.1:8082](http://127.0.0.1:8082).
![alt text](image.png)

To inspect uploaded files inside the container or stop and remove the environment:

```bash
docker compose exec vulnerable ls -la /var/www/html/uploads
docker compose down
```

## Lab architecture

| Component | Details |
| --- | --- |
| Base image | `php:8.3-apache-bookworm` |
| Local bind address | `http://127.0.0.1:8082` |
| Upload form | `GET /` ([index.php](vulnerable/src/index.php)) |
| Upload endpoint | `POST /upload.php` (`multipart/form-data`, field `file`) ([upload.php](vulnerable/src/upload.php)) |
| Upload storage | `/var/www/html/uploads/` (inside Apache `DocumentRoot`) |
| Synthetic marker | `/var/www/lab-marker.txt` (outside `DocumentRoot`, readable by `www-data`) |

## Root cause (vulnerable baseline)

The upload handler in [upload.php](vulnerable/src/upload.php) trusts the client-supplied `Content-Type` header (`$_FILES['file']['type']`) against an allowlist (`image/jpeg`, `image/png`, `image/gif`) without validating the file extension or inspecting file content (magic bytes). Accepted files are stored with their original basename inside `/var/www/html/uploads/`, where Apache's default PHP handler executes `.php` files.

## Safety boundaries

- Bound exclusively to loopback (`127.0.0.1:8082:80`).
- No host filesystem bind-mounts and no privileged container mode (`no-new-privileges:true`).
- Apache worker processes run as `www-data`; application PHP files are owned by `root:root` (`0644`).
- Directory listing is disabled (`Options -Indexes`), upload size is capped at 2 MiB, and testing uses only the synthetic marker `/var/www/lab-marker.txt`.

## Next phase

A hardened (`mitigated`) service and regression checks will be added alongside `vulnerable/` in a subsequent phase.
