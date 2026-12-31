import assert from 'node:assert/strict';
import { mkdir, readFile } from 'node:fs/promises';
import { chromium } from './playwright.mjs';

const base = process.env.ADMIN_E2E_URL || 'http://127.0.0.1:8918';
assert.match(base, /^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/);
const out = process.env.ADMIN_E2E_OUTPUT || '.trabalho/prints-entrega-2';
const credenciais = JSON.parse(await readFile(process.env.ADMIN_E2E_CREDENTIALS || '.trabalho/e2e/credentials.json'));
await mkdir(out, {recursive:true});
const browser = await chromium.launch({executablePath:process.env.CHROMIUM_PATH, args:['--no-sandbox']});
try {
    const context = await browser.newContext({ locale: 'pt-BR' });
    await context.route('**/*', route => {
        const url = new URL(route.request().url());
        return url.origin === base || ['blob:', 'data:'].includes(url.protocol) ? route.continue() : route.abort();
    });
    const page = await context.newPage();
    const erros = [];
    page.on('pageerror', e => erros.push(e.message));
    await page.goto(base+'/login?redirect=/app/admin');
    await page.locator('[name=email]').fill(credenciais.email);
    await page.locator('[name=password]').fill(credenciais.password);
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/app/admin');
    await page.locator('body.adm').waitFor();

    const telas = [
        ['consultas', 'consultas', 'fila-pendencias-fontes'],
        ['certidoes', 'consultas?fila=certidoes-quarentena', 'fila-certidoes-quarentena'],
        ['dinheiro', 'dinheiro', 'assinaturas'],
        ['notas', 'dinheiro?gaveta=notas-fiscais', 'notas-fiscais'],
        ['fontes', 'fontes', 'tempos-fontes'],
        ['fonte', 'fontes?fonte=cnd_federal', 'editar-fonte'],
        ['proprias', 'fontes?ver=proprias', 'fontes-proprias'],
        ['inventario', 'fontes?ver=inventario', 'inventario'],
    ];
    for (const [nome, caminho, id] of telas) {
        if (process.env.TELA && !process.env.TELA.split(',').includes(nome)) continue;
        for (const width of [1440, 390]) {
            await page.setViewportSize({width, height:width === 390 ? 844 : 960});
            for (const tema of ['claro', 'escuro']) {
                await page.evaluate(t => localStorage.setItem('od-admin-tema',t), tema);
                const resposta = await page.goto(base+'/app/admin/'+caminho);
                const chave = nome+'-'+width+'-'+tema;
                console.log(chave, resposta.status());
                assert.equal(resposta.status(), 200, chave);
                await page.evaluate(() => document.fonts.ready);
                const escuro = () => page.locator('body').evaluate(el => el.classList.contains('dark'));
                assert.equal(await escuro(), tema === 'escuro');
                const salvar = async sufixo => {
                    await page.screenshot({path:out+'/'+chave+sufixo+'.png', animations:'disabled'});
                    const excesso = await page.evaluate(() => {
                        const area = document.querySelector('dialog[open] .adm-gaveta-corpo') || document.documentElement;
                        return area.scrollWidth - area.clientWidth;
                    });
                    if (excesso > 1) erros.push(chave+' com excesso de '+excesso+'px');
                };
                if (!await page.locator('dialog[open]').count()) {
                    await salvar('');
                    const temaBotao = page.locator('[data-tema]').first();
                    await temaBotao.click();
                    assert.equal(await escuro(), tema !== 'escuro');
                    await temaBotao.click();
                    await page.locator('[data-abrir="'+id+'"]').first().click();
                }
                await page.locator('#'+id+'[open]').waitFor();
                await salvar('-gaveta');
                await page.keyboard.press('Escape');
                await page.locator('#'+id+'[open]').waitFor({state:'hidden'});
            }
        }
    }
    assert.deepEqual(erros, []);
} finally {
    await browser.close();
}
