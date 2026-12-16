import path from 'node:path';

const invalidCharacters = /[<>:"\\|?*\u0000-\u001f\u007f]/u;
const reservedName = /^(?:con|conin\$|conout\$|prn|aux|nul|com[1-9¹²³]|lpt[1-9¹²³])$/iu;

export class ArchiveError extends Error {
  constructor(message, status = 422, options) {
    super(message, options);
    this.status = status;
  }
}

export function resolveEntryPath(root, name) {
  const segments = name.replace(/\/$/u, '').split('/');
  for (const segment of segments) {
    const baseName = segment.split('.')[0].trimEnd();
    if (!segment || segment === '.' || segment === '..' ||
        invalidCharacters.test(segment) || /[. ]$/u.test(segment) ||
        reservedName.test(baseName)) {
      throw new ArchiveError('The archive contains a disallowed entry path.');
    }
  }

  const destination = path.resolve(root, ...segments);
  assertDestinationInsideRoot(root, destination);

  return { destination, relative: segments.join('/') };
}

export function assertDestinationInsideRoot(root, destination) {
  const relative = path.relative(root, destination);
  if (!relative || relative === '..' || relative.startsWith('..' + path.sep) ||
      path.isAbsolute(relative)) {
    throw new ArchiveError('The archive contains a path outside the extraction directory.');
  }
}

export function isDirectory(entry) {
  const fileType = (entry.externalFileAttributes >>> 16) & 0o170000;
  if (fileType !== 0 && fileType !== 0o040000 && fileType !== 0o100000) {
    throw new ArchiveError('The archive contains a link or special file.');
  }

  return fileType === 0o040000 ||
    (entry.externalFileAttributes & 0x10) !== 0 ||
    entry.fileName.endsWith('/');
}
