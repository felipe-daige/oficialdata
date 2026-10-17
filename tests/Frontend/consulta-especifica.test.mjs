import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync, existsSync } from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

// Fixture Blade/shell real, gerada no banco exclusivo. Todo transporte é interceptado.
const database = process.env.CONSULTA_ESPECIFICA_DB || 'oficialdata_test';
assert.match(database, /^oficialdata_test(?:_[a-z0-9_]+)?$/, 'Exige banco de teste');
const fixture = process.env.CONSULTA_ESPECIFICA_FIXTURE
    ? JSON.parse(readFileSync(process.env.CONSULTA_ESPECIFICA_FIXTURE))
    : JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {
        input: readFileSync(new URL('./fixtures/consulta-categorias.php', import.meta.url), 'utf8')
            .replaceAll("'oficialdata_test'", `'${database}'`)
            .replace("'entradasBloqueadas' => ['telefone', 'placa']", "'entradasBloqueadas' => []"),
        maxBuffer: 20 * 1024 * 1024,
    }));
const evidence = process.env.CONSULTA_ESPECIFICA_EVIDENCIAS || '/tmp/consulta-especifica-visual';
mkdirSync(evidence, { recursive: true });
const root = new URL('../../public/', import.meta.url);
const executablePath = '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome';
const browser = await chromium.launch({ headless: true, ...(existsSync(executablePath) ? { executablePath } : {}), args: ['--no-sandbox'] });
const clientes = [1, 2].map(id => ({ id, nome: `Cliente ${id}`, documento: id === 1 ? '00000000000191' : '11222333000181', municipio: 'Campinas', uf: 'SP' }));
try {
    for (const width of [1440, 1024, 390, 320]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({ viewport: { width, height: 960 } });
        const errors = [], quotes = [], executions = [], discoveries = [];
        let failure = false, uncertain = false, recoveringThrottle = false, listPage = 1, quoteDelay = 80;
        page.on('pageerror', error => errors.push(error.message));
        await page.addInitScript(value => localStorage.setItem('oficialdata-theme', value), theme);
        await page.route('**/*', async route => {
            const req = route.request(), url = new URL(req.url()), path = url.pathname;
            if (/^\/(build|css|js|images|binary_files)\//.test(path)) {
                try { return route.fulfill({ body: readFileSync(new URL(path.slice(1), root)), contentType: path.endsWith('.js') ? 'application/javascript' : path.endsWith('.css') ? 'text/css' : path.endsWith('.woff2') ? 'font/woff2' : path.endsWith('.svg') ? 'image/svg+xml' : 'image/png' }); }
                catch { return route.fulfill({ status: 404, body: '' }); }
            }
            if (path === '/consultas') return route.fulfill({ contentType: 'text/html', body: req.headers()['x-requested-with'] ? fixture.alvos : fixture.layout });
            if (path.endsWith('/alvos/matriculas')) {
                listPage = Number(url.searchParams.get('pagina'));
                return route.fulfill({ json: { success: true, consultadas: [{ referencia: 'resultado:1', origem: 'Já consultadas', estado: 'Em emissão · resultado disponível', dados: { imovel_matricula: listPage > 1 ? '12346' : '12345', imovel_cartorio: '1', imovel_municipio: 'CAMPINAS', imovel_uf: 'SP' }, alvo_ref: 'cliente:1', alvo_nome: 'Cliente 1', data: '2026-10-17', ver_url: '/app/consulta/lote/123' }], encontradas: [{ referencia: 'bem:1', origem: 'Encontradas em consultas', estado: 'Referência encontrada; não prova propriedade', dados: { imovel_matricula: '789', imovel_uf: 'SP' } }], mais_consultadas: listPage === 1, mais_encontradas: false } });
            }
            if (path.endsWith('municipios-cartorio')) return route.fulfill({ json: { success: true, municipios: ['Campinas', 'São Paulo'] } });
            if (path.endsWith('cartorios-cartorio')) return route.fulfill({ json: { success: true, cartorios: [{ numero: 1, rotulo: '1º Registro de Imóveis' }, { numero: 2, rotulo: '2º Registro de Imóveis' }] } });
            if (path.endsWith('/alvos/cotar')) {
                quotes.push(req.postDataJSON());
                await new Promise(resolve => setTimeout(resolve, quoteDelay));
                return route.fulfill({ json: failure ? { success: false, error: 'Cotação indisponível. Tente novamente.' } : { success: true, cotacao_token: 'a'.repeat(48), custo_total_reais: 14.9, saldo_suficiente: true, saldo_disponivel_reais: 100, preco_estimado: false } });
            }
            if (path.endsWith('/alvos/executar')) {
                executions.push(req.postDataJSON());
                if (recoveringThrottle) return route.fulfill({ status: 429, json: { success: false, message: 'Aguarde para recuperar' } });
                if (uncertain) return route.abort();
                return route.fulfill({ status: 422, json: { success: false, pedido_recusado_sem_execucao: true, error: 'O valor mudou. Confira uma nova cotação.' } });
            }
            if (path.endsWith('/alvos/descobrir-nome')) {
                discoveries.push(req.postDataJSON());
                return route.fulfill({ json: { success: true, selecao_token: 'b'.repeat(48), preco: 1, candidatos: [{ documento: '52998224725', nome: 'Maria Silva', nascimento: '01/01/1980' }, { documento: '11144477735', nome: 'Maria Silva', nascimento: '02/02/1985' }] } });
            }
            if (path.includes('/nova/clientes')) return route.fulfill({ json: { success: true, data: clientes } });
            if (path === '/app/conta/resumo-plano') return route.fulfill({ contentType: 'text/html', body: fixture.resumoPlano });
            if (path === '/api/csrf-token') return route.fulfill({ json: { csrf_token: 'test' } });
            if (['script', 'stylesheet'].includes(req.resourceType())) return route.fulfill({ body: '', contentType: req.resourceType() === 'script' ? 'application/javascript' : 'text/css' });
            return route.fulfill({ json: { success: true, data: [], grupos: [], encontrados: [], pagination: { total: 0 }, atalhos: [] } });
        });
        const shot = async name => {
            await page.screenshot({ path: `${evidence}/${width}-${theme}-${name}.png` });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            assert.equal(await page.locator('#ca-especifica').evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);
        };
        await page.goto('http://localhost/consultas');
        await page.locator('tr[data-ref="cliente:1"]').waitFor();
        await page.locator('#ca-campo').fill('52998224725');
        assert.equal(await page.locator('#ca-campo').inputValue(), '529.982.247-25');
        await page.locator('#ca-campo').fill('11222333000181');
        assert.equal(await page.locator('#ca-campo').inputValue(), '11.222.333/0001-81');
        await page.locator('#ca-campo').fill('');
        await page.locator('[data-entrada=telefone]').click();
        await page.locator('#ca-especifica[open]').waitFor();
        assert.equal(await page.locator('#ce-associacao-campo').isVisible(), false, 'Telefone não exige associação anterior');
        assert.equal(executions.length, 0);
        await page.locator('#ce-acao').click();
        assert.equal(quotes.length, 0, 'Campos vazios não podem cotar');
        assert.equal(await page.locator('#ce-valor').getAttribute('aria-invalid'), 'true');
        assert.equal(await page.locator('#ce-valor').evaluate(el => el === document.activeElement), true);
        assert.match(await page.locator('#ce-form-erro-ce-valor').innerText(), /telefone com DDD/);
        assert.match(await page.locator('#ce-form-erro-ce-finalidade').innerText(), /pelo menos 10 caracteres/);
        assert.equal(await page.locator('#ce-associacao').getAttribute('aria-invalid'), null, 'Associação oculta não gera erro');
        await shot('telefone-campos-obrigatorios');
        await page.locator('#ce-valor').fill('11');
        assert.equal(await page.locator('#ce-valor').getAttribute('aria-invalid'), 'true', 'Número incompleto mantém aviso');
        await page.locator('#ce-valor').fill('+55 (55) 98765-4321');
        assert.equal(await page.locator('#ce-valor').inputValue(), '+55 (55) 98765-4321', 'DDI e DDD 55 preservados');
        assert.equal(await page.locator('#ce-valor').getAttribute('aria-invalid'), null);
        await page.locator('#ce-valor').fill('1134567890');
        assert.equal(await page.locator('#ce-valor').inputValue(), '(11) 3456-7890');
        await page.locator('#ce-valor').fill('11987654321');
        assert.equal(await page.locator('#ce-valor').inputValue(), '(11) 98765-4321');
        await page.locator('#ce-finalidade').fill('Verificação de contrato solicitada');
        assert.equal(await page.locator('#ce-form [aria-invalid=true]').count(), 0);
        quoteDelay = 500;
        await page.locator('#ce-acao').click();
        await page.keyboard.press('Escape');
        await page.locator('[data-entrada=placa]').click();
        await page.waitForTimeout(600);
        assert.equal(await page.locator('#ce-revisao').isVisible(), false, 'Cotação atrasada sobrescreveu outro serviço');
        assert.match(await page.locator('#ce-titulo').innerText(), /veicular/);
        await page.keyboard.press('Escape');
        await page.locator('[data-entrada=telefone]').click();
        assert.equal(await page.locator('#ce-valor').inputValue(), '(11) 98765-4321', 'Reabertura mantém máscara');
        quoteDelay = 80;
        failure = true;
        await page.locator('#ce-acao').click();
        await page.getByText('Cotação indisponível. Tente novamente.', { exact: true }).waitFor();
        failure = false;
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Solicitar por R$' }).waitFor();
        await shot('telefone-confirmacao');
        assert.equal(quotes.at(-1).alvo_ref, null);
        const surface = await page.locator('#ca-especifica').evaluate(el => getComputedStyle(el).backgroundColor);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme === 'light' ? 'dark' : 'light');
        assert.notEqual(await page.locator('#ca-especifica').evaluate(el => getComputedStyle(el).backgroundColor), surface);
        await page.evaluate(value => document.documentElement.dataset.theme = value, theme);
        await page.keyboard.press('Tab');
        assert.equal(await page.locator('#ca-especifica').evaluate(el => el.contains(document.activeElement)), true, 'Foco saiu do modal');
        assert.equal(executions.length, 0);
        await page.locator('#ce-valor').fill('11987654322');
        assert.equal(await page.locator('#ce-revisao').isVisible(), false);
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Solicitar por R$' }).waitFor();
        await page.locator('#ce-acao').dblclick();
        await page.getByText('O valor mudou. Confira uma nova cotação.', { exact: true }).waitFor();
        assert.equal(executions.length, 1, 'Duplo clique enviou duas execuções');
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('[data-entrada=telefone]').evaluate(el => el === document.activeElement), true);
        await page.locator('tr[data-ref="cliente:1"]').click();
        await page.locator('tr[data-ref="cliente:2"]').click();
        await page.locator('[data-entrada=placa]').click();
        assert.equal(await page.locator('#ce-associacao').inputValue(), '', 'Vários alvos exigem escolha');
        await page.locator('#ce-acao').click();
        assert.equal(await page.locator('#ce-associacao').getAttribute('aria-invalid'), 'true');
        await page.locator('#ce-valor').fill('abc-1d23!');
        assert.equal(await page.locator('#ce-valor').inputValue(), 'ABC1D23');
        await page.locator('#ce-finalidade').fill('Verificação de contrato veicular');
        await page.locator('#ce-associacao').selectOption('cliente:2');
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Solicitar por R$' }).waitFor();
        assert.equal(quotes.at(-1).alvo_ref, 'cliente:2');
        assert.equal(quotes.at(-1).fonte, 'confirmacao_veicular');
        await shot('placa-confirmacao');
        await page.keyboard.press('Escape');
        await page.locator('[data-entrada=imovel]').click();
        assert.equal(await page.locator('#ce-dados').isVisible(), false, 'Matrícula apareceu antes da escolha do serviço');
        await shot('matricula-servico');
        await page.locator('[name=servico][value=registradores_certidao]').check();
        await page.locator('[data-ce-item="0"]').waitFor();
        const beforeIncompleteProperty = quotes.length;
        await page.locator('#ce-acao').click();
        assert.equal(quotes.length, beforeIncompleteProperty);
        assert.equal(await page.locator('#ce-uf').getAttribute('aria-invalid'), 'true');
        assert.equal(await page.locator('#ce-municipio').getAttribute('aria-invalid'), 'true');
        assert.equal(await page.locator('#ce-cartorio-numero').getAttribute('aria-invalid'), 'true');
        await page.locator('#ce-valor').fill('ab 12.345/6!');
        assert.equal(await page.locator('#ce-valor').inputValue(), 'AB12.345/6');
        await page.locator('#ce-acervo summary').click();
        await page.locator('#ce-uf').scrollIntoViewIfNeeded();
        await shot('matricula-campos-obrigatorios');
        await page.locator('#ce-acervo summary').click();
        await page.locator('[data-ce-item="0"]').click();
        await page.waitForFunction(() => document.querySelector('#ce-cartorio-numero').value === '1');
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Solicitar por R$' }).waitFor();
        assert.equal(quotes.at(-1).fonte, 'registradores_certidao', 'Histórico trocou inteiro teor por visualização');
        assert.match(await page.locator('#ce-revisao').innerText(), /emolumentos/);
        await shot('matricula-confirmacao');
        await page.locator('#ce-acervo summary').click();
        const before = executions.length;
        assert.equal(await page.locator('#ce-lista a').first().getAttribute('target'), '_blank');
        assert.match(await page.locator('#ce-lista a').first().innerText(), /sem cobrança/);
        assert.equal(executions.length, before);
        await page.locator('[name=servico][value=registradores_matricula]').check();
        assert.equal(await page.locator('#ce-revisao').isVisible(), false);
        await page.locator('#ce-mais').click();
        await page.waitForFunction(() => document.querySelectorAll('.ce-item').length >= 4);
        assert.equal(listPage, 2);
        await page.locator('#ce-uf').selectOption('RJ');
        assert.equal(await page.locator('#ce-cartorio-numero').inputValue(), '');
        await page.locator('#ce-manual').click();
        assert.equal(await page.locator('#ce-valor').inputValue(), '');
        await page.keyboard.press('Escape');
        await page.locator('[data-entrada=nome]').click();
        await page.locator('#ca-nome-form [name=nome]').fill('Maria');
        await page.locator('#ca-nome-buscar').click();
        assert.equal(discoveries.length, 0, 'Nome incompleto não inicia busca paga');
        assert.equal(await page.locator('#ca-nome-form [name=nome]').evaluate(el => el === document.activeElement), true);
        await page.screenshot({ path: `${evidence}/${width}-${theme}-nome-campos-obrigatorios.png` });
        await page.locator('#ca-nome-form [name=nome]').fill('Maria  Silva123');
        assert.equal(await page.locator('#ca-nome-form [name=nome]').inputValue(), 'Maria Silva');
        await page.locator('#ca-nome-form [name=finalidade]').fill('Verificação contratual autorizada');
        assert.equal(await page.locator('#ca-nome-form [aria-invalid=true]').count(), 0);
        assert.equal(discoveries.length, 0);
        await page.locator('#ca-nome-buscar').click();
        await page.locator('#ca-nome-candidatos input').first().waitFor();
        assert.equal(await page.locator('#ca-nome-candidatos input:checked').count(), 0);
        assert.equal(await page.locator('#ca-nome-guardar').isDisabled(), true);
        await page.screenshot({ path: `${evidence}/${width}-${theme}-homonimos.png` });
        await page.keyboard.press('Escape');
        await page.locator('[data-entrada=telefone]').click();
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Solicitar por R$' }).waitFor();
        uncertain = true;
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Recuperar solicitação' }).waitFor();
        const lastQuoteCount = quotes.length;
        await page.keyboard.press('Escape');
        await page.locator('[data-entrada=placa]').click();
        await page.getByRole('heading', { name: 'Recuperar solicitação enviada' }).waitFor();
        recoveringThrottle = true;
        await page.locator('#ce-acao').click();
        await page.getByRole('button', { name: 'Recuperar solicitação' }).waitFor();
        assert.equal(quotes.length, lastQuoteCount, 'Envio incerto criou cotação nova');
        assert.equal(executions.at(-1).cotacao_token, executions.at(-2).cotacao_token);
        await shot('envio-incerto');
        assert.deepEqual(errors, []);
        await page.close();
        console.log(`${width}/${theme}: máscaras, avisos por campo, modais, cotação, homônimos e recuperação aprovados`);
    }
} finally { await browser.close(); }
