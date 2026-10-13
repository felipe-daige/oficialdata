import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const codigo = readFileSync(new URL('../../public/js/topbar.js', import.meta.url), 'utf8');

test('trilha acompanha mudanças de fluxo e retorno ao editor no SPA', () => {
    const eventos = {};
    const alvo = { innerHTML: '' };
    const location = { origin: 'https://exemplo.test', pathname: '/app/atualizacao-judicial/novo', search: '' };
    vm.runInNewContext(codigo, {
        URL,
        window: {
            location,
            topbarRegistro: [
                { href: '/app/calculos', label: 'Cálculos', grupo: 'Consultas', fluxo: null },
                { href: location.pathname, label: 'Cumprimento de sentença', grupo: 'Consultas', fluxo: 'sentenca' },
                { href: location.pathname, label: 'Atualizar um valor', grupo: 'Consultas', fluxo: 'atualizacao' },
            ],
        },
        document: {
            addEventListener: (nome, fn) => { eventos[nome] = fn; },
            querySelector: (seletor) => seletor === '[data-topbar-trilha]' ? alvo : null,
            querySelectorAll: () => [],
            createElement: () => ({ set textContent(valor) { this.innerHTML = valor; } }),
        },
    });
    for (const [query, titulo] of [
        ['?fluxo=sentenca', 'Cumprimento de sentença'],
        ['?fluxo=atualizacao&processo=12', 'Atualizar um valor'],
        ['', 'Atualização judicial'],
    ]) {
        location.search = query;
        eventos['spa:navegou']({ detail: { path: location.pathname } });
        assert.ok(alvo.innerHTML.includes(titulo));
        assert.ok(alvo.innerHTML.includes('href="/app/calculos"'));
        assert.ok(!alvo.innerHTML.includes('Consultas'));
    }
    location.pathname = '/app/calculos';
    location.search = '?tipo=atualizacao';
    eventos['spa:navegou']({ detail: { path: location.pathname } });
    assert.ok(alvo.innerHTML.includes('Home'));
    assert.ok(alvo.innerHTML.includes('Cálculos'));
    assert.ok(!alvo.innerHTML.includes('Consultas'));
    assert.ok(!alvo.innerHTML.includes('href="/app/calculos"'));
});
