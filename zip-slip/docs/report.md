# 5. Vulnerability analysis — Zip Slip

## Scope and reference application

The study concerns one server-side operation that receives and extracts ZIP archives. The reference is the Serhatcck Node.js and Express example at commit `fd1a201`. A static review of `app.js` shows that the program derives a destination from an archive entry name and then writes to that destination without checking whether it remains inside the extraction directory. The potential impact is a write outside the intended directory within the permissions of the process. The weakness maps to CWE-22.

Evidence for the reference application consists of static source review. The baseline runtime result and a CVSS score are pending. A CVSS assessment requires documented access conditions, process privileges, and justified impact metrics for the assessed application.

## Mitigation implementation

The team's independently written implementation uses Node.js 24, Express 5.3.0, and yauzl 3.4.0. It checks each entry's path and file type before writing archive contents. After resolving the destination, it verifies that the destination is inside the intended extraction directory. Entries representing links or special files are rejected. Each upload gets a fresh directory, ordinary files are created exclusively, and the application's temporary output is removed if extraction fails. Docker Compose binds the service to loopback, and the container runs as a non-root user.

## Verification

| Check | Method | Result |
|---|---|---|
| Normal ZIP with a nested file and a binary file | HTTP integration test with byte comparison | Passed |
| Disallowed paths and symbolic-link metadata | Direct tests of the validator | Passed |
| Concurrent uploads | Two simultaneous HTTP requests | Passed with separate output directories |
| Unreadable ZIP data | Direct extraction and HTTP request | Rejected with no extracted files |
| Docker build and normal extraction | Local image build and HTTP check in a disposable container | Built successfully. The lab page returned HTTP 200 and extraction returned HTTP 201 with both expected files. The process used UID 1000 and Node.js 24.24.0. |

For Figure 5, use a diagram or excerpt labeled as a static analysis of the reference code. For Figure 6, capture the results of the validator tests and the normal ZIP upload. If the baseline dynamic PoC is required separately, confirm the evidence format with the instructor.

## References

- [Reference commit](https://github.com/Serhatcck/zip-slip/commit/fd1a201f90e5b8fa01ff5cb958ab20be74828e0d)
- [MITRE CWE-22](https://cwe.mitre.org/data/definitions/22.html)
- [FIRST CVSS 4.0 Calculator](https://www.first.org/cvss/calculator/4.0)
