import assert from 'node:assert/strict';
import { test } from 'node:test';

globalThis.window = {};
await import('../../public/js/consulta-cota.js');

const { estimarCotaConsultas: estimar, unidadesCotaTexto: texto } = window;
const consultas = Object.freeze({ eixo: 'consultas', restante: 1, diaria: true });
const especiais = Object.freeze({ eixo: 'especiais', restante: 2, peso: 2 });
const tribunal = Object.freeze({ ...consultas, por_bloco: true, tamanho_bloco: 5 });
const celula = (alvo, cota, valor = 150) => ({ alvo, cota, valor });

test('a última unidade é compartilhada pelas fichas sem descontar ao simular de novo', () => {
    const selecao = [celula(1, consultas), celula(2, consultas), celula(2, especiais), celula(1, especiais)];
    const r = estimar(selecao);
    assert.deepEqual(r.porEixo, { consultas: 1, especiais: 2 });
    assert.deepEqual(r.linhas.map(l => l.preco), [0, 150, 0, 150]);
    assert.equal(r.total, 300);
    assert.equal(r.cobertas, 2);
    assert.equal(r.unidades, 3);
    assert.deepEqual(estimar(selecao), r);
});

test('os blocos de processos são contados por alvo, mesmo com alvos intercalados', () => {
    const r = estimar([celula(1, tribunal), celula(2, tribunal), ...Array.from({ length: 5 }, () => celula(1, tribunal))]);
    assert.deepEqual(r.porEixo, { consultas: 1 });
    assert.deepEqual(r.linhas.map(l => l.coberta), [true, false, true, true, true, true, false]);
    assert.equal(r.cobertas, 5);
    assert.equal(r.aCotar, true);
    assert.equal(r.linhas.at(-1).preco, null);
});

test('cartório sem taxa mantém emolumentos a cotar e não promete gratuidade', () => {
    const cartorio = { eixo: 'cartorio', restante: 1, cartorio: true };
    const r = estimar([celula(1, cartorio, null), celula(2, cartorio, 1000)]);
    assert.deepEqual(r.porEixo, { cartorio: 1 });
    assert.equal(r.atos, 1);
    assert.equal(r.cobertas, 0);
    assert.equal(r.aCotar, true);
    assert.equal(r.linhas[0].preco, null);
    assert.equal(r.total, 1000);
    assert.equal(texto('cartorio', 1), '1 ato sem taxa');
});

test('gratuitas e cortesias preservam a cota, o limite do teste e o peso insuficiente exibem o preço', () => {
    const r = estimar([
        celula(1, consultas, 0), celula(2, consultas), celula(3, null, 25),
        celula(1, { ...especiais, cheia: true, teto_trial: true }, 50),
        celula(2, { ...especiais, restante: 1 }, 100),
    ]);
    assert.deepEqual(r.porEixo, { consultas: 1 });
    assert.equal(r.total, 175);
    assert.equal(r.cobertas, 1);
    assert.equal(texto('especiais', 2), '2 especiais');
});
