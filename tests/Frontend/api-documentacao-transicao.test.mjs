import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, existsSync } from 'node:fs';
import assert from 'node:assert/strict';

// Transição ao filtrar a documentação da API (23/11/2026). Página real de /docs; o JS e o CSS
// servidos são os da working tree, para o teste ver o código antes de qualquer cache de borda.
const root = new URL('../../public/', import.meta.url);
const url = process.env.API_DOCS_URL || 'https://api.oficialdata.com.br/docs';
const executable = process.env.CHROMIUM_PATH || '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executable) ? { executablePath: executable } : {}), args: ['--no-sandbox'] });

async function abrir(reduzir) {
    const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: reduzir ? 'reduce' : 'no-preference' });
    const erros = [];
    page.on('pageerror', e => erros.push(e.message));
    await page.route('**/{js,css}/api-documentacao.*', route => {
        const path = new URL(route.request().url()).pathname;
        route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : 'text/css' });
    });
    // Espião de rolagem: registra o `behavior` pedido sem impedir a rolagem.
    await page.addInitScript(() => {
        window.__rolagens = [];
        const original = window.scrollTo.bind(window);
        window.scrollTo = (...args) => { window.__rolagens.push(args[0]); return original(...args); };
    });
    await page.goto(url, { waitUntil: 'networkidle' });
    return { page, erros };
}

// Clique pelo DOM: `page.click` rola até o botão antes, e o teste perderia o controle da rolagem.
const clicar = (page, sel) => page.evaluate(s => document.querySelector(s).click(), sel);

const cardsAnimados = page => page.evaluate(() => [...document.querySelectorAll('[data-api-card]')]
    .filter(c => !c.hidden && c.getAnimations().length > 0).length);

try {
    // 1. Rolado para baixo, clicar categoria sobe suavemente até o topo da lista e anima os cards.
    {
        const { page, erros } = await abrir(false);
        await page.evaluate(() => window.scrollTo(0, document.querySelector('[data-api-secao="processual"]').offsetTop));
        await page.evaluate(() => { window.__rolagens = []; });
        // Sem tranco para o FIM: a lista encolhida não pode deixar a página no rodapé da lista
        // nova (o navegador limita o scrollY à nova altura na mesma hora). O salto permitido é
        // para perto do topo da lista nova, de onde a rolagem suave desliza no máximo 480px.
        const salto = await page.evaluate(() => {
            document.querySelector('button[data-api-categoria="fiscal"]').click();
            return document.querySelector('.api-ref-resultados').getBoundingClientRect().top;
        });
        assert.ok(salto >= -480 - 100, `logo após o clique, a lista nova está perto (top=${salto})`);
        const rolagens = await page.evaluate(() => window.__rolagens);
        assert.equal(rolagens.at(-1).behavior, 'smooth', 'termina em rolagem suave');
        assert.ok(await cardsAnimados(page) > 0, 'cards visíveis entram animados');
        await page.waitForTimeout(900);
        const topo = await page.evaluate(() => document.querySelector('.api-ref-resultados').getBoundingClientRect().top);
        assert.ok(topo >= 0 && topo < 200, `topo da lista à vista depois da rolagem (top=${topo})`);
        assert.deepEqual(erros, []);
        await page.close();
    }
    // 2. Já no topo da lista: não rola, só anima.
    {
        const { page } = await abrir(false);
        // Lista à vista: topo dos resultados a ~300px do topo da janela.
        await page.evaluate(() => window.scrollTo(0, document.querySelector('.api-ref-resultados').getBoundingClientRect().top + scrollY - 300));
        await page.evaluate(() => { window.__rolagens = []; });
        await clicar(page, 'button[data-api-filtro="disponivel"]');
        assert.equal((await page.evaluate(() => window.__rolagens)).length, 0, 'lista à vista: sem rolagem');
        assert.ok(await cardsAnimados(page) > 0, 'disponibilidade também anima');
        await page.close();
    }
    // 3. Busca digitada não anima nem rola (piscaria a cada tecla).
    {
        const { page } = await abrir(false);
        await page.evaluate(() => { window.__rolagens = []; });
        await page.fill('#api-ref-busca', 'tjsp');
        await page.waitForTimeout(50);
        assert.equal(await cardsAnimados(page), 0, 'busca sem animação');
        assert.equal((await page.evaluate(() => window.__rolagens)).length, 0, 'busca sem rolagem');
        await page.close();
    }
    // 4. Movimento reduzido: rolagem instantânea e nenhuma animação.
    {
        const { page } = await abrir(true);
        await page.evaluate(() => window.scrollTo(0, document.querySelector('[data-api-secao="processual"]').offsetTop));
        await page.evaluate(() => { window.__rolagens = []; });
        await clicar(page, 'button[data-api-categoria="fiscal"]');
        const rolagens = await page.evaluate(() => window.__rolagens);
        assert.equal(rolagens.length, 1);
        assert.equal(rolagens[0].behavior, 'instant', 'sem rolagem suave com movimento reduzido');
        assert.equal(await cardsAnimados(page), 0, 'sem animação com movimento reduzido');
        await page.close();
    }
    console.log('api-documentacao-transicao: ok');
} finally {
    await browser.close();
}
