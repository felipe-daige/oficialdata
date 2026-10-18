import { chromium } from '../../video-demo/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';

// Módulo da trilha isolado: SVG e molde reais do Blade, payload sintético no formato do
// TrilhaRelatorio (spec docs/produtos/relatorios/trilha-processamento.md §4.2). Sem rede.
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', 'oficialdata-app-test-1', 'php', '/dev/stdin'], {
    input: readFileSync(new URL('./fixtures/relatorios-trilha.php', import.meta.url)), maxBuffer: 8 * 1024 * 1024,
}));
const publicRoot = new URL('../../public/', import.meta.url);
const manifest = JSON.parse(readFileSync(new URL('build/manifest.json', publicRoot)));
const css = manifest['resources/css/app.css'].file;
const evidencia = new URL('../../storage/app/evidencias-frontend/relatorios-achados-20261014/', import.meta.url);
mkdirSync(evidencia, { recursive: true });

const ROTULO = { recebida: 'Resposta recebida', processando: 'Em consulta', espera: 'Aguardando execução', falha: 'Não concluída' };
function origem(lote, chave, nome, uf, estado, extra = {}) {
    return { lote, chave, nome, sigla: chave.toUpperCase(), uf, nacional: uf === null, estado, rotulo: ROTULO[estado],
        desfecho: null, situacao: null, apontamento: false, em: null, passou_do_prazo: false, etapa: 'principal', ...extra };
}
function trilha({ tjms = 'processando', pronto = false, motivo = null, processosEstado = 'pendente', nome = 'TJSP · certidão cível', semUf = false, privada = false } = {}) {
    const civel = origem(2, 'certidao_tjsp_civel', nome, 'SP', 'recebida', { situacao: 'positiva', apontamento: true, em: '2026-10-13T17:02:00+00:00' });
    const cndt = origem(2, 'cndt', 'CNDT', null, 'recebida', { situacao: 'negativa', em: '2026-10-13T17:01:00+00:00' });
    const ms = origem(3, 'certidao_tjms', 'TJMS · certidão cível', 'MS', tjms, tjms === 'recebida'
        ? { situacao: 'negativa', em: '2026-10-13T17:03:00+00:00' } : { passou_do_prazo: pronto });
    const principal = semUf ? [cndt] : [civel, cndt, ms];
    return {
        gerada_em: '2026-10-13T17:04:00+00:00', iniciado_em: '2026-10-13T16:58:00+00:00', concluido_em: pronto ? '2026-10-13T17:20:00+00:00' : null,
        totais: { origens: principal.length + 1, respondidas: principal.filter(o => o.estado === 'recebida').length + 1, atencao: semUf ? 0 : 1, problemas: 0 },
        ufs: semUf ? [] : { SP: { estado: 'atencao', respondidas: 1, total: 1 }, MS: { estado: tjms === 'recebida' ? 'ok' : 'consultando', respondidas: tjms === 'recebida' ? 1 : 0, total: 1 } },
        nacional: { estado: 'ok', respondidas: 2, total: 2 },
        etapas: [
            { chave: 'identificacao', rotulo: 'Identificação', estado: 'feita', motivo: null, erro: false, origens: [origem(1, 'cadastro', 'Receita Federal · cadastro', null, 'recebida', { etapa: 'identificacao', em: '2026-10-13T16:59:00+00:00' })]
                .concat(privada ? [origem(1, 'investigativa_cpf', 'Base privada · indício', null, 'recebida', { etapa: 'identificacao', situacao: 'positiva', apontamento: false })] : []) },
            { chave: 'principal', rotulo: 'Certidões', estado: pronto || processosEstado !== 'pendente' ? 'feita' : 'atual', motivo: null, erro: false, origens: principal },
            { chave: 'processos', rotulo: 'Processos', estado: pronto ? 'feita' : processosEstado, motivo, erro: false, origens: [] },
            { chave: 'montagem', rotulo: 'Montagem', estado: pronto ? 'feita' : 'pendente', motivo: null, erro: false, origens: [] },
        ],
        achados: semUf ? [] : [{ chave: 'certidao_tjsp_civel', nome, uf: 'SP', situacao: 'positiva', etapa: 'principal' }],
        agora: [civel, cndt].map(o => ({ chave: o.chave, nome: o.nome, uf: o.uf, rotulo: o.rotulo, em: o.em })),
    };
}
const aberto = { id: 7, aberto: true, pronto: false, status: 'processando' };
// PDF expirado: `pronto` (que exige arquivo) é falso, mas o pedido terminou.
const pronto = { id: 7, aberto: false, pronto: false, status: 'pronto' };

const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
try {
    for (const width of [1440, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const erros = [];
        page.on('pageerror', e => erros.push(e.message));
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/__trilha') {
                return route.fulfill({ contentType: 'text/html', body: `<!doctype html><html lang="pt-BR" data-theme="${theme}" class="${theme === 'dark' ? 'dark' : ''}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/build/${css}"><link rel="stylesheet" href="/css/relatorios.css"></head><body style="background:var(--ui-canvas);margin:0"><div hidden>${fixture.mapa}</div>${fixture.molde}<div id="relatorios-container" style="padding:16px"><section class="rel-card"><div id="rel-trilha" class="rel-trilha"></div></section><div style="height:1600px"></div></div><script src="/js/progresso-card.js"></script><script src="/js/relatorio-trilha.js"></script></body></html>` });
            }
            if (/^\/(build|css|js|images)\//.test(url.pathname)) {
                try { return await route.fulfill({ path: new URL(url.pathname.slice(1), publicRoot).pathname }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            return route.fulfill({ status: 404, body: '' });
        });
        await page.goto('https://oficialdata.com.br/__trilha');
        await page.evaluate(([t, p]) => { window.__ui = window.RelatorioTrilha.criar(document.getElementById('rel-trilha')); window.__ui.pintar(t, p); }, [trilha(), aberto]);

        // Estrutura: 4 etapas, a atual aberta, mapa e chips com o estado de cada UF.
        assert.equal(await page.locator('.rel-trilha__etapa').count(), 4);
        assert.equal(await page.locator('.rel-trilha__etapa[data-etapa="principal"]').evaluate(e => e.open), true);
        assert.equal(await page.locator('.rel-trilha__etapa[data-etapa="identificacao"]').evaluate(e => e.open), false);
        assert.equal(await page.locator('.rel-trilha__mapa g[data-mapa-uf="SP"]').getAttribute('data-estado'), 'atencao');
        assert.equal(await page.locator('.rel-trilha__mapa g[data-mapa-uf="MS"]').getAttribute('data-estado'), 'consultando');
        assert.equal(await page.locator('.rel-trilha__mapa g[data-mapa-uf="RJ"]').getAttribute('data-estado'), null);
        assert.deepEqual(await page.locator('.rel-trilha__chip').allInnerTexts(), ['MS · 0/1', 'SP · 1/1', 'Nacional · 2/2']);
        for (const altura of await page.locator('.rel-trilha__chip, .rel-trilha__painel > summary').evaluateAll(els => els.map(e => e.getBoundingClientRect().height))) {
            assert.ok(altura >= 44, `alvo de toque com ${altura}px`);
        }

        // Filtro por chip, por clique no mapa e por teclado; segundo toque limpa.
        const visiveis = () => page.locator('.rel-trilha__origem:not([hidden])').count();
        await page.locator('.rel-trilha__chip[data-filtro="SP"]').click();
        assert.equal(await visiveis(), 1);
        await page.locator('.rel-trilha__chip[data-filtro="SP"]').click();
        assert.equal(await visiveis(), 4);
        await page.locator('.rel-trilha__chip[data-filtro="BR"]').click();
        assert.equal(await visiveis(), 2);
        await page.locator('.rel-trilha__chip[data-filtro="BR"]').click();
        await page.locator('.rel-trilha__mapa g[data-mapa-uf="MS"]').focus();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('.rel-trilha__chip[data-filtro="MS"]').getAttribute('aria-pressed'), 'true');
        await page.keyboard.press('Enter');
        assert.equal(await visiveis(), 4);
        // A sigla desenhada por cima da UF também filtra (ela cobre o centro do polígono).
        await page.locator('.rel-trilha__mapa [data-mapa-rotulo="SP"]').click();
        assert.equal(await page.locator('.rel-trilha__chip[data-filtro="SP"]').getAttribute('aria-pressed'), 'true');
        await page.locator('.rel-trilha__mapa [data-mapa-rotulo="SP"]').click();
        assert.equal(await visiveis(), 4);

        // Repintura por diferença: só o TJMS muda; o nó do CNDT, a etapa aberta à mão e o filtro sobrevivem.
        await page.locator('.rel-trilha__etapa[data-etapa="identificacao"] > summary').click();
        await page.locator('.rel-trilha__chip[data-filtro="SP"]').click();
        await page.evaluate(() => { window.__cndt = document.querySelector('[data-origem="2:cndt"]'); window.__ms = document.querySelector('[data-origem="3:certidao_tjms"]'); });
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ tjms: 'recebida' }), aberto]);
        assert.equal(await page.evaluate(() => window.__cndt === document.querySelector('[data-origem="2:cndt"]')), true);
        assert.equal(await page.locator('[data-origem="3:certidao_tjms"]').getAttribute('data-estado'), 'recebida');
        assert.equal(await page.locator('.rel-trilha__etapa[data-etapa="identificacao"]').evaluate(e => e.open), true);
        assert.equal(await visiveis(), 1);
        await page.locator('.rel-trilha__chip[data-filtro="SP"]').click();

        // Motivo da etapa de processos.
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ processosEstado: 'atual', motivo: [{ uf: 'SP', tipo: 'certidao', fontes: ['certidao_tjsp_civel'], situacoes: ['positiva'] }] }), aberto]);
        assert.match(await page.locator('.rel-trilha__etapa[data-etapa="processos"] .rel-trilha__motivo').innerText(), /SP: processos consultados porque TJSP · certidão cível voltou positiva\./);
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ processosEstado: 'feita', motivo: [] }), aberto]);
        assert.equal(await page.locator('.rel-trilha__etapa[data-etapa="processos"] .rel-trilha__motivo').innerText(), 'Nenhuma pesquisa de processos foi aberta.');

        // Achados sempre expostos antes do mapa; só as respostas recentes são recolhíveis.
        const destaques = page.locator('[data-painel="achados"]');
        const respostas = page.locator('[data-painel="agora"]');
        assert.equal(await page.locator('.rel-trilha__lado, [data-aba-alvo]').count(), 0);
        assert.equal(await page.locator('[data-trilha-achados]').isVisible(), true);
        assert.match(await destaques.locator('h3').innerText(), /O que exige atenção\s+1/);
        assert.equal(await respostas.evaluate(e => e.open), false);
        const achadoFim = await destaques.evaluate(e => e.getBoundingClientRect().bottom);
        const mapaInicio = await page.locator('.rel-trilha__mapa').evaluate(e => e.getBoundingClientRect().top);
        assert.ok(achadoFim < mapaInicio);
        await respostas.locator('summary').focus();
        await page.keyboard.press('Space');
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha(), aberto]);
        assert.equal(await respostas.evaluate(e => e.open), true);
        await page.screenshot({ path: new URL(`detalhes-abertos-${width}-${theme}.png`, evidencia).pathname });
        await respostas.locator('summary').click();

        // Nome com HTML é texto; pedido sem UF mantém o mapa e explica a ausência de pesquisa estadual e conserva Nacional.
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ nome: '<img src=x onerror="window.__xss=1">' }), aberto]);
        assert.equal(await page.locator('.rel-trilha img').count(), 0);
        assert.equal(await page.evaluate(() => window.__xss), undefined);
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ privada: true }), aberto]);
        assert.doesNotMatch(await page.locator('[data-origem="1:investigativa_cpf"]').textContent(), /apontamento/);
        assert.equal(await page.locator('[data-origem="1:investigativa_cpf"]').getAttribute('data-apontamento'), '');
        assert.equal(await page.locator('[data-origem="2:certidao_tjsp_civel"]').getAttribute('data-apontamento'), '1');
        await page.locator('.rel-trilha__chip[data-filtro="SP"]').click();
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ semUf: true }), aberto]);
        assert.deepEqual(await page.locator('.rel-trilha__chip').allInnerTexts(), ['Nacional · 2/2']);
        assert.equal(await page.locator('.rel-trilha__mapa').isVisible(), true);
        assert.match(await page.locator('.rel-trilha__aviso-mapa').innerText(), /Pesquisa sem recorte por estado/);
        assert.equal(await page.locator('.rel-trilha__mapa g[data-estado]').count(), 0, 'Mapa sem UFs não deve inventar estados pesquisados');
        assert.equal(await visiveis(), 2, 'O filtro da UF removida não pode esconder as fontes nacionais');

        // Busca de bens sem cartórios em andamento, sem dar a entender que não há bens.
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ semUf: true }), { ...aberto, tipo: 'bens' }]);
        assert.equal(await page.locator('.rel-trilha__mapa').isVisible(), true);
        assert.equal(await page.locator('.rel-trilha__aviso-mapa strong').innerText(), 'Cartórios não incluídos');
        assert.match(await page.locator('.rel-trilha__aviso-mapa p').innerText(), /Nenhum estado foi selecionado para pesquisa em cartórios/);
        await page.locator('.rel-trilha__chip[data-filtro="BR"]').click();
        assert.equal(await visiveis(), 2);
        await page.locator('.rel-trilha__chip[data-filtro="BR"]').click();

        const corAntes = await page.locator('.rel-trilha__aviso-mapa').evaluate(e => getComputedStyle(e).backgroundColor);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme === 'dark' ? 'light' : 'dark');
        assert.notEqual(await page.locator('.rel-trilha__aviso-mapa').evaluate(e => getComputedStyle(e).backgroundColor), corAntes);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);

        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha(), { ...aberto, tipo: 'bens' }]);
        assert.equal(await page.locator('.rel-trilha__mapa').isVisible(), true);
        assert.equal(await page.locator('.rel-trilha__aviso-mapa').isVisible(), false);
        assert.equal(await page.locator('.rel-trilha__mapa g[data-mapa-uf="SP"]').getAttribute('data-estado'), 'atencao');
        await page.screenshot({ path: new URL(`bens-com-cartorios-${width}-${theme}.png`, evidencia).pathname });

        // Reprodução do achado: valor, inscrição, origem e pendência visíveis antes do mapa.
        const divida = trilha({ pronto: true });
        divida.achados = [{ chave: 'certidao_tjsp_civel', nome: 'CADIN Nacional', lote: 2, etapa: 'principal', situacao: 'positiva',
            detalhe: { titulo: 'Consta inscrição em dívida ativa', valor: 'R$ 6.011,53', mensagem: 'Uma inscrição encontrada.',
                fatos: ['Inscrição: 1322400449884 · Situação: Em cobrança'], origem: 'Base agregada privada; não é certidão.' } }];
        divida.pendencias = [{ nome: 'Certidão Justiça Federal', situacao: 'indeterminada', mensagem: 'TRF4 não emitiu a certidão.' }];
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [divida, pronto]);
        assert.match(await destaques.innerText(), /R\$ 6\.011,53/);
        assert.match(await destaques.innerText(), /1322400449884/);
        assert.match(await page.locator('[data-trilha-pendencias]').innerText(), /TRF4 não emitiu/);
        const corAchado = await page.locator('.rel-achado').evaluate(e => getComputedStyle(e).backgroundColor);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme === 'dark' ? 'light' : 'dark');
        assert.notEqual(await page.locator('.rel-achado').evaluate(e => getComputedStyle(e).backgroundColor), corAchado);
        await page.evaluate(t => { document.documentElement.dataset.theme = t; document.documentElement.classList.toggle('dark', t === 'dark'); }, theme);
        await page.locator('[data-trilha-ver]').focus();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('[data-origem="2:certidao_tjsp_civel"]').evaluate(e => e === document.activeElement), true);
        assert.equal(await page.locator('.rel-trilha__etapa[data-etapa="principal"]').evaluate(e => e.open), true);
        await destaques.evaluate(e => e.scrollIntoView({ block: 'start' }));
        await page.screenshot({ path: new URL(`achado-divida-${width}-${theme}.png`, evidencia).pathname });
        assert.equal(await page.locator('.rel-achado a').getAttribute('href'), '/app/consulta/lote/2');
        await page.locator('.rel-trilha__etapa[data-etapa="principal"]').evaluate(e => { e.open = false; });

        // Pronto: etapas fechadas, o que não terminou "não entrou no relatório".
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ pronto: true }), pronto]);
        assert.equal(await page.locator('.rel-trilha__etapa[open]').count(), 0);
        assert.match(await page.locator('[data-trilha-card]').textContent(), /Concluído/);
        assert.match(await page.locator('[data-origem="3:certidao_tjms"]').textContent(), /Não entrou no relatório/);

        // Pedido pronto sem UF também mantém o mapa e mantém as seções em largura completa.
        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha({ semUf: true, pronto: true }), { ...pronto, tipo: 'bens' }]);
        assert.equal(await page.locator('.rel-trilha__mapa').isVisible(), true);
        assert.equal(await page.locator('.rel-trilha__aviso-mapa strong').innerText(), 'Cartórios não incluídos');
        const disposicao = await page.evaluate(() => {
            const resumo = document.querySelector('[data-trilha-card]').getBoundingClientRect();
            const mapa = document.querySelector('.rel-trilha__mapa').getBoundingClientRect();
            return { resumoFim: resumo.bottom, resumoAltura: resumo.height, mapaInicio: mapa.top, mapaLargura: mapa.width };
        });
        assert.ok(disposicao.resumoFim < disposicao.mapaInicio, 'Resumo deve ficar acima do mapa');
        if (width === 1440) {
            assert.ok(disposicao.resumoAltura <= 100, `Resumo com ${disposicao.resumoAltura}px`);
            assert.ok(disposicao.mapaLargura >= 600, `Mapa com ${disposicao.mapaLargura}px`);
        }
        assert.equal(await page.locator('#rel-trilha-card-medida').isVisible(), false, 'Pedido concluído não precisa de barra de espera');
        assert.match(await page.locator('[data-trilha-achados]').innerText(), /Nenhum apontamento encontrado nas fontes que responderam/);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: new URL(`bens-sem-cartorios-${width}-${theme}.png`, evidencia).pathname, fullPage: true });

        // Sem rolagem lateral e tema aplicado nos tokens.
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
        const fundo = await page.locator('.rel-trilha__chip').first().evaluate(e => getComputedStyle(e).backgroundColor);
        const [r, g, b] = fundo.match(/\d+/g).map(Number);
        assert.equal((r + g + b) / 3 < 128, theme === 'dark', `fundo do chip ${fundo} no tema ${theme}`);

        await page.evaluate(([t, p]) => window.__ui.pintar(t, p), [trilha(), aberto]);
        await page.screenshot({ path: new URL(`trilha-${width}-${theme}.png`, evidencia).pathname, fullPage: false });
        await page.evaluate(() => window.__ui.destruir());
        assert.equal(await page.locator('#rel-trilha').innerHTML(), '');
        assert.deepEqual(erros, []);
        await page.close();
    }
    console.log('relatorios-trilha: ok');
} finally {
    await browser.close();
}
