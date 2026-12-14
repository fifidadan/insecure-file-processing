import assert from 'node:assert/strict';
import { once } from 'node:events';
import { mkdtemp, readFile, readdir, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { test } from 'node:test';
import { createApp } from '../src/app.js';
import { extractZip } from '../src/archive.js';

const fixtureUrl = new URL('../fixtures/normal.zip', import.meta.url);

test('extracts a normal archive through HTTP and keeps concurrent jobs separate', async t => {
  const outputRoot = await mkdtemp(path.join(tmpdir(), 'ncs-zip-test-'));
  t.after(() => rm(outputRoot, { recursive: true, force: true }));

  const server = createApp(outputRoot).listen(0, '127.0.0.1');
  t.after(() => new Promise((resolve, reject) => {
    server.close(error => error ? reject(error) : resolve());
  }));
  await once(server, 'listening');
  const baseUrl = 'http://127.0.0.1:' + server.address().port;
  const normalZip = await readFile(fixtureUrl);
  const request = {
    method: 'POST',
    headers: { 'Content-Type': 'application/zip' },
    body: normalZip
  };

  const homepage = await fetch(baseUrl);
  assert.equal(homepage.status, 200);
  assert.match(await homepage.text(), /ZIP extraction lab/);

  const responses = await Promise.all([
    fetch(baseUrl + '/extract', request),
    fetch(baseUrl + '/extract', request)
  ]);
  for (const response of responses) {
    assert.equal(response.status, 201);
  }
  const [first, second] = await Promise.all(responses.map(response => response.json()));
  assert.notEqual(first.folder, second.folder);
  for (const result of [first, second]) {
    assert.deepEqual(result.files, ['docs/readme.txt', 'bytes.bin']);
    assert.equal(await readFile(path.join(outputRoot, result.folder, 'docs', 'readme.txt'), 'utf8'),
      'NCS ZIP extraction example.\n');
    assert.deepEqual(await readFile(path.join(outputRoot, result.folder, 'bytes.bin')),
      Buffer.from([0, 0x7f, 0x80, 0xff]));
  }

  const plainText = await fetch(baseUrl + '/extract', { method: 'POST', body: 'plain text' });
  assert.equal(plainText.status, 415);
  await plainText.json();
  const unreadableZip = await fetch(baseUrl + '/extract', { ...request, body: 'unreadable ZIP' });
  assert.equal(unreadableZip.status, 422);
  assert.equal(typeof (await unreadableZip.json()).error, 'string');
  assert.deepEqual((await readdir(outputRoot)).sort(), [first.folder, second.folder].sort());
});

test('returns an archive error and leaves the output directory empty for invalid ZIP data', async t => {
  const outputRoot = await mkdtemp(path.join(tmpdir(), 'ncs-zip-test-'));
  t.after(() => rm(outputRoot, { recursive: true, force: true }));

  await assert.rejects(extractZip(Buffer.from('invalid ZIP'), outputRoot), { status: 422 });
  assert.deepEqual(await readdir(outputRoot), []);
});
