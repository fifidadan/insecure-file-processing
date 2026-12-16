import { createWriteStream } from 'node:fs';
import { mkdir, mkdtemp, realpath, rm } from 'node:fs/promises';
import path from 'node:path';
import { pipeline } from 'node:stream/promises';
import yauzl from 'yauzl';
import { ArchiveError, isDirectory, resolveEntryPath } from './entry-path.js';

const maxEntries = 128;
const maxUncompressedBytes = 16 * 1024 * 1024;

async function planExtraction(archive, root) {
  if (archive.entryCount > maxEntries) {
    throw new ArchiveError('The archive has too many entries.', 413);
  }

  const plan = [];
  const paths = new Set();
  let uncompressedBytes = 0;
  try {
    for await (const entry of archive.eachEntry()) {
      const { destination, relative } = resolveEntryPath(root, entry.fileName);
      const directory = isDirectory(entry);
      const pathKey = relative.normalize('NFC').toLowerCase();
      if (paths.has(pathKey)) {
        throw new ArchiveError('The archive contains duplicate entry paths.');
      }
      paths.add(pathKey);
      if (entry.isEncrypted() || (directory && entry.uncompressedSize !== 0)) {
        throw new ArchiveError('The archive contains an unsupported entry.');
      }
      uncompressedBytes += entry.uncompressedSize;
      if (!Number.isSafeInteger(uncompressedBytes) || uncompressedBytes > maxUncompressedBytes) {
        throw new ArchiveError('The archive exceeds the expanded size limit.', 413);
      }
      plan.push({ entry, destination, relative, directory });
    }
    return plan;
  } catch (error) {
    if (error instanceof ArchiveError) throw error;
    throw new ArchiveError('The archive contains an invalid ZIP entry.', 422, { cause: error });
  }
}

async function writeEntry(archive, item) {
  if (item.directory) {
    await mkdir(item.destination, { recursive: true, mode: 0o700 });
    return;
  }

  await mkdir(path.dirname(item.destination), { recursive: true, mode: 0o700 });
  let readable;
  try {
    readable = await archive.openReadStreamPromise(item.entry);
    await pipeline(readable, createWriteStream(item.destination, { flags: 'wx', mode: 0o600 }));
  } catch (error) {
    if (!error.code || error.code.startsWith('Z_') || error.code === 'EEXIST') {
      throw new ArchiveError('An archive entry could not be extracted.', 422, { cause: error });
    }
    throw error;
  }
}

export async function extractZip(buffer, outputDirectory) {
  let archive;
  try {
    archive = await yauzl.fromBufferPromise(buffer, {
      autoClose: false,
      strictFileNames: true,
      validateEntrySizes: true
    });
  } catch (error) {
    throw new ArchiveError('The request does not contain a readable ZIP archive.', 422, { cause: error });
  }

  let jobDirectory;
  try {
    await mkdir(outputDirectory, { recursive: true, mode: 0o700 });
    const outputRoot = await realpath(outputDirectory);
    jobDirectory = await mkdtemp(path.join(outputRoot, 'archive-'));
    const plan = await planExtraction(archive, jobDirectory);
    for (const item of plan) {
      await writeEntry(archive, item);
    }

    return {
      folder: path.basename(jobDirectory),
      files: plan.filter(item => !item.directory).map(item => item.relative)
    };
  } catch (error) {
    if (jobDirectory) await rm(jobDirectory, { recursive: true, force: true });
    if (error.code === 'ENOTDIR' || error.code === 'EISDIR') {
      throw new ArchiveError('Archive entries conflict on a file or directory path.', 422, { cause: error });
    }
    throw error;
  } finally {
    archive.close();
  }
}
