import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

import { executarAtoCertidao, matriculaCertidao } from '../src/onr/ridigital/certidao-ato.js';
import { diaDeHoje, protocolosDoDia } from '../src/onr/ridigital/certidao-dia.js';
import { UFS_CERTIDAO, URL_ASSISTENTE, creditosDaTela, lerConfirmacaoCertidao, validarConfirmacaoCertidao, protocolarFormularioCertidao, enviarPassoPagoCertidao } from '../src/onr/ridigital/certidao-formulario.js';

const alvo = { uf: 'MS', municipio: 'Dourados', cartorio: '1', matricula: '19097', finalidade: '2',
  chave_idempotencia: '00000000-0000-4000-8000-000000000085', emolumento: 57.57 };

/** Tela 5 no formato medido em 2026-10-13 (1º RI de Dourados), sem viewstate. */
const confirmacao = ({ itens = [['01º - DOURADOS - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19097', 'R$ 57,57']],
  total = 'R$ 57,57', creditos = 'R$ 80,00', saldoCreditos = true } = {}) => `
<p> <strong>Créditos:</strong> ${creditos} </p>
<select name="Confirmacao:ddlTipoFinalidade" id="Confirmacao_ddlTipoFinalidade"><option selected="selected" value="-1">(Selecione)</option>
<option value="1">a</option><option value="2">b</option><option value="3">c</option><option value="4">d</option><option value="5">e</option></select>
<table class="table" id="Confirmacao_gdvConfirmacao"><tr><th>Detalhes</th><th>Nº</th><th>Nome do Cartório - UF</th><th>Tipo de Certidão</th>
<th>Tipo do Pedido</th><th>Prazo</th><th>Valor</th><th>Excluir</th></tr>
${itens.map((i, n) => `<tr><td></td><td>${n + 1}</td><td>${i[0]}</td><td>${i[1]}</td><td>${i[2]}</td><td>4 Hora(s) útel(eis)</td><td>${i[3]}</td><td></td></tr>`).join('')}
<tr><td></td><td></td><td></td><td></td><td></td><td>Total</td><td>${total}</td><td></td></tr></table>
${saldoCreditos ? '<a id="Confirmacao_btnSaldoCreditos" href="javascript:__doPostBack(&#39;Confirmacao$btnSaldoCreditos&#39;,&#39;&#39;)">' : ''}
<a id="Confirmacao_BtnPix" href="javascript:__doPostBack(&#39;Confirmacao$BtnPix&#39;,&#39;&#39;)"></a>
<input type="button" name="Confirmacao:btnConcluirPedido" value="Concluir Pedido" id="Confirmacao_btnConcluirPedido" disabled="disabled" />`;

test('mapa de estados do assistente: AM 3 e AP 4, como o portal escreve', () => {
  assert.deepEqual(UFS_CERTIDAO.MS, [12, 'Mato Grosso do Sul']);
  assert.equal(UFS_CERTIDAO.AM[0], 3);
  assert.equal(UFS_CERTIDAO.AP[0], 4);
  assert.equal(Object.keys(UFS_CERTIDAO).length, 27);
});

test('confirmação medida: um item deste cartório, tipo e matrícula, valor = total, créditos lidos', () => {
  const tela = lerConfirmacaoCertidao(confirmacao());
  assert.deepEqual(validarConfirmacaoCertidao(tela, alvo, { cartorioEscolhido: '01º - DOURADOS' }),
    { saldo: 80, emolumento: 57.57, credito_disponivel: true, finalidades: ['1', '2', '3', '4', '5'] });
  assert.equal(validarConfirmacaoCertidao(lerConfirmacaoCertidao(confirmacao({ saldoCreditos: false, creditos: 'R$ 38,01' })), alvo).credito_disponivel, false);
  assert.equal(creditosDaTela(confirmacao({ creditos: 'R$ 1.022,43' })), 1022.43);
});

test('confirmação que não bate com o alvo para antes do ato', () => {
  const recusadas = [
    confirmacao({ itens: [] }),
    confirmacao({ itens: [['01º - DOURADOS - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19097', 'R$ 57,57'],
      ['01º - DOURADOS - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 1', 'R$ 57,57']], total: 'R$ 115,14' }),
    confirmacao({ itens: [['02º - DOURADOS - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19097', 'R$ 57,57']] }),
    confirmacao({ itens: [['01º - DOURADOS - MT', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19097', 'R$ 57,57']] }),
    confirmacao({ itens: [['01º - DOURADOS - MS', 'Ônus e Alienações', 'Nº de Matrícula/CNM: 19097', 'R$ 57,57']] }),
    confirmacao({ itens: [['01º - DOURADOS - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19098', 'R$ 57,57']] }),
    confirmacao({ total: 'R$ 60,00' }),
    confirmacao({ creditos: 'R$ --' }),
  ];
  for (const html of recusadas) {
    assert.throws(() => validarConfirmacaoCertidao(lerConfirmacaoCertidao(html), alvo), /LAYOUT_DESCONHECIDO/);
  }
  assert.throws(() => lerConfirmacaoCertidao('<p>outra tela</p>'), /LAYOUT_DESCONHECIDO/);
});

test('o segundo POST exige confirmação ainda com mesmo imóvel e valor', async () => {
  for (const html of [confirmacao({ total: 'R$ 60,00' }), confirmacao({ itens: [['01º - OUTRA CIDADE - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19097', 'R$ 57,57']] }),
    confirmacao({ itens: [['01º - DOURADOS - MS', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 19097', 'R$ 60,00']], total: 'R$ 60,00' })]) {
    const enviados = []; const evidencias = [];
    const page = { evaluate: async (fn, args) => { enviados.push(args.etapa); return { html, campos: {}, url: URL_ASSISTENTE }; } };
    await assert.rejects(() => protocolarFormularioCertidao(page, alvo,
      { url: URL_ASSISTENTE, campos: {}, cartorio: '01º - DOURADOS', emolumento: 57.57 },
      { chave: alvo.chave_idempotencia, salvarEvidencia: async e => evidencias.push(e) }), /LAYOUT_DESCONHECIDO/);
    assert.deepEqual(enviados, ['credito']); assert.deepEqual(evidencias, ['credito']);
  }
});

test('protocolo no primeiro POST encerra; persistência antecede evidência e nenhum segundo POST', async () => {
  const ordem = [];
  const page = { evaluate: async (fn, args) => { ordem.push(args.etapa); return { html: 'P26101312345D', protocolo: 'P26101312345D' }; } };
  await assert.rejects(() => protocolarFormularioCertidao(page, alvo, { url: URL_ASSISTENTE, campos: {} },
    { chave: alvo.chave_idempotencia, registrarProtocolo: async () => ordem.push('persistir'), salvarEvidencia: async () => { ordem.push('evidencia'); throw new Error('disco cheio'); } }), /disco cheio/);
  assert.deepEqual(ordem, ['credito', 'persistir', 'evidencia']);
});

test('postback pago só aceita botão medido e não repete a escolha do saldo no submit', async () => {
  for (const tipo of ['submit', 'button']) {
    const posts = [];
    const botao = { hasAttribute: () => false, getAttribute: a => ({ name: 'Confirmacao:btnConcluirPedido', type: tipo,
      onclick: "__doPostBack('Confirmacao$btnConcluirPedido','')", value: 'Concluir Pedido' }[a] ?? null) };
    const form = { getAttribute: () => './Formulario.aspx', querySelectorAll: () => [] };
    const doc = { querySelector: () => form, querySelectorAll: () => [botao] };
    const fn = runInNewContext(`(${enviarPassoPagoCertidao.toString()})`, { URL, URLSearchParams, AbortSignal,
      DOMParser: class { parseFromString() { return doc; } }, fetch: async (url, opts) => {
        posts.push(new URLSearchParams(opts.body));
        return { ok: true, url, text: async () => 'P26101312345D' };
      } });
    const r = await fn({ etapa: 'concluir', finalidade: '2', tela: { url: URL_ASSISTENTE, html: '',
      campos: { __EVENTTARGET: 'Confirmacao$btnSaldoCreditos', __EVENTARGUMENT: 'antigo' } } });
    assert.equal(r.protocolo, 'P26101312345D'); assert.equal(posts.length, 1);
    assert.equal(posts[0].get('__EVENTTARGET'), tipo === 'submit' ? '' : 'Confirmacao$btnConcluirPedido');
    assert.equal(posts[0].get('__EVENTARGUMENT'), '');
    assert.equal(posts[0].get('Confirmacao:ddlTipoFinalidade'), '2');
  }
});

test('botão desconhecido/desabilitado nunca envia segundo ato; resposta HTTP ruim não confirma', async () => {
  for (const caso of ['desabilitado', 'desconhecido', 'http']) {
    let posts = 0;
    const botao = { hasAttribute: () => caso === 'desabilitado', getAttribute: a => ({ name: 'Confirmacao:btnConcluirPedido', type: 'button',
      onclick: caso === 'desconhecido' ? "__doPostBack('OutraAcao','')" : "__doPostBack('Confirmacao$btnConcluirPedido','')" }[a] ?? null) };
    const doc = { querySelector: () => ({ getAttribute: () => './Formulario.aspx', querySelectorAll: () => [] }), querySelectorAll: () => [botao] };
    const fn = runInNewContext(`(${enviarPassoPagoCertidao.toString()})`, { URL, URLSearchParams, AbortSignal,
      DOMParser: class { parseFromString() { return doc; } }, fetch: async url => { posts += 1; return { ok: false, url, text: async () => 'P26101312345D' }; } });
    await assert.rejects(() => fn({ etapa: 'concluir', finalidade: '2', tela: { url: URL_ASSISTENTE, html: '', campos: {} } }));
    assert.equal(posts, caso === 'http' ? 1 : 0);
  }
});

const listagem = JSON.parse(readFileSync(new URL('./fixtures/ridigital-certidao-listagem.json', import.meta.url), 'utf8'));

test('pedidos do dia na serventia, pela listagem real: CNS no 3º bloco, dia no 1º', () => {
  const lista = { tabelas: listagem, pagina: 1, paginas: 1 };
  assert.deepEqual(protocolosDoDia(lista, { cns: '062661', dia: '20261008' }), ['P26100250427D']);
  assert.deepEqual(protocolosDoDia(lista, { cns: '164368', dia: '20261008' }), ['P26100278497D']);
  assert.deepEqual(protocolosDoDia(lista, { cns: '062661', dia: '20261013' }), []);
  // Mais de uma página com a página 1 inteira de hoje: ausência não provada.
  assert.throws(() => protocolosDoDia({ ...lista, paginas: 2 }, { cns: '062661', dia: '20261008' }), /incompleta/);
  assert.deepEqual(protocolosDoDia({ ...lista, paginas: 2 }, { cns: '062661', dia: '20261013' }), []);
  assert.throws(() => protocolosDoDia({ ...lista, pagina: null }, { cns: '062661', dia: '20261008' }), /paginação/);
  assert.throws(() => protocolosDoDia({ tabelas: [], pagina: 1, paginas: 1 }, { cns: '062661', dia: '20261008' }), /grade/);
});

test('o dia é o de São Paulo, não o UTC', () => {
  assert.equal(diaDeHoje(new Date('2026-10-14T02:30:00Z')), '20261013');
  assert.equal(diaDeHoje(new Date('2026-10-14T03:30:00Z')), '20261014');
});

function fake() {
  const registros = new Map();
  const ordem = [];
  let cliques = 0;
  return {
    registros, ordem, get cliques() { return cliques; }, permitir: true, teto: 150, dia: '20261013',
    ler: async (k) => registros.get(k),
    reservar: async (k, v) => { ordem.push('reservar'); if (registros.has(k)) return false; registros.set(k, v); return true; },
    gravar: async (k, v) => { ordem.push('gravar'); registros.set(k, v); },
    preparar: async () => ({ saldo: 80, emolumento: 57.57, cns: '062661', credito_disponivel: true, finalidades: ['1', '2', '3', '4', '5'], tela: {} }),
    protocolosDoDia: async () => [],
    reconciliar: async () => [],
    protocolar: async () => { ordem.push('protocolar'); cliques += 1; return { protocolo: 'P26101312345D', saldo_depois: 22.43, etapas: ['credito', 'concluir'] }; },
  };
}

test('portão fechado não prepara, não reserva e não clica', async () => {
  const d = fake();
  d.permitir = false;
  assert.equal((await executarAtoCertidao(alvo, d)).estado, 'PROTOCOLO_DESLIGADO');
  assert.equal(d.cliques, 0);
  assert.equal(d.registros.size, 0);
});

test('pedido inválido nem prepara', async () => {
  for (const errado of [{ chave_idempotencia: 'x' }, { finalidade: '6' }, { matricula: '12345678' }, { cartorio: '0' }, { uf: 'M' }]) {
    const d = fake();
    assert.equal((await executarAtoCertidao({ ...alvo, ...errado }, d)).estado, 'PEDIDO_INVALIDO', JSON.stringify(errado));
    assert.equal(d.cliques, 0);
  }
});

test('protocolo: reserva antes do clique, gravado antes do saldo, repetição não clica', async () => {
  const d = fake();
  const r = await executarAtoCertidao(alvo, d);
  assert.equal(r.estado, 'PROTOCOLADO');
  assert.equal(r.protocolo, 'P26101312345D');
  assert.equal(r.emolumento_debitado, 57.57);
  assert.deepEqual(d.ordem.slice(0, 3), ['reservar', 'protocolar', 'gravar']);
  assert.equal((await executarAtoCertidao(alvo, d)).estado, 'JA_EXISTE');
  assert.equal(d.cliques, 1);
});

test('falha antes da reserva é NAO_ENVIADO, sem intenção gravada', async () => {
  for (const quebra of ['preparar']) {
    const d = fake();
    d[quebra] = async () => { throw new Error('SESSAO_EXPIRADA'); };
    const r = await executarAtoCertidao(alvo, d);
    assert.equal(r.estado, 'NAO_ENVIADO', quebra);
    assert.equal(d.registros.size, 0);
    assert.equal(d.cliques, 0);
  }
});

test('cotação, teto, saldo e crédito recusam antes da intenção', async () => {
  const casos = [
    [(d) => { d.preparar = async () => ({ ...await fake().preparar(), emolumento: 60 }); }, 'COTACAO_DIVERGENTE'],
    [(d) => { d.teto = 50; }, 'TETO_EXCEDIDO'],
    [(d) => { d.preparar = async () => ({ ...await fake().preparar(), saldo: 38.01 }); }, 'SEM_SALDO'],
    [(d) => { d.preparar = async () => ({ ...await fake().preparar(), credito_disponivel: false }); }, 'CREDITO_INDISPONIVEL'],
    [(d) => { d.preparar = async () => ({ ...await fake().preparar(), finalidades: ['1'] }); }, 'CREDITO_INDISPONIVEL'],
  ];
  for (const [ajuste, estado] of casos) {
    const d = fake();
    ajuste(d);
    assert.equal((await executarAtoCertidao(alvo, d)).estado, estado);
    assert.equal(d.registros.size, 0, estado);
    assert.equal(d.cliques, 0, estado);
  }
});

test('erro depois do clique: candidato único CNS/dia não prova o imóvel e nunca é adotado', async () => {
  const d = fake();
  d.protocolar = async () => { throw new Error('timeout depois do débito'); };
  d.reconciliar = async () => ['P26101399999D'];
  const r = await executarAtoCertidao(alvo, d);
  assert.equal(r.estado, 'AMBIGUO');
  assert.equal(r.protocolo, undefined);
});

test('CNM16 preserva CNS com zero e recusa serventia diferente antes do ato', async () => {
  assert.equal(matriculaCertidao('062661.2.0000019-09'), '0626612000001909');
  const cnm = '0626612000001909';
  assert.equal(cnm.length, 16);
  assert.equal((await executarAtoCertidao({ ...alvo, matricula: cnm }, fake())).estado, 'PROTOCOLADO');
  assert.equal((await executarAtoCertidao({ ...alvo, matricula: '9999992000001909' }, fake())).estado, 'PEDIDO_INVALIDO');
});

test('mudança do dia durante o preparo recusa antes do ato', async () => {
  const d = fake();
  d.diaAtual = () => '20261014';
  assert.equal((await executarAtoCertidao(alvo, d)).estado, 'NAO_ENVIADO');
  assert.equal(d.cliques, 0);
});

test('protocolo persistido antes de falhar a evidência é recuperado da própria intenção', async () => {
  const d = fake();
  d.protocolar = async (a, p, k, registrar) => { await registrar('P26101312345D'); throw new Error('disco de evidências cheio'); };
  assert.equal((await executarAtoCertidao(alvo, d)).protocolo, 'P26101312345D');
  d.permitir = false;
  assert.equal((await executarAtoCertidao(alvo, d)).estado, 'JA_EXISTE');
});

test('linha parcialmente lida e número registral inválido nunca provam ausência', () => {
  const tabelas = structuredClone(listagem);
  const grade = tabelas.find(t => t.id === 'Grid');
  grade.linhas.push({ celulas: [{ texto: 'P26101312345D' }, { texto: '?' }] });
  assert.throws(() => protocolosDoDia({ tabelas, pagina: 1, paginas: 1 }, { cns: '062661', dia: '20261013' }), /parcialmente/);
});

test('sem prova única depois do clique: AMBIGUO, e repetir nunca clica de novo', async () => {
  const d = fake();
  d.protocolar = async () => { d.ordem.push('protocolar'); return { protocolo: null, etapas: ['credito'] }; };
  d.reconciliar = async () => ['P26101399998D', 'P26101399999D'];
  assert.equal((await executarAtoCertidao(alvo, d)).estado, 'AMBIGUO');
  assert.equal((await executarAtoCertidao(alvo, d)).estado, 'AMBIGUO');
  assert.equal(d.ordem.filter((x) => x === 'protocolar').length, 1);
});

test('concorrência na mesma chave: um clique só', async () => {
  const d = fake();
  await Promise.all([executarAtoCertidao(alvo, d), executarAtoCertidao(alvo, d)]);
  assert.equal(d.cliques, 1);
});

test('mesma chave para outro imóvel nunca reaproveita o protocolo', async () => {
  const d = fake();
  await executarAtoCertidao(alvo, d);
  assert.equal((await executarAtoCertidao({ ...alvo, matricula: '9999' }, d)).estado, 'CHAVE_DIVERGENTE');
  assert.equal(d.cliques, 1);
});

// 25/11/2026: em SP capital o robô escolhe "SÃO PAULO - CAPITAL" na cidade e a grade escreve "SÃO PAULO";
// a confirmação recusava o próprio pedido ("cartório divergente").
test('confirmação aceita a capital com ou sem o sufixo, e segue recusando outra cidade', () => {
  const sp = { ...alvo, uf: 'SP', municipio: 'São Paulo', cartorio: '18', matricula: '100040' };
  const html = confirmacao({ itens: [['18º - SÃO PAULO - SP', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 100040', 'R$ 57,57']] });
  assert.equal(validarConfirmacaoCertidao(lerConfirmacaoCertidao(html), sp).emolumento, 57.57);
  assert.equal(validarConfirmacaoCertidao(lerConfirmacaoCertidao(html), { ...sp, municipio: 'SÃO PAULO - CAPITAL' }).emolumento, 57.57);
  const outra = confirmacao({ itens: [['18º - SÃO PAULO DO POTENGI - SP', 'Matrícula - Inteiro Teor', 'Nº de Matrícula/CNM: 100040', 'R$ 57,57']] });
  assert.throws(() => validarConfirmacaoCertidao(lerConfirmacaoCertidao(outra), sp), /cartório divergente/);
});
