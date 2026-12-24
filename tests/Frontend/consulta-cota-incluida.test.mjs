/**
 * A cota do plano precisa APARECER onde o cliente decide a compra.
 *
 * O servidor já debitava a célula coberta a R$ 0 (cartório: só emolumentos do degrau), mas a
 * etapa 3 imprimia o preço de tabela em toda linha e o Resumo mostrava "Preço por alvo" cheio ao
 * lado de um Total menor — uma conta que não fecha na tela, e o cliente conclui que vai pagar por
 * algo que o plano dele cobre. Aqui o preço coberto sai riscado e a palavra vem ao lado.
 *
 * Transporte interceptado: nenhuma consulta, nenhum débito, nenhuma chamada à origem.
 */
import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

const fixtures = process.env.CONSULTA_COTA_FIXTURE
    ? JSON.parse(readFileSync(process.env.CONSULTA_COTA_FIXTURE))
    : JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'DB_DATABASE=oficialdata_test', '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {
        input: readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url)), maxBuffer: 20 * 1024 * 1024,
    }));
const root = new URL('../../public/', import.meta.url);
const evidence = new URL('../../storage/app/evidencias-frontend/consulta-cota-incluida/', import.meta.url);
mkdirSync(evidence, { recursive: true });
const executable = process.env.CHROMIUM_PATH || '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executable) ? { executablePath: executable } : {}), args: ['--no-sandbox'] });

// Cada cenário é uma resposta de `calcular-custo`. `onr` vem do servidor por fonte: cartório
// coberto paga só emolumentos, então ali o preço NÃO se risca e a frase é outra.
const cenarios = {
    cheia: { cobertas: 2, valor: 2, total: 0, onr: false },
    parcial: { cobertas: 1, valor: 1, total: 1, onr: false },
    cartorio: { cobertas: 2, valor: 40, total: 102, onr: true },
    fora: { cobertas: 0, valor: 0, total: 2, onr: false },
};
let cenario = cenarios.cheia;

try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: width < 640 ? 844 : 1000 } });
        page.setDefaultTimeout(30000);
        const errors = [];
        page.on('pageerror', error => { errors.push(error.message); console.error(error.message); });
        await page.addInitScript(value => localStorage.setItem('oficialdata-theme', value), theme);
        await page.route('**/*', async route => {
            const req = route.request(), path = new URL(req.url()).pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path.includes('calcular-custo')) {
                return route.fulfill({ json: {
                    success: true,
                    custo_total_reais: cenario.total,
                    preco_por_alvo_reais: cenario.total / 2,
                    preco_bruto_por_alvo_reais: 1,
                    desconto_por_alvo_reais: 0, desconto_total_reais: 0, kit: null,
                    preco_estimado: false, preco_uniforme: true,
                    fontes_resumo: [], alvos_sem_fonte: 0,
                    franquia_celulas_cobertas: cenario.cobertas,
                    franquia_unidades: cenario.cobertas,
                    franquia_por_eixo: cenario.cobertas ? { [cenario.onr ? 'cartorio' : 'consultas']: cenario.cobertas } : {},
                    franquia_valor_coberto_reais: cenario.valor,
                    franquia_por_fonte: cenario.cobertas ? [{ chave: 'cndt', alvos: cenario.cobertas, onr: cenario.onr }] : [],
                    saldo_disponivel_reais: 200, saldo_suficiente: true,
                    monitoravel: { custo_ciclo_reais: 0, alvos: 0, barradas: [], freq_min_dias: 1 },
                } });
            }
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            const html = path === '/consultas' ? fixtures.alvos : path === '/app/consultas' ? fixtures.fontes : null;
            if (html !== null) return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? html : fixtures.layout.replace(fixtures.alvos, html) });
            if (['script', 'stylesheet'].includes(req.resourceType())) return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], clientes: [], grupos: [], pagination: { total: 0 }, atalhos: [] } });
        });

        await page.goto('http://localhost/app/consultas');
        await page.waitForFunction(() => document.querySelector('#consulta-fontes-container')?.dataset.initialized === '1');
        await page.locator('#consulta-filtro-busca').fill('CNDT');
        await page.waitForTimeout(250);
        await page.locator('label.fonte-opt:visible').first().click();
        await page.locator('#cfa-conferir-resumo').click();
        await page.waitForSelector('#cfa-revisao[open]');

        const linha = page.locator('#revisao-fontes-lista > div').first();
        const riscado = () => linha.locator('span.font-mono').evaluate(el => getComputedStyle(el).textDecorationLine);
        const cotaLinha = page.locator('#fontes-resumo-cota-linha');
        // A evidência precisa mostrar a LINHA, não o catálogo: no celular ela fica abaixo da dobra.
        const shot = async name => {
            await page.locator('#revisao-fontes-card').scrollIntoViewIfNeeded();
            await page.waitForTimeout(150);
            await page.screenshot({ path: new URL(`${name}-${width}-${theme}.png`, evidence).pathname });
        };
        // Desmarcar e remarcar a consulta é o que o usuário faz, e é o que refaz a cotação: a cota
        // conferida no servidor é esquecida a cada mudança de seleção (ver `esquecerCota`).
        const recotar = async () => {
            const fonte = page.locator('label.fonte-opt:visible').first();
            await fonte.click();
            await page.waitForFunction(() => (document.querySelector('#revisao-fontes-lista')?.children.length || 0) === 0);
            await fonte.click();
            await page.waitForFunction(() => (document.querySelector('#revisao-fontes-lista')?.children.length || 0) === 1);
        };

        // 1) Cota cobre os dois alvos: preço riscado e o selo da plataforma ao lado (24/12/2026).
        const selo = () => linha.locator('.seloConsumo .seloPalavra').textContent();
        await page.waitForFunction(() => !!document.querySelector('#revisao-fontes-lista .seloConsumo'));
        assert.equal(await selo(), 'Na Cota');
        assert.doesNotMatch(await linha.textContent(), /incluíd|Em \d+ de/);
        assert.match(await riscado(), /line-through/, 'Preço coberto não saiu riscado');
        assert.equal(await cotaLinha.isVisible(), true, 'Resumo não mostrou a linha da cota');
        assert.match(await cotaLinha.textContent(), /Incluído no plano\s*\(2 consultas\)/);
        assert.match(await cotaLinha.textContent(), /−R\$ 2,00/);
        assert.match(await page.locator('#fontes-resumo-total').textContent(), /R\$ 0,00/);
        await shot('cota-cheia');

        // 2) Cota acabou no meio do lote: a linha diz em quantos alvos ela ainda vale.
        cenario = cenarios.parcial;
        await recotar();
        await page.waitForFunction(() => /Em 1 de 2 alvos/.test(document.querySelector('#revisao-fontes-lista')?.textContent || ''));
        assert.equal(await selo(), 'Na Cota');
        assert.match(await cotaLinha.textContent(), /\(1 consulta\)/);
        await shot('cota-parcial');

        // 3) Cartório na cota NÃO é grátis: a tela mantém os emolumentos e tira a taxa.
        cenario = cenarios.cartorio;
        await recotar();
        await page.waitForFunction(() => /Só emolumentos/.test(document.querySelector('#revisao-fontes-lista')?.textContent || ''));
        assert.equal(await selo(), 'Cartório', 'Cartório prometeu gratuidade');
        assert.doesNotMatch(await linha.textContent(), /Grátis|incluíd/, 'Cartório prometeu gratuidade');
        assert.equal(await linha.locator('span.font-mono').count(), 0, 'O preço com taxa permaneceu na linha coberta');
        assert.match(await cotaLinha.textContent(), /2 atos sem taxa/);
        await shot('cota-cartorio');

        // 4) Sem cota: nada de selo, nada de linha verde — o preço cheio é a verdade.
        cenario = cenarios.fora;
        await recotar();
        await page.waitForFunction(() => !document.querySelector('#revisao-fontes-lista .seloConsumo'));
        assert.equal(await cotaLinha.isVisible(), false, 'Linha da cota ficou na tela sem cota');
        assert.doesNotMatch(await riscado(), /line-through/);
        await shot('cota-ausente');

        cenario = cenarios.cheia;
        assert.deepEqual(errors, []);
        console.log(`${width}px ${theme}: cota cheia, parcial, cartório e ausente aprovados`);
        await page.close();
    }
} finally { await browser.close(); }
