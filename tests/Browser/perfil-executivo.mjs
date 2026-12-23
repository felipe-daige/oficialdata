import { evidencias, pastaFixtures, publico } from '../Frontend/support/caminhos.mjs';
import {chromium} from './Admin/playwright.mjs';
import {readFileSync, writeFileSync} from 'node:fs';
import assert from 'node:assert/strict';

const fixture = JSON.parse(readFileSync(pastaFixtures + '/perfil-executivo-fixture.json', 'utf8'));
const out = evidencias('perfil-executivo-validacao', process.env.PERFIL_EVIDENCIAS);
const browser = await chromium.launch({args: ['--no-sandbox']});
const report = [];
const casos = (process.env.PERFIL_CASOS || 'cliente_resumo,cliente_consultas,participante_resumo,participante_consultas,pf_resumo,participantepf_resumo,vazio_resumo,vazio_consultas').split(',');
try {
    for (const width of (process.env.PERFIL_LARGURAS || '1440,390,320').split(',').map(Number)) for (const theme of ['light', 'dark']) for (const caso of casos) {
        const page = await browser.newPage({viewport: {width, height: 1000}, reducedMotion: 'reduce'});
        const errors = [];
        const requests = [];
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(theme => localStorage.setItem('oficialdata-theme', theme), theme);
        await page.route('**/*', async route => {
            const req = route.request();
            const url = new URL(req.url());
            requests.push([req.method(), url.pathname]);
            if (url.pathname.endsWith('/exportar-xlsx')) {
                const token = url.searchParams.get('download_token');
                return route.fulfill({
                    body: 'Planilha simulada',
                    headers: {
                        'Content-Disposition': 'attachment; filename="perfil.xlsx"',
                        'Set-Cookie': 'od_download_' + token + '=1; Path=/',
                    },
                });
            }
            if (/^\/(build|js|css|images|binary_files)\//.test(url.pathname)) {
                try {
                    const body = publico(url.pathname);
                    const ext = url.pathname.split('.').pop();
                    return route.fulfill({body, contentType: ({js: 'application/javascript', css: 'text/css', woff2: 'font/woff2', png: 'image/png', webp: 'image/webp', svg: 'image/svg+xml'})[ext] || 'image/jpeg'});
                } catch { return route.fulfill({status: 404, body: ''}); }
            }
            const dono = ['cliente', 'participante', 'pf', 'participantepf', 'vazio'].find(key => url.pathname === fixture[key + '_base']);
            if (dono) {
                const secao = url.searchParams.get('secao') || 'resumo';
                const html = fixture[dono + '_' + secao];
                if (req.headers()['x-requested-with'] === 'XMLHttpRequest') {
                    return route.fulfill({body: fixture[dono + '_' + secao + '_fragmento'], contentType: 'text/html'});
                }
                return route.fulfill({body: html, contentType: 'text/html'});
            }
            return route.fulfill({body: '{}', contentType: 'application/json'});
        });
        const [dono, secao] = caso.split('_');
        await page.goto('https://perfil.test' + fixture[dono + '_base'] + (secao === 'resumo' ? '' : '?secao=' + secao));
        await page.locator('[data-perfil-executivo]').waitFor();
        await page.evaluate(() => document.fonts.ready);
        await page.mouse.move(width - 5, 100);
        const identidade = await page.locator('.pe-identidade-texto').innerText();
        assert.equal(await page.locator('[data-perfil-tipo]').innerText(), dono.startsWith('participante') ? 'PERFIL DO PARTICIPANTE' : 'PERFIL DO CLIENTE', 'tipo de perfil explícito acima do nome');
        const cabecalho = await page.locator('.pe-identidade').innerHTML();
        if (secao === 'consultas') {
            await page.locator('.pe-abas a').first().click();
            await page.waitForFunction(() => document.querySelector('[data-perfil-executivo]')?.dataset.secao === 'resumo');
            assert.equal(await page.locator('.pe-identidade-texto').innerText(), identidade, 'identidade preservada ao trocar de aba');
            assert.equal(await page.locator('.pe-identidade').innerHTML(), cabecalho, 'mesmo avatar, nome, documento, etiquetas e ações');
            await page.locator('.pe-abas a').filter({hasText: /^Consultas$/}).click();
            await page.waitForFunction(() => document.querySelector('[data-perfil-executivo]')?.dataset.secao === 'consultas');
        }
        await page.mouse.move(width - 5, 100);
        assert.equal(await page.locator('.pe-indice').count(), 0, 'sem navegação lateral local');
        assert.equal(await page.locator('.pe-abas').isVisible(), true, 'seções sempre no topo');
        const abas = page.locator('.pe-abas');
        assert.equal(await abas.locator('a[aria-current="page"]').innerText(), secao === 'consultas' ? 'Consultas' : 'Visão geral');
        const editar = page.locator('[data-perfil-acoes-superiores] [data-proximos-passos-acoes] > a').first();
        assert.equal(await editar.innerText(), 'Editar cadastro', 'mesma ação principal para cliente e participante');
        assert.ok((await editar.getAttribute('href')).endsWith('/editar'));
        if (dono.startsWith('participante')) {
            const origem = page.locator('[data-perfil-origem]');
            assert.equal(await origem.count(), 1, 'origem no mesmo componente canônico');
            await origem.locator('summary').click();
            assert.ok((await origem.innerText()).length > 'Origem do cadastro'.length);
            await origem.locator('summary').click();
            assert.equal(await page.locator('#btn-criar-assinatura').count(), dono === 'participantepf' ? 0 : 1, 'regra PF/PJ da assinatura preservada');
        }
        assert.ok(await abas.evaluate(e => e.getBoundingClientRect().bottom <= document.querySelector('.pe-conteudo').getBoundingClientRect().top), 'abas antes do conteúdo');
        const semOverflow = await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
        if (!semOverflow) {
            console.log(await page.evaluate(() => ({viewport:innerWidth,documento:document.documentElement.scrollWidth,larguras:[...document.querySelectorAll('body,#app,.perfil-executivo,.pe-principal,.pe-abas,.pe-conteudo,.pe-carte,.pe-valeurs-table')].map(n=>({classe:n.className,x:n.getBoundingClientRect().x,w:n.getBoundingClientRect().width,scroll:n.scrollWidth,overflow:getComputedStyle(n).overflowX}))})));
            await page.screenshot({path:`${out}/overflow-${caso}-${width}-${theme}.png`,fullPage:true});
            console.log(await page.locator('body').evaluate(root => [...root.querySelectorAll('*')].filter(n => n.getBoundingClientRect().right > innerWidth+1).map(n => ({tag:n.tagName,classe:n.className,largura:Math.round(n.getBoundingClientRect().width)})).slice(0,20)));
        }
        assert.equal(semOverflow, true, `overflow ${caso} ${width} ${theme}`);
        const fonte = await page.locator('.perfil-executivo').evaluate(e => getComputedStyle(e).fontFamily);
        assert.ok(fonte.includes('Inter'), fonte);
        const pequenos = await page.locator('.perfil-executivo').evaluate(e => [...e.querySelectorAll('a,p,span,h1,h2,h3,dt,dd,td,th,input,select,button')].filter(n => n.getClientRects().length && parseFloat(getComputedStyle(n).fontSize) < 14).map(n => [n.tagName, n.className, getComputedStyle(n).fontSize]));
        assert.deepEqual(pequenos, [], `texto menor que 14px ${caso}`);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({path: `${out}/${caso}-${width}-${theme}.png`, fullPage: true});
        const valores = page.locator('.pe-graphique details');
        if (await valores.count()) {
            await valores.locator('summary').click();
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'tabela acessível do gráfico');
            await valores.locator('summary').click();
        }
        async function conferirPlanilha(teclado) {
            const planilha = page.getByRole('link', {name: 'Gerar relatório (.xlsx)'});
            assert.equal(await planilha.getAttribute('href'), fixture[dono + '_base'] + '/exportar-xlsx');
            if (teclado) {
                await page.locator('.pe-cabecalho-acoes .pe-mais').focus();
                await page.keyboard.press('Shift+Tab');
                assert.ok(await planilha.evaluate(e => e.matches(':focus-visible') && getComputedStyle(e).outlineStyle !== 'none'));
            }
            const [download] = await Promise.all([
                page.waitForEvent('download'),
                teclado ? page.keyboard.press('Enter') : planilha.click(),
            ]);
            assert.equal(download.suggestedFilename(), 'perfil.xlsx');
            await page.locator('dialog.download-progress').waitFor({state: 'hidden'});
        }
        await conferirPlanilha(true);
        if (secao === 'resumo' && ['cliente', 'participante'].includes(dono)) {
            await page.getByRole('link', {name: 'Ver todas as consultas', exact: true}).click();
            await page.waitForURL(url => url.searchParams.get('secao') === 'consultas');
            await page.locator('[data-secao="consultas"]').waitFor();
            await page.locator('.pe-abas a').filter({hasText: 'Visão geral'}).click();
            await page.waitForURL(url => !url.searchParams.has('secao'));
            await page.locator('[data-secao="resumo"]').waitFor();
            await page.goBack();
            await page.locator('[data-secao="consultas"]').waitFor();
            await page.goForward();
            await page.locator('[data-secao="resumo"]').waitFor();
            await conferirPlanilha(false);
        }
        // Contraste de textos e fundos compostos na interface nova.
        const contrastes = await page.locator('.perfil-executivo').evaluate(root => {
            const rgb = c => (c.match(/[\d.]+/g) || []).map(Number);
            const lum = c => c.slice(0,3).map(v => { v/=255; return v<=.04045?v/12.92:((v+.055)/1.055)**2.4; }).reduce((a,v,i)=>a+v*[.2126,.7152,.0722][i],0);
            return [...root.querySelectorAll('.pe-lien,.pe-table-date,.pe-resultado,.pe-identidade p,.pe-resume p,.pe-consulta-description,.pe-filtres label,.pe-onglets a,.pe-botao,.pe-abas a')].filter(n=>n.getClientRects().length).map(n=>{
                let bg;
                for(let e=n;e;e=e.parentElement){const c=rgb(getComputedStyle(e).backgroundColor);if(c.length===3||c[3]===1){bg=c;break;}}
                bg ||= [255,255,255];const fg=rgb(getComputedStyle(n).color);const a=lum(fg),b=lum(bg);
                return {selector:n.className, text:n.textContent.trim().slice(0,50), contrast:(Math.max(a,b)+.05)/(Math.min(a,b)+.05)};
            });
        });
        const baixos=contrastes.filter(c=>c.contrast<4.48);
        assert.deepEqual(baixos, [], `contraste ${caso} ${width} ${theme}`);
        const anterior = await page.locator('.perfil-executivo').evaluate(e => getComputedStyle(e).backgroundColor);
        const toggle = page.locator('[data-theme-toggle]:visible').first();
        if(await toggle.count()) {
            await toggle.click();
            await page.waitForFunction(old => getComputedStyle(document.querySelector('.perfil-executivo')).backgroundColor !== old, anterior);
        }
        assert.equal(requests.some(([method])=>method!=='GET'), false);
        assert.deepEqual(errors, []);
        report.push({caso,width,theme,contrasteMinimo:Math.min(...contrastes.map(c=>c.contrast)),checks:'sem overflow, Inter >=14px, planilha, foco, tema, nenhum POST'});
        await page.close();
    }
} finally {
    writeFileSync(out + '/report.json', JSON.stringify(report,null,2));
    await browser.close();
}
console.log(JSON.stringify({cenarios:report.length, out}));
