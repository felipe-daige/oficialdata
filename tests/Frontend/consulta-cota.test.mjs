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

const selo = window.seloCotaHtml;
const diaria = { usado: 12, limite: 75, diaria: true, cheia: false, valor: 0.5 };

test('selo com dados resumidos da Clara mantém dia, ciclo, preço e bloco na dica', () => {
    const html = selo({ ...diaria, tribunais_por_consulta: 5 });
    assert.match(html, /<strong>12\/75<\/strong> hoje/);
    assert.match(html, /--uso-cota: 16%/);
    assert.match(html, /aria-label="12\/75 usadas hoje.*R\$\s0,50.*meia-noite.*5 tribunais/);
    assert.doesNotMatch(html, /quotaNote|fullQuota/);
    const mensal = selo({ ...diaria, diaria: false, eixo: 'especiais', peso: 2, volta_em: '12/01' });
    assert.match(mensal, /12\/75 especiais usadas no mês.*12\/01/);
    assert.match(mensal, /quotaNote">2 por alvo/);
    assert.match(selo({ ...diaria, diaria: false, quando: 'no teste' }), /<\/strong> no teste/);
});

test('selo preserva o custo quando o saldo não cobre a fonte, há emolumentos ou o teste acabou', () => {
    const cheia = { ...diaria, cheia: true, usado: 75 };
    assert.match(selo(cheia), /fullQuota.*75\/75.*hoje.*quotaNote">R\$\s0,50/);
    assert.match(selo({ ...cheia, usado: 74, restante: 1, peso: 2 }), /Exige 2 · R\$\s0,50/);
    assert.match(selo({ ...diaria, cartorio: true }), /quotaNote">Só emolumentos/);
    assert.match(selo({ ...cheia, cartorio: true }), /quotaNote">A partir de R\$\s0,50/);
    assert.match(selo({ ...cheia, cartorio: true }, { compacto: true }), /quotaNote">≥ R\$\s0,50/);
    const compacta = selo({ ...cheia, usado: 74, restante: 1, peso: 2 }, { compacto: true });
    assert.match(compacta, /aria-label="74\/75 usadas hoje · Exige 2 · R\$\s0,50/);
    assert.match(compacta, /quotaNote">R\$\s0,50/);
    const limite = selo({ ...cheia, teto_trial: true });
    assert.match(limite, /Limite do teste.*quotaNote">R\$\s0,50/);
    assert.doesNotMatch(limite, /75\/75|data-uso/);
});

test('selo evita repetir o preço do botão de CPF sem ocultar condições e valores diferentes', () => {
    const cheia = { ...diaria, cheia: true, usado: 75 };
    const opcoes = { precoNoBotao: 0.5 };
    const html = selo(cheia, opcoes);
    assert.doesNotMatch(html, /quotaNote/);
    assert.match(html, /aria-label="75\/75 usadas hoje · R\$\s0,50/);
    assert.match(selo(cheia, { precoNoBotao: 1 }), /quotaNote">R\$\s0,50/);
    assert.match(selo({ ...cheia, cartorio: true }, opcoes), /quotaNote">A partir de R\$\s0,50/);
    assert.match(selo({ ...cheia, usado: 74, restante: 1, peso: 2 }, opcoes), /quotaNote">Exige 2/);
});

test('selo escapa dados do histórico e conserva a descrição quando o contador é incompleto', () => {
    const rotulo = '"><img src=x>&';
    assert.equal(selo({ rotulo }), '&quot;&gt;&lt;img src=x&gt;&amp;');
    assert.equal(selo({ ...diaria, cheia: true, valor: null }, { rotulo: 'Ver preço' }), 'Ver preço');
    assert.equal(selo({ curto: '10/15' }, { rotulo: '10/15 usadas hoje', compacto: true }), '10/15');
    assert.doesNotMatch(selo({ ...diaria, rotulo, quando: rotulo, peso: rotulo }), /<img/);
    assert.match(selo({ ...diaria, usado: 83 }), /--uso-cota: 100%/);
});
