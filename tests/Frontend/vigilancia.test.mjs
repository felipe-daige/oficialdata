// Revisão visual e funcional de /app/vigilancia (carteira + contratação em três etapas).
// HTML real renderizado no banco de teste (fixtures/vigilancia.php, transação revertida); toda
// rota de escrita é interceptada — nenhuma assinatura, cobrança, cancelamento ou consulta real.
// Uso: node tests/Frontend/vigilancia.test.mjs
import { evidencias, phpTeste, publico } from './support/caminhos.mjs';
import {chromium} from '../Browser/Admin/playwright.mjs';
import {readFileSync, writeFileSync} from 'node:fs';
import {execFileSync} from 'node:child_process';
import assert from 'node:assert/strict';

const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', 'APP_ENV=testing', '-e', 'DB_DATABASE=oficialdata_test', '-e', 'CACHE_STORE=array',
    '-e', 'QUEUE_CONNECTION=sync', '-e', 'SESSION_DRIVER=array', ...phpTeste],
    {input: readFileSync(new URL('./fixtures/vigilancia.php', import.meta.url)), maxBuffer: 24 * 1024 * 1024}));
const out = evidencias('vigilancia-revisao-final-20261016', process.env.VIGILANCIA_CAPTURAS);
const tipos = {js: 'application/javascript', css: 'text/css', woff2: 'font/woff2', png: 'image/png', svg: 'image/svg+xml', jpg: 'image/jpeg', webp: 'image/webp'};

// Revisão com todos os estados: a real do servidor + uma linha incluída e uma recusada (sintéticas).
const previaRica = structuredClone(fixture.previa);
previaRica.linhas[2] = {...previaRica.linhas[2], inclusa: true, mensal: 0};
previaRica.linhas.push({alvo: previaRica.linhas[2].alvo, destino: '8.05|1', rotulo: 'TJBA · 1º grau', estado: 'recusada', motivo: 'Ainda não atendemos este tribunal.', mensal: 0, inclusa: false});
previaRica.incluidas = 1; previaRica.recusadas = 1; previaRica.mensal_novo = 2; previaRica.primeiro_ciclo = 2;

const browser = await chromium.launch({args: ['--no-sandbox']});
const relatorio = [];
try {
    // 1366×640 é a janela útil de um notebook comum: a contratação inteira cabe sem rolar a página.
    for (const [largura, altura] of [[1440, 960], [1366, 640], [1024, 768], [390, 844], [320, 640]]) for (const tema of ['light', 'dark']) {
        const page = await browser.newPage({viewport: {width: largura, height: altura}, reducedMotion: 'reduce'});
        const erros = [], chamadas = [], ausentes = [];
        // Em 320 px a rodada termina sem parte apta (ex.: cobrança recusada): o cartão não pode dizer sucesso.
        const modo = {previa: 'ok', lote: 'ok', recibo: 'ok', cenario: 'cheia', status: largura === 320 ? 'vazio' : 'ok'};
        page.on('pageerror', (e) => erros.push(e.message));
        page.on('dialog', (d) => d.accept());
        await page.addInitScript((t) => { try { localStorage.setItem('oficialdata-theme', t); } catch (_) {} }, tema);
        await page.route('**/*', async (route) => {
            const req = route.request(), u = new URL(req.url()), p = u.pathname;
            chamadas.push([req.method(), p]);
            if (/^\/(build|js|css|images|binary_files)\//.test(p)) {
                try { return route.fulfill({body: publico(p), contentType: tipos[p.split('.').pop()] || 'application/octet-stream'}); } catch { ausentes.push(p); return route.fulfill({status: 404, body: ''}); }
            }
            if (p === '/app/vigilancia' && req.method() === 'GET') {
                return route.fulfill({contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixture.fragmento : fixture[modo.cenario]});
            }
            if (p === '/app/vigilancia/previa') {
                if (modo.previa === 'falha') return route.fulfill({status: 503, json: {erro: 'Revisão indisponível agora.'}});
                if (modo.previa === 'sessao') return route.fulfill({status: 419, json: {}});
                return route.fulfill({json: modo.previa === 'rica' ? previaRica : fixture.previa});
            }
            if (p === '/app/vigilancia/lote') {
                await new Promise((r) => setTimeout(r, 300));
                if (modo.lote === 'conflito') return route.fulfill({status: 409, json: {erro: 'A revisão expirou ou as condições mudaram. Confira novamente antes de ativar.'}});
                if (modo.lote === 'rede') return route.abort('failed');
                return route.fulfill({json: {criadas: 2, ja_ativas: 2, mensal_novo: 2, falhas: [{parte: previaRica.linhas[2].alvo, tribunal: '8.05', grau: 1, motivo: 'Ainda não atendemos este tribunal.'}], tab_id: 'vig-fixture'}});
            }
            if (p === '/app/vigilancia/recibo-acervo') {
                return route.fulfill(modo.recibo === 'pendente' ? {status: 202, json: {estado: 'nao_confirmado'}} : {json: {criadas: 2, ja_ativas: 2, mensal_novo: 2, falhas: [], tab_id: 'vig-fixture'}});
            }
            if (p === '/app/vigilancia/status') return route.fulfill({json: modo.status === 'vazio'
                ? {estado: 'concluido', feitos: 0, total: 0, unidade: 'partes', mensagem: 'Varredura concluída.', progresso: 100, achados: 0, decorrido: 1}
                : {estado: 'concluido', feitos: 2, total: 2, unidade: 'partes', mensagem: 'Busca inicial concluída', progresso: 100, achados: 1, decorrido: 4}});
            if (/^\/app\/vigilancia\/\d+\/cadencia$/.test(p)) return route.fulfill({json: {id: 1, frequencia_dias: 30, cadencia: '1x por mês', preco_mensal: 1}});
            if (/^\/app\/vigilancia\/\d+$/.test(p)) return route.fulfill({json: {cancelada: true}});
            return route.fulfill({json: {}});
        });
        const posts = (alvo) => chamadas.filter(([m, p]) => m !== 'GET' && p === alvo).length;
        const semRolagemLateral = async (etapa) => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'rolagem horizontal em ' + etapa + ' ' + largura);
        // Desktop: a contratação ocupa a janela e só as listas rolam por dentro.
        const semRolagemDaPagina = async (etapa) => { if (largura > 900) assert.equal(await page.evaluate(() => document.documentElement.scrollHeight <= innerHeight + 1), true, 'página rola em ' + etapa + ' ' + largura + '×' + altura); };
        const foto = async (nome) => { await page.evaluate(() => scrollTo(0, 0)); await page.screenshot({path: `${out}/${nome}-${largura}-${tema}.png`, fullPage: true}); };
        const mobile = largura <= 900;
        // Contraste WCAG AA do texto visível (4,5:1; 3:1 para texto grande), sobre o fundo efetivo.
        const contrasteRuim = () => page.evaluate(() => {
            const cv = document.createElement('canvas').getContext('2d', {willReadFrequently: true});
            const rgba = (c) => { cv.clearRect(0, 0, 1, 1); cv.fillStyle = '#000'; cv.fillStyle = c; cv.fillRect(0, 0, 1, 1); const d = cv.getImageData(0, 0, 1, 1).data; return [d[0], d[1], d[2], d[3] / 255]; };
            const lum = (c) => c.slice(0, 3).map((v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }).reduce((a, v, i) => a + v * [0.2126, 0.7152, 0.0722][i], 0);
            const fundo = (el) => { const camadas = []; for (let e = el; e; e = e.parentElement) { const c = rgba(getComputedStyle(e).backgroundColor); if (c[3] > 0) camadas.push(c); if (c[3] >= 1) break; }
                return camadas.reverse().reduce((f, c) => f.map((v, i) => i < 3 ? c[i] * c[3] + v * (1 - c[3]) : 1), [255, 255, 255, 1]); };
            const ruins = [];
            document.querySelectorAll('#vigilancia-page *').forEach((el) => {
                if (![...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim()) || el.closest('[hidden], :disabled')) return;
                const s = getComputedStyle(el), r = el.getBoundingClientRect();
                if (!r.width || !r.height || s.visibility === 'hidden') return;
                const f = fundo(el), t = rgba(s.color), cor = f.map((v, i) => i < 3 ? t[i] * t[3] + v * (1 - t[3]) : 1);
                const razao = (Math.max(lum(cor), lum(f)) + 0.05) / (Math.min(lum(cor), lum(f)) + 0.05), px = parseFloat(s.fontSize);
                if (razao < ((px >= 24 || (px >= 18.66 && +s.fontWeight >= 700)) ? 3 : 4.5)) ruins.push(el.textContent.trim().slice(0, 40) + ' ' + razao.toFixed(2));
            });
            return ruins;
        });

        await page.goto('https://processos.test/app/vigilancia');
        await page.locator('#vigilancia-page').waitFor();
        await page.evaluate(() => document.fonts.ready);
        // Sem o CSS do build a tela perde as cores e o erro aparecia como contraste ruim.
        assert.deepEqual(ausentes.filter((a) => a.startsWith('/build/')), [], 'public/build desta worktree ausente ou de outro build (copie, não link)');
        await page.mouse.move(largura - 5, 5);
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), tema);

        // ── Carteira ──
        const detalheVisivel = page.locator('[data-vig-detalhe]:not([hidden])');
        assert.equal(await detalheVisivel.count(), 1);
        assert.ok((await detalheVisivel.innerText()).includes('Ação de cobrança'));
        await semRolagemLateral('carteira');
        assert.deepEqual(await contrasteRuim(), [], 'contraste na carteira ' + largura + ' ' + tema);
        await foto('carteira');

        const alvoBoreal = fixture.clientes[1];
        if (mobile) {
            assert.equal(await page.locator('.vig-lista__itens').isVisible(), false);
            await page.locator('[data-vig-seletor]').click();
            await page.locator('[data-vig-busca-carteira]').fill('boreal');
            await page.locator(`[data-vig-parte="${alvoBoreal}"]`).click();
            assert.equal(await page.locator('.vig-lista__itens').isVisible(), false);
            assert.equal(await page.locator('[data-vig-seletor-nome]').innerText(), 'Boreal Engenharia S.A.');
        } else {
            await page.locator('[data-vig-busca-carteira]').fill('boreal');
            assert.equal(await page.locator('.vig-item:visible').count(), 1);
            await page.locator(`[data-vig-parte="${alvoBoreal}"]`).click();
        }
        assert.ok((await detalheVisivel.innerText()).includes('Pausada por saldo insuficiente'));
        assert.ok(new URL(page.url()).searchParams.get('alvo') === alvoBoreal);
        await foto('carteira-pausada');
        if (!mobile) await page.locator('[data-vig-busca-carteira]').fill('sem resultado nenhum');
        if (!mobile) { await page.locator('[data-vig-carteira-vazia]').waitFor(); await page.locator('[data-vig-busca-carteira]').fill(''); }

        // Troca de frequência: Voltar desfaz sem PATCH; confirmar faz um PATCH só.
        const alvoAurora = fixture.clientes[0];
        if (mobile) { await page.locator('[data-vig-seletor]').click(); await page.locator('[data-vig-busca-carteira]').fill(''); }
        await page.locator(`[data-vig-parte="${alvoAurora}"]`).click();
        const select = page.locator(`[data-vig-detalhe="${alvoAurora}"] [data-vig-cadencia]`).first();
        const antes = await select.inputValue();
        await select.selectOption('1');
        await page.locator('#vigilancia-confirma').waitFor({state: 'visible'});
        assert.ok((await page.locator('#vigilancia-confirma').innerText()).includes('Nova mensalidade'));
        await page.screenshot({path: `${out}/confirma-frequencia-${largura}-${tema}.png`});
        await page.keyboard.press('Escape');
        await page.locator('#vigilancia-confirma').waitFor({state: 'hidden'});
        assert.equal(await select.inputValue(), antes);
        await select.selectOption('30');
        await page.locator('#vigilancia-confirma-sim').click();
        await page.waitForFunction(() => !document.querySelector('[data-vig-cadencia]')?.disabled);
        assert.equal(chamadas.filter(([m, p]) => m === 'PATCH').length, 1);
        // Encerrar pede confirmação de perigo; Voltar não envia nada.
        await page.locator(`[data-vig-detalhe="${alvoAurora}"] [data-vig-encerrar]`).first().click();
        await page.locator('#vigilancia-confirma').waitFor({state: 'visible'});
        assert.ok(await page.locator('#vigilancia-confirma-sim.vig-botao--perigo').count() === 1);
        await page.locator('#vigilancia-confirma-nao').click();
        assert.equal(chamadas.filter(([m]) => m === 'DELETE').length, 0);

        // ── Contratação: etapa 1 ──
        await page.locator('.vig-cabecalho [data-vig-nova]').click();
        await page.locator('[data-vig-etapa="cliente"]').waitFor({state: 'visible'});
        assert.equal(await page.locator('[data-vig-tela="carteira"]').isVisible(), false);
        const avancar = page.locator('[data-vig-avancar]'), voltar = page.locator('[data-vig-voltar]');
        await avancar.click();
        await page.locator('[data-vig-mensagem][role="alert"]').filter({hasText: 'Escolha ao menos um cliente'}).waitFor();
        await page.locator('[data-vig-busca-parte]').fill('nada com esse nome');
        await page.locator('[data-vig-partes-vazia]').waitFor({state: 'visible'});
        // Busca sem acento e por várias palavras; CPF com ou sem pontuação.
        await page.locator('[data-vig-busca-parte]').fill('clinica mais');
        assert.equal(await page.locator('[data-vig-parte-linha]:visible').count(), 1);
        assert.equal(await page.locator('[data-vig-parte-linha]:visible mark').innerText(), 'Clínica');
        await page.locator('[data-vig-busca-parte]').fill('529.982');
        assert.equal(await page.locator('[data-vig-parte-linha]:visible').count(), 1);
        await page.locator('[data-vig-busca-parte]').fill('52998224725');
        assert.equal(await page.locator('[data-vig-parte-linha]:visible').count(), 1);
        // Filtro "Sem vigilância" esconde quem já é vigiado.
        await page.locator('[data-vig-busca-parte]').fill('');
        await page.locator('[data-vig-filtro="livres"]').click();
        assert.equal(await page.locator(`[data-vig-parte-linha]:has([value="${fixture.clientes[0]}"])`).isVisible(), false);
        await page.locator('[data-vig-filtro="todos"]').click();
        await page.locator('[data-vig-busca-parte]').fill('aurora');
        await page.locator('[data-vig-marcar="parte"]').click();
        await page.locator('[data-vig-busca-parte]').fill('');
        await page.locator(`[data-vig-parte-opcao][value="${fixture.clientes[12]}"]`).check();
        assert.equal(await page.locator('[data-vig-parte-opcao]:checked').count(), 2);
        // Selecionados viram etiquetas removíveis; remover desmarca a caixa.
        assert.equal(await page.locator('[data-vig-chips] [data-vig-tirar]').count(), 2);
        await page.locator(`[data-vig-tirar="${fixture.clientes[12]}"]`).click();
        assert.equal(await page.locator(`[data-vig-parte-opcao][value="${fixture.clientes[12]}"]`).isChecked(), false);
        await page.locator(`[data-vig-parte-opcao][value="${fixture.clientes[12]}"]`).check();
        // Reabrir a contratação não pode apagar um rascunho nem devolver uma revisão a zero.
        assert.equal(await page.locator('.vig-cabecalho [data-vig-nova]').isVisible(), false);
        await page.locator('.vig-cabecalho [data-vig-nova]').evaluate((b) => b.click());
        assert.equal(await page.locator('[data-vig-parte-opcao]:checked').count(), 2);
        await semRolagemLateral('etapa 1');
        await semRolagemDaPagina('etapa 1');
        // Desktop: a lista rola por dentro. Celular: a lista flui na página e o rodapé fica preso à base.
        if (!mobile) assert.equal(await page.locator('.vig-opcoes').evaluate((el) => getComputedStyle(el).overflowY), 'auto', 'lista de clientes com rolagem própria no desktop');
        if (mobile) {
            assert.equal(await page.locator('.vig-opcoes').evaluate((el) => getComputedStyle(el).overflowY), 'visible');
            assert.equal(await page.locator('[data-vig-rodape]').evaluate((el) => getComputedStyle(el).position), 'sticky');
            await page.locator('[data-vig-busca-parte]').focus();
            assert.equal(await page.locator('[data-vig-rodape]').evaluate((el) => getComputedStyle(el).position), 'static', 'rodapé sai da frente com o teclado aberto');
            await page.locator('[data-vig-busca-parte]').blur();
        }
        assert.deepEqual(await contrasteRuim(), [], 'contraste na etapa 1 com seleção ' + largura + ' ' + tema);
        if (!mobile) {
            // Rodapé preso (desktop): o foco por Tab nunca fica atrás dele.
            await page.evaluate(() => scrollTo(0, 0));
            await page.locator('[data-vig-busca-parte]').focus();
            for (let i = 0; i < 32; i++) {
                await page.keyboard.press('Tab');
                const coberto = await page.evaluate(() => {
                    const el = document.activeElement;
                    if (!el?.matches('[data-vig-parte-opcao]')) return 0;
                    // Só a parte VISÍVEL do rótulo: o que passa da borda da lista já está recortado.
                    const r = el.closest('label').getBoundingClientRect(), l = el.closest('.vig-opcoes').getBoundingClientRect();
                    const rod = document.querySelector('[data-vig-rodape]').getBoundingClientRect();
                    const topo = Math.max(r.top, l.top), base = Math.min(r.bottom, l.bottom);
                    return Math.max(0, Math.min(base, rod.bottom) - Math.max(topo, rod.top));
                });
                assert.equal(coberto, 0, 'foco sob o rodapé na etapa 1 em ' + largura);
            }
        }
        await foto('etapa1-cliente');

        // ── Etapa 2 ── No celular, avançar do fim da lista abre a etapa seguinte no topo.
        if (mobile) await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight));
        await avancar.click();
        await page.locator('[data-vig-etapa="cobertura"]').waitFor({state: 'visible'});
        assert.equal(await page.evaluate(() => scrollY), 0, 'etapa 2 abre no topo ' + largura);
        await page.locator('[data-vig-destino-opcao][value="8.26|1"]').check();
        await page.locator('[data-vig-destino-opcao][value="8.26|2"]').check();
        await page.locator('input[name="vig-frequencia"][value="7"]').check();
        assert.ok((await page.locator('[data-vig-combinacoes]').innerText()).includes('= 4 combinações'));
        assert.ok((await page.locator('[data-vig-ja-destino="8.26|1"]').textContent()).includes('Já vigiada para 1 de 2'));
        assert.equal(await page.locator('label:has([data-vig-destino-opcao][value="8.26|1"])').getAttribute('data-ja'), 'parcial');
        // O bug de 27/10/2026: semanal mostrava o preço da tabela e a revisão dizia R$ 0,00. Com vaga
        // na cota e destino elegível, o cartão já diz R$ 0 — e o diário, que não usa cota, não.
        assert.equal(await page.locator('[data-vig-faixa="7"] .seloConsumo .seloPalavra').textContent(), 'Na Cota');
        assert.equal(await page.locator('[data-vig-faixa="1"] .seloConsumo').count(), 0);
        assert.ok(!(await page.locator('[data-vig-faixa="1"]').innerText()).toLowerCase().includes('na cota'));
        // O preço fora da cota não some: fica na dica do cartão.
        assert.ok((await page.locator('[data-cadencia-opcao="7"]').getAttribute('title')).includes('fora dela'));
        // Tribunal com logo, agrupado por Justiça.
        assert.ok(await page.locator('[data-vig-grupo] [data-vig-tribunal-linha] [data-logo-tribunal]').count() > 0);
        assert.ok((await page.locator('[data-vig-resumo]').innerText()).includes('na cota'));
        await semRolagemLateral('etapa 2');
        await semRolagemDaPagina('etapa 2');
        assert.deepEqual(await contrasteRuim(), [], 'contraste na etapa 2 com seleção ' + largura + ' ' + tema);
        await foto('etapa2-cobertura');
        // F5 na etapa 2 não perde clientes, tribunais nem frequência.
        await page.reload();
        await page.locator('[data-vig-etapa="cobertura"]').waitFor({state: 'visible'});
        assert.equal(await page.locator('[data-vig-parte-opcao]:checked').count(), 2);
        assert.equal(await page.locator('[data-vig-destino-opcao]:checked').count(), 2);
        assert.equal(await page.locator('input[name="vig-frequencia"]:checked').inputValue(), '7');
        // Voltar e avançar preservam as escolhas.
        await voltar.click();
        assert.equal(await page.locator('[data-vig-parte-opcao]:checked').count(), 2);
        await avancar.click();
        assert.equal(await page.locator('[data-vig-destino-opcao]:checked').count(), 2);
        assert.equal(await page.locator('input[name="vig-frequencia"]:checked').inputValue(), '7');

        // ── Etapa 3: falha da revisão, sessão vencida, depois sucesso ──
        modo.previa = 'falha';
        await avancar.click();
        await page.locator('[data-vig-mensagem][role="alert"]').filter({hasText: 'Revisão indisponível'}).waitFor();
        assert.equal(await page.locator('[data-vig-etapa="revisao"]').isVisible(), false);
        modo.previa = 'sessao';
        await avancar.click();
        await page.locator('[data-vig-mensagem]').filter({hasText: 'Sua sessão expirou'}).waitFor();
        modo.previa = 'rica';
        await avancar.click();
        await page.locator('[data-vig-etapa="revisao"]').waitFor({state: 'visible'});
        const aceite = page.locator('[data-vig-aceite]');
        assert.equal(await aceite.isChecked(), false);
        assert.equal(await avancar.isDisabled(), true);
        const textoRevisao = await page.locator('[data-vig-revisao]').innerText();
        for (const trecho of ['já vigiada', 'Ainda não atendemos']) assert.ok(textoRevisao.includes(trecho), trecho);
        // A linha coberta leva o selo da plataforma com as vagas usadas sobre o total (24/12/2026).
        assert.equal(await page.locator('[data-vig-revisao] .vig-pilula--cota .seloConsumo .seloPalavra').first().textContent(), 'Na Cota');
        assert.ok((await page.locator('[data-vig-rev-linhas]').innerText()).includes('na cota do plano'));
        assert.ok((await page.locator('[data-vig-rev-total]').innerText()).startsWith('R$'));
        assert.ok((await page.locator('[data-vig-etapa="revisao"]').innerText()).includes('Acompanhar movimentações é uma contratação separada'));
        // Mapa: SP vigiado pela Justiça Estadual; a recusada (TJBA) não pinta a Bahia.
        assert.ok((await page.locator('[data-vig-uf="SP"]').getAttribute('class')).includes('vig-mapa-uf--est'));
        assert.ok(!(await page.locator('[data-vig-uf="BA"]').getAttribute('class')).includes('vig-mapa-uf--est'));
        // Clique no estado filtra a lista; "Ver todos" desfaz.
        await page.locator('[data-vig-uf="SP"]').dispatchEvent('click');
        assert.ok((await page.locator('[data-vig-rev-sub]').innerText()).startsWith('São Paulo'));
        assert.equal(await page.locator('[data-vig-revisao] .vig-pilula--recusada.vig-pilula--apagada').count(), 1);
        await page.locator('[data-vig-foco-limpar]').click();
        assert.equal(await page.locator('[data-vig-revisao] .vig-pilula--apagada').count(), 0);
        // Condições completas sob demanda.
        await page.locator('[data-vig-condicoes]').click();
        assert.ok((await page.locator('[data-vig-condicoes-extra]').innerText()).includes('não substitui o Diário de Justiça'));
        await page.locator('[data-vig-condicoes]').click();
        await semRolagemLateral('revisão');
        await semRolagemDaPagina('revisão');
        assert.deepEqual(await contrasteRuim(), [], 'contraste na revisão ' + largura + ' ' + tema);
        await foto('etapa3-revisao');
        // F5 na revisão volta à revisão: refaz a prévia no servidor e exige o aceite de novo.
        await aceite.check();
        const previas = () => chamadas.filter(([m, p]) => m === 'POST' && p === '/app/vigilancia/previa').length;
        const previasAntes = previas();
        await page.reload();
        await page.locator('[data-vig-etapa="revisao"]').waitFor({state: 'visible'});
        assert.equal(await aceite.isChecked(), false);
        assert.equal(previas(), previasAntes + 1);
        assert.equal(await page.locator('[data-vig-parte-opcao]:checked').count(), 2);
        // Voltar e ajustar mantém escolhas e exige novo aceite.
        await voltar.click();
        await page.locator('[data-vig-etapa="cobertura"]').waitFor({state: 'visible'});
        await avancar.click();
        await page.locator('[data-vig-etapa="revisao"]').waitFor({state: 'visible'});
        assert.equal(await aceite.isChecked(), false);

        // Condições mudaram (409): volta para a etapa 2 com as escolhas.
        await aceite.check();
        modo.lote = 'conflito';
        await avancar.click();
        await page.locator('[data-vig-etapa="cobertura"]').waitFor({state: 'visible'});
        assert.ok((await page.locator('[data-vig-mensagem]').innerText()).includes('condições mudaram'));
        assert.equal(await page.locator('[data-vig-destino-opcao]:checked').count(), 2);

        // Resposta perdida: só confere o recibo, nunca reenvia; sobrevive ao F5.
        await avancar.click();
        await page.locator('[data-vig-etapa="revisao"]').waitFor({state: 'visible'});
        await aceite.check();
        modo.lote = 'rede';
        await avancar.dblclick();
        await page.getByRole('button', {name: 'Conferir ativação', exact: true}).waitFor();
        const enviados = posts('/app/vigilancia/lote');
        assert.equal(enviados, 2);
        modo.recibo = 'pendente';
        await page.reload();
        await page.getByRole('button', {name: 'Conferir ativação', exact: true}).waitFor();
        await page.getByRole('button', {name: 'Conferir ativação', exact: true}).click();
        await page.locator('[data-vig-mensagem]').filter({hasText: 'Nenhuma ativação foi registrada'}).waitFor();
        assert.equal(posts('/app/vigilancia/lote'), enviados);

        // Ativação: duplo clique envia uma vez.
        modo.lote = 'ok';
        await avancar.click();
        await page.locator('[data-vig-etapa="revisao"]').waitFor({state: 'visible'});
        await aceite.check();
        await avancar.dblclick();
        await page.locator('[data-vig-etapa="resultado"]').waitFor({state: 'visible'});
        assert.equal(posts('/app/vigilancia/lote'), enviados + 1);
        assert.ok((await page.locator('[data-vig-resultado]').innerText()).includes('Ainda não atendemos'));
        // O fim da rodada não afirma sucesso; rodada sem parte apta fica em atenção, sem "concluída".
        await page.locator('[data-progresso-card]').filter({hasText: modo.status === 'vazio' ? 'Nenhuma busca foi feita nesta rodada' : 'Primeira busca encerrada'}).waitFor({timeout: 10000});
        assert.ok(!(await page.locator('[data-progresso-card]').innerText()).includes('A partir de agora você é avisado'));
        await semRolagemLateral('resultado');
        await foto('resultado');

        // Tema alternável e navegação SPA reinicia a tela.
        const alternar = page.locator('[data-theme-toggle]:visible').first();
        await alternar.click();
        assert.equal(await page.evaluate(() => document.documentElement.dataset.theme), tema === 'light' ? 'dark' : 'light');
        await alternar.click();
        await avancar.click();
        await page.locator('[data-vig-tela="carteira"]').waitFor({state: 'visible'});
        await page.locator('.vig-cabecalho [data-vig-nova]').click();
        await page.locator('[data-vig-etapa="cliente"]').waitFor({state: 'visible'});
        assert.equal(await page.locator('[data-vig-parte-opcao]:checked').count(), 0);
        // Teclado: foco visível no primeiro cliente da etapa 1.
        await page.locator('[data-vig-busca-parte]').focus();
        await page.keyboard.press('Tab');
        assert.ok(await page.evaluate(() => !!document.activeElement && document.activeElement.matches('button, input')));

        // ── Carteira vazia ──
        modo.cenario = 'vazia';
        await page.goto('https://processos.test/app/vigilancia');
        await page.locator('.vig-vazio').first().waitFor();
        await semRolagemLateral('vazia');
        await foto('vazia');
        await page.locator('.vig-vazio [data-vig-nova]').click();
        await page.locator('[data-vig-etapa="cliente"]').waitFor({state: 'visible'});

        assert.deepEqual(erros, []);
        relatorio.push({largura, tema, verificado: 'carteira/detalhe, busca e seletor, pausa, troca de frequência (Esc e confirmação), encerrar sem envio, etapas com validação, voltar/avançar preservando, falha/419 da revisão, aceite desmarcado, 409, rede perdida + F5 + recibo sem reenvio, duplo clique, resultado e progresso' + (modo.status === 'vazio' ? ' (rodada sem parte apta)' : '') + ', contraste AA, ' + (mobile ? 'rolagem da lista devolvida à página' : 'foco fora do rodapé preso') + ', tema, SPA, teclado, vazia, sem rolagem lateral'});
        await page.close();
    }
    writeFileSync(`${out}/validacao.json`, JSON.stringify(relatorio, null, 2));
    console.log(JSON.stringify(relatorio, null, 2));
} finally {
    await browser.close();
}
