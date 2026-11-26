import assert from 'node:assert/strict';
import test from 'node:test';

import { executarPedidoCadeia, lerConfirmacaoCadeia, validarConfirmacaoCadeia } from '../src/onr/ridigital/cadeia-pedido.js';

const alvo = { uf: 'SP', municipio: 'Taquaritinga', cartorio: '1', matricula: '1000', finalidade: '5',
  chave_idempotencia: '00000000-0000-4000-8000-000000000018' };

/** Medida em 18/11/2026 (Taquaritinga): sem coluna de tipo, sem linha de total, aviso de custas. */
const item = (c = '01&#186; - TAQUARITINGA - SP', m = '1000', v = 'R$ 0,00') => `<tr><td></td><td><span>1</span></td><td>${c}</td>
<td>N&#186; de Matr&#237;cula/CNM: ${m}</td><td>5 Dia(s) &#250;tel(eis)</td><td><span>${v}</span></td><td></td></tr>`;
const tela = ({ itens = item(), custas = true, concluir = true } = {}) => `
<select name="Confirmacao:ddlTipoFinalidade"><option value="-1">x</option><option value="5">e</option></select>
<table id="Confirmacao_gdvConfirmacao"><tr><th>Detalhes</th><th>Nº</th><th>Nome do Cart&#243;rio - UF</th><th>Tipo do Pedido</th><th>Prazo</th><th>Valor</th><th>Excluir</th></tr>${itens}</table>
${custas ? '<div id="Confirmacao_pnlInformarCustas">Seu pedido necessita que o cartório informe custas.</div>' : ''}
${concluir ? '<input type="button" name="Confirmacao:btnConcluirPedido" value="Concluir Pedido">' : ''}`;

test('confirmação medida da cadeia: R$ 0,00, um item, aviso de custas', () => {
  assert.deepEqual(validarConfirmacaoCadeia(lerConfirmacaoCadeia(tela()), alvo), { emolumento: 0, prazo: '5 Dia(s) útel(eis)', finalidades: ['5'] });
});

test('confirmação divergente para antes do ato', () => {
  for (const html of [tela({ itens: '' }), tela({ itens: item() + item() }), tela({ itens: item(undefined, '1001') }),
    tela({ itens: item('02&#186; - TAQUARITINGA - SP') }), tela({ itens: item('01&#186; - TAQUARI - SP') }),
    tela({ itens: item(undefined, '1000', 'R$ 12,00') }), tela({ custas: false }), tela({ concluir: false }), '<p>outra</p>']) {
    assert.throws(() => validarConfirmacaoCadeia(lerConfirmacaoCadeia(html), alvo), /LAYOUT_DESCONHECIDO/);
  }
});

const deps = (mais = {}) => {
  const disco = new Map(); const atos = [];
  return { disco, atos, d: { permitir: true, dia: '20261124',
    ler: async (k) => disco.get(k) ?? null,
    reservar: async (k, v) => { if (disco.has(k)) return false; disco.set(k, v); return true; },
    gravar: async (k, v) => { disco.set(k, v); },
    preparar: async () => ({ emolumento: 0, cns: '120055', finalidades: ['5'], tela: {} }),
    protocolar: async () => { atos.push(1); return { protocolo: 'P26110644881D' }; }, ...mais } };
};

test('um POST por chave, mesmo repetido', async () => {
  const { d, atos } = deps();
  assert.equal((await executarPedidoCadeia(alvo, d)).estado, 'PROTOCOLADO');
  const r = await executarPedidoCadeia(alvo, d);
  assert.equal(r.estado, 'JA_EXISTE'); assert.equal(r.protocolo, 'P26110644881D'); assert.equal(atos.length, 1);
});

test('timeout vira AMBIGUO com intenção em disco e nunca repete', async () => {
  const { d, disco, atos } = deps({ protocolar: async () => { atos.push(1); throw new Error('timeout'); } });
  assert.equal((await executarPedidoCadeia(alvo, d)).estado, 'AMBIGUO');
  assert.ok(disco.get(alvo.chave_idempotencia));
  assert.equal((await executarPedidoCadeia(alvo, d)).estado, 'AMBIGUO');
  assert.equal(atos.length, 1);
});

test('tipo 18 ausente no cartório, portão fechado e preparo com valor não enviam nada', async () => {
  const casos = [[{ preparar: async () => { throw new Error('TIPO_INDISPONIVEL'); } }, 'TIPO_INDISPONIVEL'],
    [{ permitir: false }, 'PROTOCOLO_DESLIGADO'],
    [{ preparar: async () => { throw new Error('rede'); } }, 'NAO_ENVIADO'],
    [{ preparar: async () => ({ emolumento: 9, cns: '120055', finalidades: ['5'] }) }, 'COTACAO_DIVERGENTE']];
  for (const [mais, estado] of casos) {
    const { d, atos } = deps(mais);
    assert.equal((await executarPedidoCadeia(alvo, d)).estado, estado); assert.equal(atos.length, 0);
  }
  const { d, atos } = deps();
  assert.equal((await executarPedidoCadeia({ ...alvo, matricula: '' }, d)).estado, 'PEDIDO_INVALIDO'); assert.equal(atos.length, 0);
});

test('mesma chave com outro imóvel é recusada', async () => {
  const { d } = deps();
  await executarPedidoCadeia(alvo, d);
  assert.equal((await executarPedidoCadeia({ ...alvo, matricula: '2' }, d)).estado, 'CHAVE_DIVERGENTE');
});

test('confirmação da cadeia aceita a capital com o sufixo do formulário', () => {
  const sp = { ...alvo, municipio: 'SÃO PAULO - CAPITAL', cartorio: '18' };
  assert.equal(validarConfirmacaoCadeia(lerConfirmacaoCadeia(tela({ itens: item('18&#186; - S&#195;O PAULO - SP') })), sp).emolumento, 0);
  assert.throws(() => validarConfirmacaoCadeia(lerConfirmacaoCadeia(tela({ itens: item('18&#186; - S&#195;O PEDRO - SP') })), sp), /LAYOUT_DESCONHECIDO/);
});
