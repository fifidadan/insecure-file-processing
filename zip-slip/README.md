# NCS Zip Slip lab

This Node.js and Express lab demonstrates secure ZIP extraction for the team's CWE-22 section. The public Serhatcck example is the reference for code analysis. This application uses an independently written extractor.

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

## Extraction rules

- The app validates archive entry paths before writing the first file. It rejects absolute and parent-relative paths, unsafe path components, symbolic links, and special files.
- Each request gets a fresh output directory. File creation is exclusive, and a failed extraction removes its output directory.
- An upload may contain at most 4 MiB of ZIP data, 128 entries, and 16 MiB of expanded data. The lab has one ZIP-processing route. The public web directory contains only the lab page and its static assets.
- Unit tests check the extraction path rules directly. The HTTP test uses the ordinary sample archive, verifies file contents, and checks that two simultaneous requests use separate directories.

## Project notes

- [English report draft](docs/report.md)
- [Demo outline](docs/demo.md)
- [Reference application and commit](https://github.com/Serhatcck/zip-slip/commit/fd1a201f90e5b8fa01ff5cb958ab20be74828e0d)
- [MITRE CWE-22](https://cwe.mitre.org/data/definitions/22.html)
