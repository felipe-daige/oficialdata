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

// Selo de consumo (24/12/2026): a mesma pílula de <x-selo-consumo>, com as usadas sobre o total.
const { seloConsumo, seloCota } = window;
const diaria = { usado: 12, limite: 75, diaria: true, cheia: false, valor: 0.5 };
const textoSelo = html => html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();

test('selo da cota: usadas sobre o total, azul até 79% e âmbar a partir de 80%', () => {
    const html = seloCota(diaria);
    assert.equal(textoSelo(html), 'Na Cota 12/75 Hoje');
    assert.match(html, /<span class="seloApoio">12\/75<\/span><span class="seloPeriodo">Hoje<\/span>/);
    assert.match(html, /^<span class="seloConsumo" role="img" aria-label="Na Cota, 12 de 75 Usadas Hoje" title="12 de 75 Usadas Hoje">/);
    assert.match(html, /stroke-dasharray="16 100"/);
    assert.match(seloCota({ ...diaria, usado: 60 }), /class="seloConsumo seloFim"/);
    assert.doesNotMatch(seloCota({ ...diaria, usado: 59 }), /seloFim/);
    assert.match(seloCota({ ...diaria, diaria: false }), /Usadas no Mês/);
    assert.match(seloCota({ ...diaria, diaria: false, trial: true }), /Usadas no Teste/);
    // Peso e bloco de tribunais mudam a conta e vão na dica.
    assert.match(seloCota({ ...diaria, peso: 2, tribunais_por_consulta: 5 }), /title="12 de 75 Usadas Hoje\. Conta 2 por Alvo\. Até 5 Tribunais por Consulta"/);
});

test('cota acabada fica cinza e a linha passa a mostrar o preço', () => {
    const cheia = { ...diaria, cheia: true, usado: 75 };
    const html = seloCota(cheia);
    assert.match(html, /^<span class="seloPar"><span class="seloConsumo seloAcabou"/);
    assert.equal(textoSelo(html), 'Cota do Dia Acabou R$ 0,50');
    assert.equal(textoSelo(seloCota({ ...cheia, usado: 74, restante: 1, peso: 2 })), 'Cota Insuficiente 74/75 Hoje R$ 0,50');
    assert.equal(textoSelo(seloCota({ ...cheia, teto_trial: true })), 'Limite do Teste R$ 0,50');
    assert.equal(textoSelo(seloCota({ ...cheia, diaria: false })), 'Cota do Mês Acabou R$ 0,50');
    // O cartório na cota mostra os atos; acabado, o preço é o mínimo.
    assert.equal(textoSelo(seloCota({ ...diaria, usado: 1, limite: 3, cartorio: true })), 'Cartório 1/3 Hoje');
    assert.match(seloCota({ ...diaria, usado: 1, limite: 3, cartorio: true }), /1 de 3 Atos Usados Hoje/);
    assert.equal(textoSelo(seloCota({ ...cheia, usado: 3, limite: 3, cartorio: true })), 'Cota do Dia Acabou A Partir de R$ 0,50');
});

test('selo evita repetir o preço do botão, menos no cartório', () => {
    const cheia = { ...diaria, cheia: true, usado: 75 };
    assert.doesNotMatch(seloCota(cheia, { precoNoBotao: 0.5 }), /seloPago/);
    assert.match(seloCota(cheia, { precoNoBotao: 1 }), /seloPago/);
    assert.match(seloCota({ ...cheia, limite: 3, usado: 3, cartorio: true }, { precoNoBotao: 0.5 }), /A Partir de/);
});

test('grátis com limite conta as usadas; sem limite diz Ilimitado; preço pago não tem contador', () => {
    assert.equal(textoSelo(seloConsumo({ tipo: 'gratis', usado: 3, limite: 15 })), 'Grátis 3/15 Hoje');
    assert.equal(textoSelo(seloConsumo({ tipo: 'gratis', usado: 15, limite: 15 })), 'Grátis Volta Amanhã');
    assert.equal(textoSelo(seloConsumo({ tipo: 'gratis', usado: 15, limite: 15 }, { curto: true })), 'Volta Amanhã');
    assert.equal(textoSelo(seloConsumo({ tipo: 'ilimitado' })), 'Grátis Ilimitado');
    assert.match(seloConsumo({ tipo: 'ilimitado' }), /seloIlimitado/);
    assert.equal(textoSelo(seloConsumo({ tipo: 'pago', valor: 3.9 })), 'R$ 3,90');
    assert.equal(textoSelo(seloConsumo({ tipo: 'pago', valor: 11.62, a_partir: true })), 'A Partir de R$ 11,62');
    assert.doesNotMatch(seloConsumo({ tipo: 'pago', valor: 3.9 }), /title=|seloApoio/);
});

test('no topo o nome do eixo fica mesmo no fim, e sem números não se inventa contador', () => {
    assert.equal(textoSelo(seloConsumo({ tipo: 'cota', palavra: 'Consultas', usado: 18, limite: 75, diaria: true })), 'Consultas 18/75 Hoje');
    const fim = seloConsumo({ tipo: 'cota', palavra: 'Consultas', usado: 75, limite: 75, diaria: true });
    assert.match(fim, /seloAcabou/);
    assert.equal(textoSelo(fim), 'Consultas 75/75 Hoje');
    assert.equal(textoSelo(seloConsumo({ tipo: 'cota' })), 'Na Cota');
    assert.doesNotMatch(seloConsumo({ tipo: 'cota' }), /seloApoio|title=/);
    // Usadas a partir do que resta, quando o servidor só manda o restante.
    assert.equal(textoSelo(seloConsumo({ tipo: 'cota', restante: 70, limite: 75 })), 'Na Cota 5/75 no Mês');
});

test('o período vem depois do contador e some onde não cabe ou a cota é estoque', () => {
    assert.equal(textoSelo(seloConsumo({ tipo: 'cota', palavra: 'Especiais', usado: 0, limite: 5 })), 'Especiais 0/5 no Mês');
    assert.equal(textoSelo(seloConsumo({ tipo: 'cota', usado: 1, limite: 3, trial: true })), 'Na Cota 1/3 no Teste');
    // curto e periodo: false deixam o período só na dica.
    for (const opcoes of [{ curto: true }, { periodo: false }]) {
        const html = seloCota(diaria, opcoes);
        assert.equal(textoSelo(html), 'Na Cota 12/75');
        assert.doesNotMatch(html, /seloPeriodo/);
        assert.match(html, /title="12 de 75 Usadas Hoje"/);
    }
    // Sem contador, não há período.
    assert.doesNotMatch(seloCota({ ...diaria, cheia: true, usado: 75 }), /seloPeriodo/);
    assert.doesNotMatch(seloConsumo({ tipo: 'gratis', usado: 15, limite: 15 }), /seloPeriodo/);
});

test('selo escapa o texto que vem do servidor', () => {
    assert.doesNotMatch(seloConsumo({ tipo: 'cota', palavra: '"><img src=x>', usado: 1, limite: 2 }), /<img/);
    assert.equal(seloCota(null), '');
});
