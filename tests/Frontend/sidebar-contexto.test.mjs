import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

// Executa a guarda real de navegar(), anterior ao fetch e à restauração do histórico.
const fonte = readFileSync(new URL('../../resources/js/spa.js', import.meta.url), 'utf8');
const inicio = fonte.indexOf('            const chapeuDoCaminho =');
const fim = fonte.indexOf('            // Views persistentes', inicio);
assert.ok(inicio >= 0 && fim > inicio);
const guarda = fonte.slice(inicio, fim);

function recarrega(origem, destino) {
    const window = { location: { href: origem } };
    const contexto = { window, currentPath: origem, urlPath: destino, targetUrl: new URL(destino, 'https://example.test') };
    vm.runInNewContext(`(() => { ${guarda} })()`, contexto);
    return window.location.href === contexto.targetUrl.toString();
}

for (const painel of ['/app/dashboard', '/app/processos', '/app/consultas']) {
    test(`WhatsApp → ${painel} reconstrói sidebar, inclusive no histórico`, () => {
        assert.equal(recarrega('/app/whatsapp', painel), true);
    });
    test(`${painel} → WhatsApp reconstrói sidebar`, () => {
        assert.equal(recarrega(painel, '/app/whatsapp'), true);
    });
}

test('marketing e WhatsApp conservam a sidebar canônica em ambos os sentidos', () => {
    assert.equal(recarrega('/app/marketing', '/app/whatsapp'), false);
    assert.equal(recarrega('/app/whatsapp', '/app/marketing/funil'), false);
});

test('subrotas de WhatsApp também exigem reconstrução ao voltar ao painel', () => {
    assert.equal(recarrega('/app/whatsapp/123', '/app/dashboard'), true);
});

test('trocas internas do produto continuam SPA', () => {
    assert.equal(recarrega('/app/processos', '/app/consultas'), false);
});

test('console administrativo continua reconstruindo sidebar na saída', () => {
    assert.equal(recarrega('/app/admin/usuarios', '/app/dashboard'), true);
});

test('trilha SPA acompanha as abas Processos e Fiscal pelo registry', () => {
    const eventos = {};
    const alvo = { innerHTML: '' };
    const location = { origin: 'https://exemplo.test', pathname: '/app/processos', search: '' };
    const registro = [
        { href: '/app/processos', label: 'Processos — Monitorados', grupo: 'Processos' },
        { href: '/app/processos/acervo', label: 'Processos — Acervo', grupo: 'Processos' },
        { href: '/app/vigilancia', label: 'Processos — Vigilância', grupo: 'Processos' },
        { href: '/app/prazos', label: 'Processos — Prazos', grupo: 'Processos' },
        { href: '/app/notas', label: 'Notas Fiscais — Listagem', grupo: 'Fiscal' },
        { href: '/app/importacao/efd', label: 'Importar EFD', grupo: 'Fiscal' },
    ];
    vm.runInNewContext(readFileSync(new URL('../../public/js/topbar.js', import.meta.url), 'utf8'), {
        URL, window: { location, topbarRegistro: registro },
        document: {
            addEventListener: (nome, fn) => { eventos[nome] = fn; },
            querySelector: (seletor) => seletor === '[data-topbar-trilha]' ? alvo : null,
            querySelectorAll: () => [],
            createElement: () => ({ set textContent(valor) { this.innerHTML = valor; } }),
        },
    });
    for (const destino of registro) {
        location.pathname = destino.href;
        eventos['spa:navegou']({ detail: { path: destino.href } });
        assert.ok(alvo.innerHTML.includes(destino.grupo));
        assert.ok(alvo.innerHTML.includes(destino.label.replace(destino.grupo + ' — ', '')));
        assert.ok(!alvo.innerHTML.includes('Consultas'));
    }
});
