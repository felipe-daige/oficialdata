import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync, statSync } from 'node:fs';
import { createServer } from 'node:http';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { chromium } from '/var/www/html/oficialdata/video/node_modules/playwright/index.mjs';

// Regra do Felipe (17/12/2026): em Relatórios e em Consultas, todos os cards têm o mesmo tamanho e a mesma largura, no celular e
// no computador. As telas são as de verdade, com tudo à venda (fixtures/ficha-telas.php); FICHA_TELAS aponta um JSON já gerado.
const raiz = fileURLToPath(new URL('../..', import.meta.url));
const telas = JSON.parse(process.env.FICHA_TELAS ? readFileSync(process.env.FICHA_TELAS, 'utf8')
    : execFileSync(raiz + '/scripts/agente/container', ['php', 'tests/Frontend/fixtures/ficha-telas.php'], { cwd: raiz, maxBuffer: 64 << 20, stdio: ['ignore', 'pipe', 'ignore'] }));
const LARGURAS = [320, 360, 390, 430, 600, 700, 820, 861, 1024, 1100, 1280, 1366, 1440, 1920];
const tipos = { css: 'text/css', js: 'text/javascript', woff2: 'font/woff2', svg: 'image/svg+xml', png: 'image/png' };

const servidor = createServer((req, res) => {
    const caminho = new URL(req.url, 'http://x').pathname;
    const nome = caminho.slice(1);
    if (telas[nome]) {
        res.setHeader('Content-Type', 'text/html; charset=utf-8');
        // Os arquivos da página apontam para o domínio da marca; aqui saem deste servidor.
        return res.end(telas[nome].html.replaceAll('https://fichadoimovel.com.br/', '/'));
    }
    const arquivo = raiz + '/public' + caminho;
    if (!existsSync(arquivo) || !statSync(arquivo).isFile()) { res.statusCode = 404; return res.end(); }
    res.setHeader('Content-Type', tipos[caminho.split('.').pop()] || 'application/octet-stream');
    res.end(readFileSync(arquivo));
});

let base;
let browser;

before(async () => {
    await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
    base = 'http://127.0.0.1:' + servidor.address().port + '/';
    browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium' });
});
after(async () => {
    await browser?.close();
    await new Promise(resolve => servidor.close(resolve));
});

// Tamanho de cada card, o que passou da caixa e o que ficou por cima de outro texto.
const medir = seletor => {
    const cards = [...document.querySelectorAll(seletor)].filter(c => !c.closest('template'));
    // Os textos visíveis de um elemento e onde cada um foi desenhado; o que é só para leitor de tela fica de fora.
    const fora = (e, caixa) => {
        const textos = document.createTreeWalker(e, NodeFilter.SHOW_TEXT, n => n.data.trim() && !n.parentElement.closest('.a-sr, .fi-sr, [hidden]') ? 1 : 2);
        const saiu = [];
        for (let n; (n = textos.nextNode());) {
            const r = document.createRange();
            r.selectNodeContents(n);
            if ([...r.getClientRects()].some(t => t.left < caixa.left - 1 || t.right > caixa.right + 1 || t.top < caixa.top - 1 || t.bottom > caixa.bottom + 1)) saiu.push(n.data.trim().slice(0, 40));
        }
        return saiu;
    };
    return {
        cards: cards.length,
        tamanhos: [...new Set(cards.map(c => { const r = c.getBoundingClientRect(); return Math.round(r.width) + 'x' + Math.round(r.height); }))],
        // Cabe no card e, nas folhas, na área fixa do nome e da frase.
        cortados: cards.flatMap(c => [...fora(c, c.getBoundingClientRect()), ...[...c.querySelectorAll('.cs-folha__texto')].flatMap(t => fora(t, t.getBoundingClientRect()))]),
        // Mede o texto, e não a caixa: a caixa do prazo encolhe e o texto passa por cima do carimbo mesmo assim.
        sobrepostos: cards.filter(card => {
            const texto = e => { const r = document.createRange(); r.selectNodeContents(e); return r.getBoundingClientRect(); };
            const prazo = card.querySelector('.cs-folha__prazo');
            if (!prazo) return false;
            const a = texto(prazo);
            return [...card.querySelectorAll('.cs-folha__pedir, .cs-folha__fe, .cs-folha__seta')].filter(e => e.getClientRects().length).some(o => {
                const b = o.getBoundingClientRect();
                return a.right > b.left - 4 && b.right > a.left && a.bottom > b.top + 1 && b.bottom > a.top + 1;
            });
        }).map(c => c.querySelector('strong').textContent),
        rolagem: Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth),
    };
};

for (const [tela, seletor, quantos] of [['inicio', '.rl-card', 6], ['relatorios', '.rl-card', 6], ['relatorios-em-breve', '.rl-card', 6], ['consultas', '.cs-folha', 25], ['consultas-pessoa', '.cs-folha', 25]]) {
    test(tela + ': todos os cards com o mesmo tamanho, sem texto cortado', async () => {
        for (const tema of ['light', 'dark']) {
            const page = await browser.newPage({ colorScheme: tema });
            await page.goto(base + tela);
            await page.evaluate(() => document.fonts.ready);
            for (const largura of LARGURAS) {
                await page.setViewportSize({ width: largura, height: 900 });
                const m = await page.evaluate(medir, seletor);
                const onde = `${tela}, ${largura} px, ${tema}: `;
                assert.equal(m.cards, quantos, onde + 'número de cards');
                assert.equal(m.tamanhos.length, 1, onde + 'tamanhos diferentes: ' + m.tamanhos.join(', '));
                assert.deepEqual(m.cortados, [], onde + 'texto fora da caixa');
                assert.deepEqual(m.sobrepostos, [], onde + 'texto por cima do prazo');
                assert.equal(m.rolagem, 0, onde + 'página rola de lado');
            }
            await page.close();
        }
    });
}

test('a barra de baixo do celular mostra os cinco nomes inteiros', async () => {
    const page = await browser.newPage();
    await page.goto(base + 'consultas');
    await page.evaluate(() => document.fonts.ready);
    for (const largura of [320, 360, 390]) {
        await page.setViewportSize({ width: largura, height: 800 });
        const caixas = await page.evaluate(() => [...document.querySelectorAll('.a-nav-cel > a, .a-nav-cel summary')].map(e => {
            const r = document.createRange();
            r.selectNodeContents(e);
            const t = r.getBoundingClientRect();
            return [e.textContent.trim(), t.left, t.right];
        }));
        assert.deepEqual(caixas.map(c => c[0]), ['Relatórios', 'Consultas', 'Pedidos', 'Pessoas', 'Mais']);
        caixas.forEach(([nome, esquerda, direita], i) => {
            assert.ok(esquerda >= 0 && direita <= largura, `${nome} sai da tela em ${largura} px`);
            assert.ok(i === 0 || esquerda >= caixas[i - 1][2] + 1, `${nome} encosta no anterior em ${largura} px`);
        });
    }
    await page.close();
});

test('início mantém os quatro logos e o nome Sanções dentro do cartão', async () => {
    for (const tema of ['light', 'dark']) {
        const page = await browser.newPage({ colorScheme: tema });
        await page.goto(base + 'inicio');
        await page.evaluate(() => document.fonts.ready);
        const card = page.locator('.fi-catalogo a[href$="/sancoes"]');
        const grupo = await card.evaluate(a => a.closest('[data-grupo]').dataset.grupo);
        await page.locator(`.fi-catalogo__abas input[value="${grupo}"]`).evaluate(input => input.checked = true);
        for (const largura of [...LARGURAS, 761, 1101]) {
            await page.setViewportSize({ width: largura, height: 900 });
            const dentro = await card.evaluate(a => {
                const caixa = a.getBoundingClientRect();
                const itens = [...a.querySelectorAll('.fi-orgao, strong')];
                return caixa.width > 0 && itens.length === 5 && itens.every(item => {
                    const r = item.getBoundingClientRect();
                    return r.left >= caixa.left && r.right <= caixa.right && r.top >= caixa.top && r.bottom <= caixa.bottom;
                });
            });
            assert.ok(dentro, `Sanções em ${largura}px, ${tema}`);
        }
        await page.close();
    }
});
