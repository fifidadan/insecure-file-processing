import { resolve } from 'node:path';
import { createApp } from './app.js';

const host = process.env.HOST ?? '127.0.0.1';
const port = Number(process.env.PORT ?? 3000);
const outputDirectory = resolve(process.env.EXTRACTION_ROOT ?? 'data');

createApp(outputDirectory).listen(port, host, () => {
  console.log('ZIP extraction lab listening on ' + host + ':' + port);
});
