import assert from 'node:assert/strict';

// A Rede Oficial exibe as fontes e abre a descrição da fonte selecionada.
export async function conferirFontes(page, fontes) {
    const rede = page.locator('[data-processos-timeline]');
    const botoes = rede.locator('.rede-node:visible');
    const painel = rede.locator('[data-acomp-inspecao]');
    await botoes.first().waitFor();
    assert.deepEqual(await botoes.evaluateAll(els => els.map(e => e.dataset.fonte)), fontes.map(f => f.chave));
    assert.equal(await painel.isVisible(), false);
    const primeira = botoes.first();
    await primeira.click();
    assert.equal(await primeira.getAttribute('aria-pressed'), 'true');
    assert.equal(await painel.isVisible(), true);
    assert.equal(await painel.locator('strong').innerText(), fontes[0].nome);
    assert.ok((await painel.locator('p').innerText()).includes(fontes[0].rotulo));
    await primeira.click();
    assert.equal(await primeira.getAttribute('aria-pressed'), 'false');
    assert.equal(await painel.isVisible(), false);
}
