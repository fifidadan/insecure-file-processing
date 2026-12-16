# NCS Zip Slip lab

This Node.js and Express lab demonstrates a defense against Zip Slip (CWE-22) during server-side ZIP extraction.

## Run locally

With Docker Desktop running, start the lab from this directory.

```powershell
docker compose up --build
```

Open [the lab on port 3000](http://127.0.0.1:3000). Select `fixtures/normal.zip` and click **Extract archive**. The page reports the output directory name and the two extracted file names. Docker stores the extracted files inside the container at `/app/data`. To inspect them and then remove the lab container, use the following commands.

```powershell
docker compose exec zip-slip ls -R /app/data
docker compose down
```

For a native run, use Node.js 24 and pnpm 11.25.0. The native server listens on loopback and stores extracted files in `data/` by default.

```powershell
pnpm install --frozen-lockfile --ignore-scripts
pnpm test
pnpm start
```

## Vulnerability and severity

The lab uses an independently written ZIP extractor. Its `POST /extract` route accepts ZIP uploads and gives each upload its own output directory. Zip Slip occurs when an extractor derives file destinations from archive entry names without enforcing that directory boundary. A misplaced write can create a file wherever the extraction process has write permission. [Upload route](src/app.js#L20) · [MITRE CWE-22](https://cwe.mitre.org/data/definitions/22.html)

The modeled scenario has a **CVSS v3.1 base score of 5.3 (Medium)**. It assumes a network-reachable upload route with ineffective destination validation and exclusive file creation. The impact is limited to creating new files in service-writable locations outside the directory assigned to the upload. The Docker lab used for verification binds to loopback. [FIRST calculator](https://www.first.org/cvss/calculator/3.1#CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:L/A:N)

```text
CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:N/I:L/A:N
```

| Metrics | Rationale |
| --- | --- |
| `AV:N/AC:L/PR:N/UI:N` | The scenario assumes direct HTTP access without a login, special conditions outside the uploader's control, or another user's participation. |
| `S:U` | The affected files are under the same security authority as the extraction service. |
| `C:N/I:L/A:N` | Creating files outside the upload directory affects integrity. The scenario assumes no disclosure or service interruption. |

## Extraction rules

The extractor uses Node.js 24, Express 5.3.0, and yauzl 3.4.0. It validates each entry's name and type and resolves its destination against a fresh directory assigned to the upload. The `assertDestinationInsideRoot` helper checks the resolved path relative to that directory, including when a sibling directory shares its name prefix. The write loop starts after the full extraction plan passes validation. [Path validation](src/entry-path.js) · [Write loop](src/archive.js#L80)

- The extractor rejects absolute and parent-relative paths, unsafe path components, symbolic links, and special files.
- File creation is exclusive. A failed extraction removes the upload's output directory.
- Limits are 4 MiB of ZIP data, 128 entries, and 16 MiB of expanded data. The container runs as a non-root user, and the public directory serves the lab page and its static assets.

## Verification

Run the full suite with `node --test`. To show the two directory-boundary tests on their own, run the following command from `zip-slip/`.

```powershell
node --test --test-name-pattern "resolved destination" test/entry-path.test.js
```

| Check | Expected | Observed | Evidence |
| --- | --- | --- | --- |
| Docker startup | The lab responds on loopback port 3000 | HTTP 200 and Node.js 24.24.0 | [Terminal screenshot](docs/screenshots/01-docker.png) |
| Normal ZIP | Both files and their contents are preserved | The browser listed `docs/readme.txt` and `bytes.bin`. The HTTP test verified status 201 and exact file bytes. | [Browser result](docs/screenshots/02-normal-zip.jpg) · [HTTP test](test/extraction.test.js) |
| Destination inside the extraction root | The validator accepts the resolved path | Accepted | [Terminal screenshot](docs/screenshots/03-boundary-test.png) |
| Destination in a sibling directory | The validator rejects the resolved path even when the directory names share a prefix | Rejected with the expected error and status value 422 | [Terminal screenshot](docs/screenshots/03-boundary-test.png) |
| Validation before writes | The full extraction plan passes validation before file writes begin | Verified call order in source | [Path check in VS Code](docs/screenshots/04-validation-before-write.png) · [Write loop in source](src/archive.js#L80) |
| ZIP entry with a trailing space | The filename policy rejects the archive | HTTP 422 and the browser displayed the disallowed entry path message | [Browser result](docs/screenshots/05-rejected-filename.jpg) |
| Unreadable ZIP, parallel uploads, and entry types | Invalid data leaves no output, simultaneous uploads use separate directories, and links are rejected | Passed within the seven-test suite | [Extraction tests](test/extraction.test.js) · [Entry path tests](test/entry-path.test.js) |

The boundary tests exercise the same validator used by the extractor and perform no filesystem writes. The trailing-space sample exercises the filename policy.

## References

- [Serhatcck background example](https://github.com/Serhatcck/zip-slip/commit/fd1a201f90e5b8fa01ff5cb958ab20be74828e0d)
- [FIRST CVSS v3.1 specification](https://www.first.org/cvss/v3-1/specification-document)
