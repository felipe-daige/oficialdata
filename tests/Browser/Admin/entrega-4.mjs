import assert from 'node:assert/strict';
import { mkdir, readFile } from 'node:fs/promises';
import { chromium } from './playwright.mjs';

const base = process.env.ADMIN_E2E_URL || 'http://127.0.0.1:8918';
assert.match(base, /^http:\/\/(127\.0\.0\.1|172\.\d+\.\d+\.\d+):8918$/);
const destino = process.env.ADMIN_E2E_OUTPUT || '.trabalho/prints-entrega-4';
const credenciais = JSON.parse(await readFile(process.env.ADMIN_E2E_CREDENTIALS || '.trabalho/e2e/credentials.json'));
await mkdir(destino, { recursive: true });

const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH, args: ['--no-sandbox'] });
try {
    const pagina = await browser.newPage({ locale: 'pt-BR' });
    await pagina.route('**/*', rota => {
        const url = new URL(rota.request().url());
        return url.origin === base || ['blob:', 'data:'].includes(url.protocol) ? rota.continue() : rota.abort();
    });
    const erros = [];
    pagina.on('pageerror', erro => erros.push(erro.message));
    await pagina.goto(base + '/login?redirect=/app/admin');
    await pagina.locator('[name=email]').fill(credenciais.email);
    await pagina.locator('[name=password]').fill(credenciais.password);
    await pagina.locator('button[type=submit]').click();
    await pagina.waitForURL(base + '/app/admin');
    await pagina.goto(base + '/app/admin/clientes');
    const ficha = await pagina.locator('a[href*="/app/admin/clientes/"]').first().getAttribute('href');
    const usuario = new URL(ficha, base).pathname.split('/').pop();

    for (const [antiga, aba, gaveta] of [
        ['usuarios/novo', 'clientes', 'criar-conta'],
        [`usuarios/${usuario}/editar`, `clientes/${usuario}`, 'editar-cadastro'],
        [`acordos/${usuario}/editar`, `clientes/${usuario}`, 'acordo'],
        ['central', 'dinheiro', 'receita'],
        ['analytics?periodo=90&agrupar=semana', 'dinheiro', 'analytics'],
        ['analista', 'clientes', 'analista'],
        [`analista/${usuario}`, `clientes/${usuario}`, 'parecer'],
        ['pendencias', '', 'detalhes-fila'],
        ['pendencias-fontes', '', 'detalhes-fila'],
        ['certidoes-quarentena', '', 'detalhes-fila'],
        ['qualificacoes', '', 'detalhes-fila'],
        ['atendimento-assistido', '', 'detalhes-fila'],
        ['fila-credito', '', 'detalhes-fila'],
        ['bloqueios-cartorio', '', 'detalhes-fila'],
        ['remocoes-lgpd', '', 'detalhes-fila'],
        ['consultas/trilha?aba=certidoes', 'consultas', 'trilha'],
        ['consultas/trilha?aba=processos', 'consultas', 'trilha'],
        ['consultas/trilha?aba=fora', 'consultas', 'trilha'],
    ]) {
        for (const width of [1440, 390]) {
            for (const tema of ['claro', 'escuro']) {
                const caso = `${antiga.replaceAll(/\W/g, '-')}-${width}-${tema}`;
                await pagina.setViewportSize({ width, height: 900 });
                await pagina.evaluate(valor => localStorage.setItem('od-admin-tema', valor), tema);
                const resposta = await pagina.goto(base + '/app/admin/' + antiga);
                assert.equal(resposta.status(), 200, caso);
                assert.equal(new URL(pagina.url()).pathname, aba ? '/app/admin/' + aba : '/app/admin', caso);
                assert.equal(await pagina.locator('body').evaluate(el => el.classList.contains('dark')), tema === 'escuro', caso);
                const dialogo = pagina.locator(`#${gaveta}[open]`);
                await dialogo.waitFor();
                const corpo = dialogo.locator('.adm-gaveta-corpo');
                assert.ok(await corpo.evaluate(el => el.scrollWidth - el.clientWidth <= 1), `Rolagem horizontal em ${caso}`);
                await pagina.screenshot({ path: `${destino}/${caso}.png`, animations: 'disabled' });
                await pagina.keyboard.press('Escape');
                await dialogo.waitFor({ state: 'hidden' });
                console.log(caso);
            }
        }
    }

    assert.deepEqual(erros, []);
} finally {
    await browser.close();
}
