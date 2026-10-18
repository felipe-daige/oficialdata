import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const database = 'oficialdata_test_cndufs_20261018';
let php = readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url), 'utf8').replaceAll("'oficialdata_test'", `'${database}'`);
php = php.slice(0, php.indexOf('echo json_encode(compact(')) + `
$states = ['PR' => 'processando', 'SC' => 'pendente', 'SP' => 'concluido', 'MG' => 'erro', 'AC' => 'indisponivel'];
$renderCards = function ($states) {
    $cndUfs = ['itens' => []];
    foreach ($states as $uf => $state) {
        $cndUfs['itens'][] = ['uf' => $uf, 'nome' => App\\Support\\Uf::nome($uf), 'marca' => App\\Support\\Consultas\\MarcaCnd::para('cnd_estadual', ['uf' => $uf]),
            'estado' => $state, 'label' => ['processando' => 'Em processamento', 'pendente' => 'Na fila', 'concluido' => 'Consulta concluída', 'erro' => 'Falha na consulta', 'indisponivel' => 'Não consultada'][$state],
            'total' => $state === 'indisponivel' ? 0 : 1, 'processados' => in_array($state, ['concluido', 'erro']) ? 1 : 0,
            'detalhe' => $state === 'indisponivel' ? 'Origem indisponível. Sem cobrança.' : null,
            'url' => $state === 'indisponivel' ? null : '/app/consulta/lote/'.(9000 + array_search($uf, App\\Support\\Uf::TODAS)), 'atual' => $uf === 'PR'];
    }
    return view('autenticado.consulta.partials._cnd-multiuf-cards', compact('cndUfs'))->render();
};
$cards = $renderCards($states);
$states['PR'] = $states['SC'] = 'concluido';
$final = $renderCards($states);
echo json_encode(compact('layout', 'alvos', 'cards', 'final'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
`;
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], { input: php, maxBuffer: 20 * 1024 * 1024 }));
const evidence = '/tmp/cnd-multiuf-cards-20261018'; mkdirSync(evidence, { recursive: true });
const root = new URL('../../public/', import.meta.url);
const executablePath = '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executablePath) ? { executablePath } : {}), args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 1100 } });
        const errors = []; let stage = 'initial', requests = 0;
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(t => localStorage.setItem('oficialdata-theme', t), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (req.resourceType() === 'script') return route.fulfill({ contentType: 'application/javascript', body: '' });
            if (url.searchParams.has('cnd_multiuf')) {
                requests++;
                if (stage === 'error') return route.fulfill({ status: 503, json: {} });
                return route.fulfill({ json: { success: true, pendente: stage !== 'final', html: stage === 'final' ? fixture.final : fixture.cards } });
            }
            if (path === '/app/consulta/lote/9001') {
                const panel = '<link rel="stylesheet" href="/css/consulta-cnd-ufs.css"><main style="padding:24px;max-width:1300px;margin:auto"><section id="cnd-multiuf-painel" class="cnd-multiuf-resultados" data-url="/app/consulta/lote/9001/status?cnd_multiuf=1" data-pendente="1"><h1 class="text-xl font-semibold">CND Estadual · estados selecionados</h1><p class="text-sm mt-1">Acompanhe cada UF. Os cards se atualizam até todas as consultas terminarem.</p><p data-cnd-conexao role="status" class="cnd-ufs-conexao"></p><div data-cnd-conteudo>' + fixture.cards + '</div></section></main><script src="/js/cnd-multiuf.js" data-spa-init="initCndMultiUf"></script>';
                return route.fulfill({ contentType: 'text/html', body: fixture.layout.replace(fixture.alvos, panel) });
            }
            return route.fulfill({ json: { success: true, data: [] } });
        });
        await page.goto('https://oficialdata.test/app/consulta/lote/9001');
        await page.waitForFunction(() => document.querySelector('#cnd-multiuf-painel')?.dataset.initialized === '1');
        assert.equal(await page.locator('.cnd-uf-card').count(), 5);
        await page.locator('.cnd-uf-card img').evaluateAll(imgs => Promise.all(imgs.map(img => img.decode())));
        assert.equal(await page.locator('[data-uf="PR"]').getAttribute('data-estado'), 'processando');
        assert.equal(await page.locator('[data-uf="SC"]').getAttribute('data-estado'), 'pendente');
        assert.equal(await page.locator('[data-uf="AC"] a').count(), 0);
        await page.screenshot({ path: `${evidence}/${width}-${theme}-cards.png`, fullPage: true });
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        stage = 'error';
        await page.waitForFunction(() => document.querySelector('[data-cnd-conexao]')?.textContent.includes('Conexão interrompida'));
        stage = 'final';
        await page.waitForFunction(() => document.querySelector('#cnd-multiuf-painel').dataset.pendente === '0');
        assert.equal(await page.locator('[data-uf="PR"]').getAttribute('data-estado'), 'concluido');
        assert.equal(await page.locator('[data-cnd-conexao]').textContent(), '');
        const before = requests; await page.waitForTimeout(3200); assert.equal(requests, before);
        await page.evaluate(() => { window._cleanupFunctions.cndMultiUf(); window.initCndMultiUf(); window.initCndMultiUf(); });
        assert.equal(await page.locator('.cnd-uf-card').count(), 5);
        assert.deepEqual(errors, []);
        await page.close();
    }
    console.log('6 cenários de cards por UF: temas/larguras, erro/recuperação, estados independentes, encerramento e reinicialização.');
} finally { await browser.close(); }
