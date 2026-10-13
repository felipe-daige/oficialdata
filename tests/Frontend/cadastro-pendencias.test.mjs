import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

test('salvar perfil atualiza ambos os headers e oculta o aviso somente quando completo', () => {
    const eventos = {};
    const avisos = [0, 1].map(() => ({ hidden: false, texto: { textContent: '' }, querySelector() { return this.texto; } }));
    vm.runInNewContext(readFileSync('public/js/topbar.js', 'utf8'), {
        URL,
        window: { location: { origin: 'https://example.test', pathname: '/app/perfil', search: '' } },
        document: {
            addEventListener: (nome, fn) => { eventos[nome] = fn; },
            querySelector: () => null,
            querySelectorAll: seletor => seletor === '[data-aviso-cadastro]' ? avisos : [],
        },
    });
    eventos['cadastro:atualizado']({ detail: { pendencias: { cpf: 'CPF' } } });
    avisos.forEach(aviso => { assert.equal(aviso.hidden, false); assert.equal(aviso.texto.textContent, 'CPF'); });
    eventos['cadastro:atualizado']({ detail: { pendencias: [] } });
    avisos.forEach(aviso => { assert.equal(aviso.hidden, true); assert.equal(aviso.texto.textContent, ''); });
});
