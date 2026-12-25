import assert from 'node:assert/strict';
import { mkdir, readFile } from 'node:fs/promises';
import { chromium } from './playwright.mjs';

// Ofertas e Sistema do admin novo (Entrega 3): cada tela e cada gaveta em 1440 e 390 px, nos dois
// temas. Mesmo roteiro do entrega-2.mjs; o caminho com "{plano}" é resolvido pelo primeiro Editar
// da lista de planos, porque o id muda a cada banco de fixture.
const base = process.env.ADMIN_E2E_URL || 'http://127.0.0.1:8918';
assert.match(base, /^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/);
const out = process.env.ADMIN_E2E_OUTPUT || '.trabalho/prints-entrega-3';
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
    page.on('dialog', d => d.dismiss());
    await page.goto(base+'/login?redirect=/app/admin');
    await page.locator('[name=email]').fill(credenciais.email);
    await page.locator('[name=password]').fill(credenciais.password);
    await page.locator('button[type=submit]').click();
    await page.waitForURL('**/app/admin');
    await page.locator('body.adm').waitFor();

    await page.goto(base+'/app/admin/ofertas');
    const plano = new URL(await page.locator('a[href*="?plano="]').first().getAttribute('href'), base).search;
    // A conversa da Clara sai da gaveta de conversas; sem nenhuma no banco, a gaveta dela fica de fora.
    await page.goto(base+'/app/admin/sistema?gaveta=clara');
    // Filtros e paginação da Clara não podem vazar para as outras gavetas.
    await page.goto(base+'/app/admin/sistema?gaveta=clara&dias=7&equipe=1&busca=teste&page=2#outros');
    await page.locator('#clara[open] .adm-gaveta-topo [data-fechar]').click();
    await page.waitForURL(base+'/app/admin/sistema#outros');
    await page.goto(base+'/app/admin/sistema?gaveta=clara');
    const linkConversa = page.locator('#clara a[href*="conversa="]').first();
    const conversa = await linkConversa.count() ? new URL(await linkConversa.getAttribute('href'), base).search : null;
    // A gaveta de uma base só existe quando a lista de bases pode ser lida.
    await page.goto(base+'/app/admin/sistema');
    const temBase = await page.locator('#base-pgfn').count() > 0;

    // [nome, caminho, id da gaveta, tira foto da tela por trás]
    const telas = [
        ['ofertas', 'ofertas', 'kits', true],
        ['plano', 'ofertas'+plano, 'editar-plano'],
        ['kit', 'ofertas?kit=novo', 'editar-kit'],
        ['perguntas', 'ofertas?gaveta=perguntas', 'perguntas'],
        ['pergunta', 'ofertas?pergunta=novo&corrigir=certidoes_tjgo_outras', 'editar-pergunta'],
        ['pauta', 'ofertas?pauta=nova', 'editar-pauta'],
        ['parametro', 'ofertas', 'parametro-custo_api_repasse_cartorio', false],
        ['deposito', 'ofertas', 'parametro-minimum_deposit', false],
        ['comparativo', 'ofertas?gaveta=comparativo', 'comparativo'],
        ['sistema', 'sistema', 'auditoria', true],
        ...(temBase ? [['base', 'sistema', 'base-pgfn', false]] : []),
        ['armazenamento', 'sistema?gaveta=armazenamento', 'armazenamento'],
        ['clara', 'sistema?gaveta=clara', 'clara'],
        ['clara-pedidos', 'sistema?gaveta=clara-pedidos', 'clara-pedidos'],
        ...(conversa ? [['conversa', 'sistema'+conversa, 'conversa']] : []),
        ['novidades', 'sistema?gaveta=novidades', 'novidades'],
        ['novidade', 'sistema?novidade=nova', 'novidade'],
        ['rotulos', 'sistema?gaveta=rotulos', 'rotulos'],
        ['mapas', 'sistema?gaveta=mapas', 'mapas'],
        ['cadastro', 'sistema?gaveta=cadastro', 'cadastro'],
        ['saude', 'sistema?gaveta=saude-fontes', 'saude-fontes'],
    ];
    console.log('conversa', conversa, 'base', temBase);
    for (const [nome, caminho, id, comTela = true] of telas) {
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
                    if (excesso > 1) erros.push(chave+sufixo+' com excesso de '+excesso+'px');
                };
                if (!await page.locator('dialog[open]').count()) {
                    if (comTela) {
                        await salvar('');
                        const temaBotao = page.locator('[data-tema]').first();
                        await temaBotao.click();
                        assert.equal(await escuro(), tema !== 'escuro');
                        await temaBotao.click();
                    }
                    await page.locator('[data-abrir="'+id+'"]').first().click();
                }
                await page.locator('#'+id+'[open]').waitFor();
                await salvar('-gaveta');
                await page.keyboard.press('Escape');
                await page.locator('#'+id+'[open]').waitFor({state:'hidden'});
                await page.waitForURL(base+'/app/admin/'+caminho.split('?')[0]);
            }
        }
    }
    assert.deepEqual(erros, []);
} finally {
    await browser.close();
}
