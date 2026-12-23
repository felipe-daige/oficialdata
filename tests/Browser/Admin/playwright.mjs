import { createRequire } from 'node:module';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { raiz } from '../../Frontend/support/caminhos.mjs';

const require = createRequire(import.meta.url);
const modulePath = process.env.ADMIN_PLAYWRIGHT_MODULE || process.env.PLAYWRIGHT_MODULE ||
    require.resolve('playwright', {
        paths: [raiz, join(raiz, 'video'), join(raiz, 'video-demo'), '/var/www/html/oficialdata/video'],
    });
const loaded = await import(modulePath.startsWith('file:') ? modulePath : pathToFileURL(modulePath).href);
export const chromium = loaded.chromium || loaded.default?.chromium;
if (!chromium) throw new Error('O módulo informado não exporta o Chromium do Playwright.');
