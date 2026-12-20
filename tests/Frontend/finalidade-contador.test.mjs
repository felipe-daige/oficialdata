import {chromium} from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';
import {readFileSync, mkdirSync} from 'node:fs';
import {fileURLToPath} from 'node:url';
import assert from 'node:assert/strict';

// Pedido do Felipe (26/11/2026): todo campo de "Finalidade (LGPD)", em qualquer tela, mostra embaixo o contador
// do mínimo de caracteres enquanto a pessoa digita. Um script global e delegado (`finalidade-contador.js`)
// cobre carga direta, modal, SPA e campo criado depois (cartão da Clara). Aqui, os formatos reais das telas.
// Pedido do Felipe (15/12/2026): os mesmos atalhos de motivo embaixo de todo campo, sem cada tela ligar nada.
const publico = fileURLToPath(new URL('../../public', import.meta.url));
const css = JSON.parse(readFileSync('/var/www/html/oficialdata/public/build/manifest.json', 'utf8'))['resources/css/app.css'].file;
const out = '/var/www/html/oficialdata/storage/app/evidencias-frontend/motivo-atalhos-20261215';
mkdirSync(out, {recursive: true});

const PARTE = 'Diligência da parte contrária no processo nº ';
const COMPLIANCE = 'Compliance de cliente ou fornecedor antes de contratar';
const ULTIMO = 'Cobrança extrajudicial do contrato 12 com a Construtora';
const dados = JSON.stringify({min: 10, ultimo: ULTIMO, atalhos: [
    {rotulo: 'Parte contrária', texto: PARTE}, {rotulo: 'Citação', texto: 'Localização da parte para citação no processo nº '},
    {rotulo: 'Execução', texto: 'Pesquisa de bens para execução no processo nº '},
    {rotulo: 'Imóvel', texto: 'Análise de contraparte em locação/compra de imóvel'},
    {rotulo: 'Sócio', texto: 'Verificação de sócio antes da assinatura de contrato'},
    {rotulo: 'Compliance', texto: COMPLIANCE}]});
const pagina = `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="finalidade-min" content="10">
<script type="application/json" id="motivo-atalhos-dados">${dados}</script>
<link rel="stylesheet" href="/build/${css}"><link rel="stylesheet" href="/css/finalidade-contador.css">
<script src="/js/finalidade-contador.js" defer></script></head><body style="padding:24px;max-width:640px">
<label>Motivo da consulta<textarea name="finalidade" minlength="12" id="a"></textarea></label>
<textarea id="fontes-sensivel-finalidade" data-minimo="15"></textarea>
<div data-finalidade-min="8"><textarea data-inv-guardar-finalidade id="c"></textarea></div>
<textarea id="rel-descoberta-finalidade"></textarea>
<div style="display:flex;gap:8px" id="linha"><textarea id="inv-par-finalidade"></textarea><button>ok</button></div>
<select name="imovel_finalidade" id="imovel"><option>1</option></select>
<textarea name="finalidade" id="tjgo" data-sem-contador data-sem-atalhos></textarea>
<textarea id="observacoes"></textarea>
<div id="depois"></div>
</body></html>`;

async function abrir(browser, width, theme) {
    const page = await browser.newPage({viewport: {width, height: 900}});
    const erros = [];
    page.on('pageerror', e => erros.push(e.message));
    await page.addInitScript(t => {
        const aplicar = () => { if (document.documentElement) document.documentElement.dataset.theme = t; };
        aplicar();
        document.addEventListener('DOMContentLoaded', aplicar);
    }, theme);
    await page.route('**/*', route => {
        const path = new URL(route.request().url()).pathname;
        if (path === '/teste') return route.fulfill({body: pagina, contentType: 'text/html'});
        const raiz = path.startsWith('/build/') ? '/var/www/html/oficialdata/public' : publico;
        try {
            return route.fulfill({body: readFileSync(raiz + path), contentType: path.endsWith('.js') ? 'application/javascript' : 'text/css'});
        } catch { return route.fulfill({status: 404, body: ''}); }
    });
    await page.goto('https://clara.test/teste');
    await page.waitForFunction(() => window.__finalidadeContador === true);
    return {page, erros};
}

const contador = (page, sel) => page.evaluate(s => {
    const campo = document.querySelector(s);
    const id = campo.getAttribute('aria-describedby') || '';
    const el = id.split(' ').map(i => document.getElementById(i)).find(e => e && e.hasAttribute('data-contador-finalidade'));
    return el ? {texto: el.textContent, ok: el.dataset.ok, depoisDoCampo: campo.nextElementSibling === el,
        depoisDaLinha: campo.parentElement.nextElementSibling === el} : null;
}, sel);

// Atalhos do campo: rótulos, marcado, e se a ordem na tela é campo, contador, atalhos.
const atalhos = (page, sel) => page.evaluate(s => {
    const campo = document.querySelector(s);
    const linha = getComputedStyle(campo.parentElement).display === 'flex' && campo.parentElement.tagName !== 'LABEL';
    let prox = (linha ? campo.parentElement : campo).nextElementSibling;
    if (prox?.hasAttribute('data-contador-finalidade')) prox = prox.nextElementSibling;
    if (!prox?.hasAttribute('data-motivo-atalhos')) return null;
    const botoes = [...prox.querySelectorAll('button')];
    return {rotulos: botoes.map(b => b.textContent), marcados: botoes.filter(b => b.getAttribute('aria-pressed') === 'true').map(b => b.textContent)};
}, sel);
const atalho = (page, sel, rotulo) => page.locator(`${sel} ~ [data-motivo-atalhos] button`, {hasText: rotulo});

const browser = await chromium.launch({args: ['--no-sandbox']});
try {
    for (const [width, theme] of [[1440, 'light'], [1440, 'dark'], [390, 'light'], [390, 'dark']]) {
        const {page, erros} = await abrir(browser, width, theme);
        // Antes de qualquer toque, todo campo de motivo já tem os atalhos, o último motivo primeiro.
        const ROTULOS = ['Último: Cobrança extrajudicia…', 'Parte contrária', 'Citação', 'Execução',
            'Imóvel', 'Sócio', 'Compliance'];
        for (const sel of ['#a', '#fontes-sensivel-finalidade', '#c', '#rel-descoberta-finalidade', '#inv-par-finalidade']) {
            assert.deepEqual(await atalhos(page, sel), {rotulos: ROTULOS, marcados: []}, sel);
        }
        assert.equal(await page.locator('[data-motivo-atalhos]').count(), 5, 'TJGO, imóvel e observações ficam de fora');

        // O clique escreve, marca o botão, avisa a tela (input) e deixa o cursor no ponto de completar o número.
        await page.evaluate(() => { window.__inputs = 0; document.querySelector('#a').addEventListener('input', () => window.__inputs++); });
        await atalho(page, '#a', 'Parte contrária').click();
        assert.equal(await page.locator('#a').inputValue(), PARTE);
        assert.equal(await page.evaluate(() => window.__inputs), 1);
        assert.deepEqual((await atalhos(page, '#a')).marcados, ['Parte contrária']);
        assert.equal((await contador(page, '#a')).ok, '1');
        // Outro atalho troca o texto do primeiro; texto escrito pela pessoa, nunca.
        await atalho(page, '#a', 'Compliance').click();
        assert.equal(await page.locator('#a').inputValue(), COMPLIANCE);
        await atalho(page, '#a', 'Parte contrária').click();
        await page.keyboard.type('0005291-91.2026');
        assert.equal(await page.locator('#a').inputValue(), PARTE + '0005291-91.2026');
        assert.deepEqual((await atalhos(page, '#a')).marcados, []);
        await atalho(page, '#a', 'Compliance').click();
        assert.equal(await page.locator('#a').inputValue(), PARTE + '0005291-91.2026', 'o clique não apaga o que a pessoa escreveu');
        // O último motivo entra inteiro, não o rótulo cortado.
        await atalho(page, '#c', 'Último').click();
        assert.equal(await page.locator('#c').inputValue(), ULTIMO);
        // Valor trocado por código (modal reaberto): a tela avisa e contador e marca acompanham.
        await page.evaluate(() => { const c = document.querySelector('#c'); c.value = ''; window.campoMotivo.atualizar(c); });
        assert.deepEqual((await atalhos(page, '#c')).marcados, []);
        assert.equal((await contador(page, '#c')).texto, '0/8 caracteres · faltam 8');

        // Mínimo de cada fonte: minlength, data-minimo, data-finalidade-min do container, meta padrão.
        await page.locator('#a').fill('curta');
        assert.deepEqual(await contador(page, '#a'), {texto: '5/12 caracteres · faltam 7', ok: '0', depoisDoCampo: true, depoisDaLinha: false});
        await page.locator('#fontes-sensivel-finalidade').fill('x');
        assert.equal((await contador(page, '#fontes-sensivel-finalidade')).texto, '1/15 caracteres · faltam 14');
        await page.locator('#c').fill('1234567');
        assert.equal((await contador(page, '#c')).texto, '7/8 caracteres · falta 1');
        await page.locator('#rel-descoberta-finalidade').fill('  diligência prévia  ');
        const ok = await contador(page, '#rel-descoberta-finalidade');
        assert.equal(ok.texto, '17/10 caracteres · mínimo atingido');
        assert.equal(ok.ok, '1');
        // Campo numa linha flex: o contador vai para baixo da linha, não espremido ao lado do botão.
        await page.locator('#inv-par-finalidade').fill('abc');
        assert.equal((await contador(page, '#inv-par-finalidade')).depoisDaLinha, true);
        // Fora: finalidade de imóvel (select), campo marcado com contador próprio e campo que não é finalidade.
        await page.locator('#tjgo').fill('qualquer coisa');
        await page.locator('#observacoes').fill('qualquer coisa');
        assert.equal(await contador(page, '#tjgo'), null);
        assert.equal(await contador(page, '#observacoes'), null);
        assert.equal(await page.locator('#imovel + [data-contador-finalidade]').count(), 0);
        // Campo criado depois da carga (cartão da Clara, modal): o foco já mostra o contador.
        await page.evaluate(() => {
            const t = document.createElement('textarea'); t.id = 'tardio'; t.dataset.finalidadeMin = '10';
            document.getElementById('depois').append(t);
        });
        // Sem foco nem digitação: o atalho já está lá quando o cartão aparece.
        await page.waitForFunction(() => document.querySelector('#tardio').nextElementSibling?.hasAttribute('data-motivo-atalhos'));
        await page.locator('#tardio').focus();
        assert.equal((await contador(page, '#tardio')).texto, '0/10 caracteres · faltam 10');
        // Digitar de novo não duplica o contador.
        await page.locator('#a').fill('curta demais');
        assert.equal(await page.locator('#a ~ [data-contador-finalidade]').count(), 1);
        assert.equal(await page.locator('#a ~ [data-motivo-atalhos]').count(), 1);
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'sem rolagem horizontal');
        await page.screenshot({path: `${out}/campos-${width}-${theme}.png`, fullPage: true});
        assert.deepEqual(erros, []);
        await page.close();
    }
    console.log('ok: contador do mínimo da finalidade em todos os formatos de campo. 1440/390 claro/escuro. Evidências em', out);
} finally {
    await browser.close();
}
