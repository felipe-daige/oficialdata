import { chromium } from '../../video/node_modules/playwright/index.mjs';
import { readFileSync, mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';

// Fixture real em transação revertida; banco exclusivo da regressão.
const database = 'oficialdata_test_redeufs_20261018';
let php = readFileSync(new URL('./fixtures/rede-oficial.php', import.meta.url), 'utf8').replaceAll("'oficialdata_test'", `'${database}'`);
php = php.replace('    $presenter = app(', `
    $linhas = array_map(fn ($uf) => ['uf' => $uf, 'exclusoes' => []], ['SP', 'MG', 'AC']);
    $lote->update(['resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'visual-multiuf', 'uf' => 'SP', 'linhas' => $linhas]]]);
    foreach (['MG', 'AC'] as $ufTeste) {
        $outro = App\\Models\\ConsultaLote::create(['user_id' => $user->id, 'status' => 'processando', 'fontes_selecionadas' => ['cnd_estadual'], 'tab_id' => 'uf-'.$ufTeste, 'total_participantes' => 1, 'creditos_cobrados' => 0, 'resultado_resumo' => ['cnd_multiuf' => ['grupo' => 'visual-multiuf', 'uf' => $ufTeste, 'linhas' => $linhas]]]);
        App\\Models\\ConsultaResultado::create(['consulta_lote_id' => $outro->id, 'alvo_tipo' => 'participante', 'participante_id' => $p1->id, 'alvo_documento' => $p1->documento, 'status' => 'sucesso', 'resultado_dados' => ['_alvo_contexto' => ['nome' => 'Empresa Exemplo Ltda.', 'uf' => $ufTeste], '_rede_execucao' => ['tab_id' => $outro->tab_id, 'fontes' => [['chave' => 'cnd_estadual', 'nome' => 'CND Estadual', 'atributos' => ['cnd_estadual']]]], '_fontes_meta' => ['cnd_estadual' => ['status' => 'sucesso', 'em' => now()->toIso8601String()]], 'cnd_estadual' => ['status' => 'regular', 'uf' => $ufTeste, 'mensagem' => str_repeat('Certificamos que não consta pendência nos registros consultados. Texto demonstrativo para revisão da mensagem oficial. ', 9)]]]);
    }
    $presenter = app(`);
php = php.replace('    echo json_encode($fixtures,', `
    foreach (App\\Models\\ConsultaResultado::whereHas('lote', fn ($q) => $q->where('user_id', $user->id))->get() as $linha) {
        $semCadastro = $linha->resultado_dados;
        foreach (['razao_social', 'situacao_cadastral', 'cnaes', 'qsa'] as $campo) unset($semCadastro[$campo]);
        unset($semCadastro['_fontes_meta']['cadastro']);
        $semCadastro['_rede_execucao']['fontes'] = array_values(array_filter($semCadastro['_rede_execucao']['fontes'] ?? [], fn ($f) => $f['chave'] !== 'cadastro'));
        $linha->update(['resultado_dados' => $semCadastro]);
    }
    $lote->update(['fontes_selecionadas' => array_values(array_diff($keys, ['cadastro']))]);
    $historico = App\\Models\\ConsultaLote::create(['user_id' => $user->id, 'status' => 'concluido', 'fontes_selecionadas' => ['cadastro'], 'total_participantes' => 1, 'creditos_cobrados' => 0]);
    App\\Models\\ConsultaResultado::create(['consulta_lote_id' => $historico->id, 'alvo_tipo' => 'participante', 'participante_id' => $p1->id, 'alvo_documento' => $p1->documento, 'status' => 'sucesso', 'consultado_em' => now()->subDays(2), 'resultado_dados' => ['_fontes_meta' => ['cadastro' => ['status' => 'sucesso']], 'razao_social' => 'Empresa Exemplo Ltda.', 'situacao_cadastral' => 'ATIVA', 'porte' => 'Empresa de pequeno porte']]);
    $fixtures['salvoHtml'] = $controller->showLote($app['request'], $lote->id)->render();
    echo json_encode($fixtures,`);
const fixture = JSON.parse(execFileSync('docker', ['exec', '-i', '-e', `DB_DATABASE=${database}`, '-e', 'CACHE_STORE=array', 'oficialdata-app-test-1', 'php'], {input: php, maxBuffer: 20 * 1024 * 1024}));
const evidence = '/tmp/rede-multiuf-validacao'; mkdirSync(evidence, {recursive: true});
const browser = await chromium.launch({headless: true, executablePath: '/root/.cache/ms-playwright/chromium-1243/chrome-linux64/chrome', args: ['--no-sandbox']});
try {
    for (const width of [1440, 390]) for (const theme of ['light', 'dark']) {
        const page = await browser.newPage({viewport: {width, height: 1100}});
        const errors = [], responses = []; let statusCalls = 0, showFinal = false, showSaved = false;
        page.on('pageerror', e => errors.push(e.message));
        await page.addInitScript(theme => {
            localStorage.setItem('oficialdata-theme', theme);
            window.EventSource = class { close() {} };
        }, theme);
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (/^\/(build|css|js|images|binary_files)\//.test(url.pathname)) {
                try { return route.fulfill({body: readFileSync('/var/www/html/oficialdata/public' + url.pathname), contentType: url.pathname.endsWith('.js') ? 'application/javascript' : url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.svg') ? 'image/svg+xml' : url.pathname.endsWith('.woff2') ? 'font/woff2' : 'image/png'}); }
                catch { return route.fulfill({status: 404, body: ''}); }
            }
            if (route.request().resourceType() === 'script') return route.fulfill({contentType: 'application/javascript', body: ''});
            if (url.searchParams.has('resposta_id')) {
                responses.push(url.pathname);
                return route.fulfill({json: {success: true, html: '<p>Resposta preservada por UF</p>'}});
            }
            if (url.searchParams.has('cnd_multiuf')) return route.fulfill({json: {success: true, pendente: true, html: '<p>Estados selecionados</p>'}});
            if (url.pathname.endsWith('/status')) {
                statusCalls++;
                // O lote aberto já terminou, mas as demais UFs ainda estão em execução.
                return route.fulfill({json: {success: true, status: 'finalizado', total_resultados: 2, rede: fixture.rede}});
            }
            if (url.pathname === `/app/consulta/lote/${fixture.id}`) return route.fulfill({contentType: 'text/html', body: showSaved ? fixture.salvoHtml : showFinal ? fixture.finalHtml : fixture.html});
            return route.fulfill({json: {success: true, data: []}});
        });
        await page.goto(`https://rede.oficialdata.test/app/consulta/lote/${fixture.id}`);
        // Isola os componentes revisados da navegação compartilhada da fixture.
        await page.addStyleTag({content: '#sidebar{visibility:hidden}'});
        await page.waitForSelector('.rede-node');
        assert.equal(await page.locator('#cnd-multiuf-painel').count(), 0);
        await page.waitForTimeout(900);
        if (await page.locator('[data-rede-anterior]').isEnabled()) await page.locator('[data-rede-anterior]').click();
        assert.equal(await page.locator('.rede-node[data-fonte="cnd_estadual:SP"] img').count(), 1);
        assert.equal(await page.locator('.rede-node[data-fonte="crf_fgts"] img').count(), 1);
        await page.locator('[data-rede-proxima]').click();
        for (const uf of ['MG', 'AC']) {
            const card = page.locator(`.rede-node[data-fonte="cnd_estadual:${uf}"]`);
            assert.equal(await card.count(), 1);
            await card.locator('img').evaluate(img => img.decode());
            await card.click();
        }
        await page.waitForTimeout(5500);
        assert(statusCalls >= 2, 'O acompanhamento deve continuar depois do primeiro lote terminar');
        assert.equal(await page.locator('.rede-oficial').count(), 1);
        assert.equal(await page.locator('.rede-node').count(), 2);
        assert(responses.some(path => path !== `/app/consulta/lote/${fixture.id}/status`));
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.screenshot({path: `${evidence}/${width}-${theme}-processamento.png`, fullPage: true});
        showFinal = true;
        await page.reload();
        await page.addStyleTag({content: '#sidebar{visibility:hidden}'});
        await page.waitForTimeout(700);
        assert.equal(await page.locator('[data-resultado-card]').count(), 2);
        assert.equal(await page.locator('[data-resultado-card]').first().locator('[data-fonte-chave="cadastro"]').count(), 1);
        for (const uf of ['MG', 'AC']) assert((await page.locator('[data-resultado-card]').first().textContent()).includes(`CND Estadual · ${uf}`));
        const estadual = page.locator('[data-resultado-card]').first().locator('[data-fonte-chave="cnd_estadual"]').filter({hasText: 'CND Estadual · MG'});
        await estadual.evaluate(card => card.dispatchEvent(new Event('consulta:selecionar-fonte', {bubbles: true})));
        const message = estadual.locator('.consulta-mensagem-longa');
        assert.equal(await message.getAttribute('open'), null);
        assert.equal(await message.locator('p').isVisible(), false);
        await message.locator('summary').focus();
        await page.keyboard.press('Enter');
        assert.equal(await message.locator('p').isVisible(), true);
        assert((await message.locator('p').textContent()).length > 320);
        assert.equal(await message.locator('.consulta-mensagem-longa__previa').isVisible(), false);
        await page.keyboard.press('Space');
        assert.equal(await message.locator('p').isVisible(), false);
        assert.equal(await message.locator('.consulta-mensagem-longa__acao').evaluate(el => getComputedStyle(el).backgroundColor), 'rgba(0, 0, 0, 0)');
        await message.screenshot({path: `${evidence}/${width}-${theme}-ver-tudo.png`});
        await page.screenshot({path: `${evidence}/${width}-${theme}-resultado.png`, fullPage: true});
        showSaved = true;
        await page.reload();
        await page.addStyleTag({content: '#sidebar{visibility:hidden}'});
        const savedCard = page.locator('[data-resultado-card]').first().locator('[data-fonte-chave="cadastro"]');
        await savedCard.waitFor({state: 'attached'});
        await savedCard.evaluate(card => card.dispatchEvent(new Event('consulta:selecionar-fonte', {bubbles: true})));
        assert.equal(await page.locator('[data-resultado-card]').first().locator('[data-fonte-chave="cadastro"]').count(), 1);
        assert.match(await savedCard.textContent(), /Dados salvos em/);
        assert.equal(await page.locator('[data-resultado-card]').first().locator('.consulta-ficha__sintese strong').first().textContent(), '5 de 7');
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        await page.screenshot({path: `${evidence}/${width}-${theme}-cadastro-salvo.png`, fullPage: true});
        assert.deepEqual(errors, []);
        await page.close();
    }
    console.log('4 cenários: cards por UF, logos, resposta do lote correto, acompanhamento agregado e resultado consolidado; desktop/celular claro/escuro.');
} finally { await browser.close(); }
