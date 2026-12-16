import assert from 'node:assert/strict';
import path from 'node:path';
import { test } from 'node:test';
import {
  ArchiveError, assertDestinationInsideRoot, isDirectory, resolveEntryPath
} from '../src/entry-path.js';

const root = path.resolve('sample-extraction-root');

test('allows a resolved destination inside the extraction root', () => {
  const destination = path.join(root, 'docs', 'readme.txt');
  assert.doesNotThrow(() => assertDestinationInsideRoot(root, destination));
});

test('blocks a resolved destination in a sibling of the extraction root', () => {
  const destination = path.join(root + '-other', 'readme.txt');
  assert.throws(() => assertDestinationInsideRoot(root, destination), {
    message: 'The archive contains a path outside the extraction directory.',
    status: 422
  });
});

test('accepts a relative path with nested directories and a directory entry', () => {
  assert.deepEqual(resolveEntryPath(root, 'docs/read me.txt'), {
    destination: path.join(root, 'docs', 'read me.txt'),
    relative: 'docs/read me.txt'
  });
  assert.equal(resolveEntryPath(root, 'docs/').relative, 'docs');
});

test('rejects names that cannot safely identify a file inside the root', () => {
  const invalidNames = [
    '.', '..', '/readme.txt', 'docs//readme.txt', 'docs/.',
    'C:readme.txt', 'docs\\readme.txt', 'NUL.txt', 'CON .txt', 'CONIN$',
    'ends-with-space '
  ];
  for (const name of invalidNames) {
    assert.throws(() => resolveEntryPath(root, name), ArchiveError, name);
  }
});

test('rejects symbolic links and accepts regular file and directory metadata', () => {
  assert.throws(
    () => isDirectory({ fileName: 'link', externalFileAttributes: 0o120000 << 16 }),
    ArchiveError
  );
  assert.equal(isDirectory({ fileName: 'docs/', externalFileAttributes: 0 }), true);
  assert.equal(isDirectory({ fileName: 'notes.txt', externalFileAttributes: 0o100000 << 16 }), false);
});
