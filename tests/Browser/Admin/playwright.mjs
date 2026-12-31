import { createRequire } from 'node:module';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { raiz } from '../../Frontend/support/caminhos.mjs';
import { vagaDeNavegador } from '../../Frontend/support/vaga.mjs';

const require = createRequire(import.meta.url);
const modulePath = process.env.ADMIN_PLAYWRIGHT_MODULE || process.env.PLAYWRIGHT_MODULE ||
    require.resolve('playwright', {
        paths: [raiz, join(raiz, 'video'), join(raiz, 'video-demo'), '/var/www/html/oficialdata/video'],
    });
const loaded = await import(modulePath.startsWith('file:') ? modulePath : pathToFileURL(modulePath).href);
export const chromium = loaded.chromium || loaded.default?.chromium;
if (!chromium) throw new Error('O módulo informado não exporta o Chromium do Playwright.');

// Todo teste abre o navegador leve, mesmo que peça outro por CHROMIUM_PATH ou executablePath. O leitor de
// PDF só existe no Chromium inteiro: esse teste pede channel "chromium". NAVEGADOR_COMPLETO=1 vale para todos.
const abrir = chromium.launch.bind(chromium);
chromium.launch = async (opcoes = {}) => {
    await vagaDeNavegador();
    const { executablePath, channel, ...resto } = opcoes;
    const completo = channel === 'chromium' || Boolean(process.env.NAVEGADOR_COMPLETO);
    const real = completo
        ? chromium.executablePath()
        : chromium.executablePath().replace(/chromium-(\d+)\/chrome-linux64\/chrome$/,
            'chromium_headless_shell-$1/chrome-headless-shell-linux64/chrome-headless-shell');
    return abrir({ ...resto, ...(completo && { channel: 'chromium' }), executablePath: join(raiz, 'scripts/agente/navegador'), env: { ...process.env, ...resto.env, NAVEGADOR_REAL: real } });
};
