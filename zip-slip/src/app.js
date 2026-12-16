import { fileURLToPath } from 'node:url';
import express from 'express';
import { extractZip } from './archive.js';
import { ArchiveError } from './entry-path.js';

const publicDirectory = fileURLToPath(new URL('../public/', import.meta.url));

export function createApp(outputDirectory) {
  const app = express();
  app.disable('x-powered-by');
  app.use((_request, response, next) => {
    response.set({
      'Cache-Control': 'no-store',
      'Content-Security-Policy': "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; form-action 'none'; frame-ancestors 'none'; base-uri 'none'",
      'X-Content-Type-Options': 'nosniff'
    });
    next();
  });

  app.post('/extract', express.raw({ type: 'application/zip', limit: '4mb', inflate: false }),
    async (request, response) => {
      if (!request.is('application/zip')) {
        return response.status(415).json({ error: 'Send the archive as application/zip.' });
      }
      if (!Buffer.isBuffer(request.body) || request.body.length === 0) {
        return response.status(400).json({ error: 'Choose a ZIP archive to extract.' });
      }
      const result = await extractZip(request.body, outputDirectory);
      return response.status(201).json(result);
    });

  app.use(express.static(publicDirectory));
  app.use((error, _request, response, next) => {
    if (response.headersSent) return next(error);
    if (error instanceof ArchiveError) return response.status(error.status).json({ error: error.message });
    if (error.type === 'entity.too.large') {
      return response.status(413).json({ error: 'ZIP uploads are limited to 4 MiB.' });
    }
    if (error.type === 'encoding.unsupported') {
      return response.status(415).json({ error: 'Send the ZIP without HTTP compression.' });
    }
    if (error.status === 400) {
      return response.status(400).json({ error: 'The upload could not be read.' });
    }
    console.error(error);
    return response.status(500).json({ error: 'The archive could not be saved.' });
  });
  return app;
}
