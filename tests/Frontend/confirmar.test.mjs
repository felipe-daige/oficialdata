import assert from 'node:assert/strict';
import test from 'node:test';
import { mkdirSync, readFileSync } from 'node:fs';
const { chromium } = await import(process.env.PLAYWRIGHT_MODULE || 'playwright');
const le = f => readFileSync(new URL('../../' + f, import.meta.url), 'utf8');
const js = le('public/js/confirmar.js'), css = le('public/css/confirmar.css');
const fotos = process.env.CONFIRMAR_CAPTURAS;
if (fotos) mkdirSync(fotos, { recursive: true });
const corpo = `<form id="nota" data-confirmar="Emitir a nota de R$ {valor} para {nome}? Ela vai para a prefeitura na hora.">
  <input name="valor" type="number" step="0.01" value="1297.5"><input name="nome" value="Ana {valor}"><button>Emitir nota</button></form>
  <form id="conta"><button class="a" name="q" value="1" data-confirmar="Excluir a pasta Família?">Excluir pasta</button><button class="b" name="q" value="2">Salvar</button></form>
  <button id="solto" type="button" data-confirmar="Cancelar este monitoramento?" onclick="window.soltos = (window.soltos || 0) + 1">Cancelar monitoramento</button>`;

test('confirmação: envia só com o aceite, um envio por aceite, nos dois temas e tamanhos', async () => {
    const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined, args: ['--no-sandbox'] });
    try {
        for (const [largura, tema] of [[1440, 'claro'], [390, 'escuro'], [1440, 'escuro'], [390, 'claro']]) {
            const p = await browser.newPage({ viewport: { width: largura, height: 800 }, reducedMotion: 'reduce' });
            p.on('dialog', d => assert.fail('Caixa do navegador: ' + d.message()));
            const cores = tema === 'escuro' ? '--ui-surface:#121821;--ui-text:#e9eef5;--ui-text-soft:#b4c0cf;--ui-border:#27313f' : '';
            await p.setContent(`<style>:root{${cores}}body{background:var(--ui-surface)}${css}</style><body class="${tema === 'escuro' ? 'dark' : ''}">${corpo}</body>`);
            await p.addScriptTag({ content: js });
            await p.evaluate(() => {
                window.envios = [];
                document.addEventListener('submit', e => { e.preventDefault(); envios.push([e.target.id, e.submitter?.value]); });
            });
            const caixa = p.locator('dialog.confirmarAcao'), sim = caixa.locator('button').last(), nao = caixa.locator('button').first();
            const envios = () => p.evaluate(() => window.envios);
            const foto = nome => fotos && p.screenshot({ path: `${fotos}/${nome}-${largura}-${tema}.png` });

            await p.click('#nota button');
            assert.equal(await caixa.locator('h2').innerText(), 'Emitir a nota de R$ 1.297,50 para Ana {valor}?');
            assert.equal(await caixa.locator('p').innerText(), 'Ela vai para a prefeitura na hora.');
            assert.equal(await sim.innerText(), 'Emitir Nota');
            assert.ok(await sim.evaluate(b => b === document.activeElement && b.classList.contains('principal')));
            assert.ok((await caixa.boundingBox()).width <= Math.min(480, largura - 32) + .5);
            await foto('nota');
            await p.keyboard.press('Escape');
            await caixa.waitFor({ state: 'detached' });
            assert.deepEqual(await envios(), []);
            await p.click('#nota button');
            await sim.click();
            await caixa.waitFor({ state: 'detached' });
            assert.deepEqual(await envios(), [['nota', '']]);
            // O aceite vale um envio só.
            await p.click('#nota button');
            await caixa.waitFor();
            await p.mouse.click(4, 4);
            await caixa.waitFor({ state: 'detached' });
            assert.equal((await envios()).length, 1);

            // O botão que enviou chega ao servidor; o vizinho sem pergunta passa direto. Destrutiva foca o Cancelar.
            await p.click('#conta .a');
            assert.ok(await nao.evaluate(b => b === document.activeElement));
            assert.ok(await sim.evaluate(b => b.classList.contains('perigo')));
            assert.equal(await caixa.locator('p').count(), 0);
            await foto('excluir');
            await sim.click();
            await caixa.waitFor({ state: 'detached' });
            await p.click('#conta .b');
            assert.deepEqual((await envios()).slice(1), [['conta', '1'], ['conta', '2']]);

            // Fora de formulário, a ação do botão espera. "Cancelar" nunca aparece com dois sentidos.
            await p.click('#solto');
            assert.equal(await nao.innerText(), 'Voltar');
            assert.equal(await sim.innerText(), 'Cancelar Monitoramento');
            await nao.click();
            assert.equal(await p.evaluate(() => window.soltos), undefined);
            await p.click('#solto');
            await sim.click();
            await caixa.waitFor({ state: 'detached' });
            assert.equal(await p.evaluate(() => window.soltos), 1);

            // Trocar de tela desiste, e uma pergunta nova fecha a anterior como recusada.
            assert.deepEqual(await p.evaluate(async () => {
                const a = confirmarAcao('Um?'), b = confirmarAcao('Dois?');
                document.dispatchEvent(new CustomEvent('spa:navegou'));
                return Promise.all([a, b]);
            }), [false, false]);
            assert.equal(await caixa.count(), 0);
            await p.close();
        }
    } finally {
        await browser.close();
    }
});

test('nenhuma tela viva usa a confirmação do navegador', async () => {
    const { globSync } = await import('node:fs');
    const raiz = new URL('../../', import.meta.url).pathname;
    const usam = globSync(['public/js/*.js', 'resources/views/**/*.blade.php', 'resources/js/**/*.js'], { cwd: raiz })
        .filter(f => /(?<!`)(?<!\w)(?:window\.)?confirm\((?!\))/.test(le(f)));
    // Importação de EFD: tela sem rota, da área fiscal apagada.
    assert.deepEqual(usam, ['resources/views/autenticado/monitoramento/efd.blade.php']);
});

test('todo layout que mostra tela com confirmação carrega a peça', () => {
    // Sem ela, data-confirmar é ignorado e o envio sai sem perguntar.
    for (const layout of ['autenticado/layouts/app', 'admin/layout', 'api_portal/layout', 'autenticado/assistente/calculo-editor']) {
        const html = le(`resources/views/${layout}.blade.php`);
        assert.match(html, /js\/confirmar\.js/, layout);
        assert.match(html, /css\/confirmar\.css/, layout);
    }
});
