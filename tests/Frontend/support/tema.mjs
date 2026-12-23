import assert from 'node:assert/strict';

// A troca também atualiza o seletor de tema do CSS. Só medir cores depois da transição.
export async function alternarTema(page, botao, atual) {
    const esperado = atual === 'light' ? 'dark' : 'light';
    const html = page.locator('html');
    assert.equal(await html.getAttribute('data-theme'), atual);
    await botao.click();
    await page.waitForFunction(tema => {
        const raiz = document.documentElement;
        return raiz.dataset.theme === tema
            && raiz.hasAttribute('data-tema-escuro') === (tema === 'dark')
            && !raiz.hasAttribute('data-theme-reveal')
            && !document.getAnimations().some(a => a instanceof CSSTransition && (a.pending || a.playState === 'running'));
    }, esperado);
    assert.equal(await html.getAttribute('data-theme'), esperado);
    assert.equal(await page.evaluate(() => localStorage.getItem('oficialdata-theme')), esperado);
    return esperado;
}
