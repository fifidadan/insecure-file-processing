# Insecure File Processing in Web Applications

Network and Cyber Security — Group Project  
**Team:** Fidan Akhmedova · Stepan Muravev · Gafur Abdulin · Polina Krupenikova

This project investigates three server-side vulnerabilities in isolated Docker labs:

| # | Vulnerability | CWE | CVSS | Lab |
|---|---|---|---|---|
| 1 | Unrestricted file upload / RCE | CWE-434 | 9.8 Critical | PHP / Apache |
| 2 | XML External Entity (XXE) | CWE-611 | 6.5 Medium | OWASP WebGoat |
| 3 | Zip Slip (archive path traversal) | CWE-22 | 5.3 Medium | Node.js / Express |

Each lab has a vulnerable and mitigated configuration, manual testing, and automated tests.

## Repository Structure

```
file-upload/   # CWE-434 — PHP/Apache upload lab
xxe/           # CWE-611 — WebGoat XXE lab
zip-slip/      # CWE-22 — Node.js/Express extraction lab
docs/          # Report and supporting materials
```

## Quick Start

```bash
cd file-upload && docker compose up --build -d   # CWE-434 (:8082 / :8083)
cd zip-slip   && docker compose up --build -d   # CWE-22  (:3000)
# CWE-611: see xxe/README.md
```

All services bind to loopback only and use synthetic data.

## Automated Tests

```bash
python3 -m unittest discover -s file-upload/tests -v   # CWE-434: 11 tests
cd zip-slip && node --test                             # CWE-22: 7 tests
# CWE-611: JUnit 5 SecureXmlParserTest.java
```

## Demo Video

[URL pending]

## Key Takeaways

- Validate untrusted input on the server, never trust client MIME types.
- Disable DTD processing and external entities unconditionally.
- Enforce path containment before any archive extraction write.
- Match conclusions to collected evidence.

## Team

- **Fidan Akhmedova** — CWE-611 XXE lab, WebGoat, JUnit tests
- **Stepan Muravev** — CWE-434 upload lab, Python tests
- **Gafur Abdulin** — CWE-22 Zip Slip lab, Node tests
- **Polina Krupenikova** — Report consolidation, repository review, demo assembly

---

And here are short `README.md` files for each lab folder:

### `file-upload/README.md`
```markdown
# CWE-434 — Unrestricted File Upload

PHP/Apache upload lab in Docker.

- Vulnerable: http://127.0.0.1:8082
- Mitigated: http://127.0.0.1:8083

Vulnerable handler validates only client MIME. Mitigated version adds extension allowlist, finfo magic bytes, GD decoding, random names, storage outside DocumentRoot, disabled PHP execution, and static delivery with nosniff/CSP.

Run:
docker compose up --build -d

Tests:
python3 -m unittest discover -s tests -v   # 11/11
```

### `xxe/README.md`
```markdown
# CWE-611 — XML External Entity (XXE)

OWASP WebGoat Simple XXE lab.

- Vulnerable: http://localhost:8080/WebGoat
- Mitigated: http://localhost:8081/WebGoat

Mitigation: unconditional DTD disabling and external entity restrictions in `CommentsCache.parseXml`.

Files:
- mitigation/webgoat-xxe-fix.patch
- tests/SecureXmlParserTest.java   # 4/4 passed
```

### `zip-slip/README.md`
```markdown
# CWE-22 — Zip Slip

Custom Node.js/Express extraction lab using yauzl.

- Service: http://127.0.0.1:3000

Mitigation: resolved destination containment via `path.relative`, pre-write validation, exclusive creation, isolated output directories, non-root user, input limits.

Run:
docker compose up --build -d

Tests:
node --test   # 7/7
```
