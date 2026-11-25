import assert from 'node:assert/strict';
import test from 'node:test';

import { conferirCarrinho, creditosDaListagem, lerCarrinho, linhaDoPedido } from '../src/onr/ridigital/cadeia-carrinho.js';

const P = 'P26110644881D';
const linha = (status, { p = P, ctl = 3, botao = true } = {}) => `<tr class="list"><td><a href="javascript:fncDetalhes(&quot;46881016&quot;)"></a></td><td>${p}</td><td>20261118-1-120055-5928753-23</td><td>18/11/2026</td><td>${status}</td><td>${botao ? `<a id="Grid__ctl${ctl}_bt_gerarPagamento" href="javascript:__doPostBack('Grid$_ctl${ctl}$bt_gerarPagamento','')">Gerar Pagamento</a>` : ''}</td><td>-</td></tr>`;
const lista = (linhas, creditos = 'R$ 124,31') => `<strong>Créditos:</strong> ${creditos}<table id="Grid"><tr><td>Pedido</td></tr>${linhas}</table>`;
/** Medido em 23/11/2026. */
const carrinho = ({ p = P, s = 'S26110671774D', valor = '153,96', oculto = '153,9600', extra = '' } = {}) => `
<input name="hblnInformarCustas" type="hidden" id="hblnInformarCustas" value="True">
<input name="hvlCustasInformadas" type="hidden" id="hvlCustasInformadas" value="${oculto}">
<input name="hvlDataCustasInformadas" type="hidden" id="hvlDataCustasInformadas" value="23/11/2026 14:10:17">
<span id="lblNumeroPedido" class="fontform_site">${p}</span>
<table class="table" id="Grid" style="x"><tbody><tr class="titulo"><td>Detalhes</td><td>Protocolo</td><td>Qtd</td><td>&nbsp;Tipo de Pesquisa</td><td>Número</td><td>Valor&nbsp;</td></tr>
<tr class="list"><td><a href="javascript:fncDetalhes(&quot;64609484&quot;)"><img></a></td><td>${s}</td><td>01</td><td>&nbsp;Nº de Matrícula/CNM</td><td>1000</td><td>${valor}&nbsp;</td></tr>${extra}</tbody></table>
<input type="submit" name="btnConcluir" value="   Concluir   " id="btnConcluir">`;

test('carrinho medido', () => {
  assert.deepEqual(lerCarrinho(carrinho()), { pedido: P, valor_informado: 153.96, orcado_em: '2026-11-23T14:10:17-03:00',
    itens: [{ protocolo: 'S26110671774D', qtd: 1, numero: '1000', valor: 153.96 }] });
});

test('milhar e layout desconhecido', () => {
  assert.equal(lerCarrinho(carrinho({ valor: '1.153,96', oculto: '1153,9600' })).valor_informado, 1153.96);
  assert.throws(() => lerCarrinho('<p>x</p>'), /LAYOUT_DESCONHECIDO/);
  assert.throws(() => lerCarrinho(carrinho({ valor: '--' })), /LAYOUT_DESCONHECIDO/);
});

test('conferência: um item, deste pedido, oculto igual à grade', () => {
  const ok = conferirCarrinho(lerCarrinho(carrinho()), { protocolo: P, matricula: '1000' });
  assert.equal(ok.valor, 153.96);
  for (const c of [carrinho({ p: 'P26110000000D' }), carrinho({ oculto: '150,0000' }),
    carrinho({ extra: '<tr class="list"><td></td><td>S26110000001D</td><td>01</td><td>x</td><td>9</td><td>10,00</td></tr>' })]) {
    assert.throws(() => conferirCarrinho(lerCarrinho(c), { protocolo: P, matricula: '1000' }), /CARRINHO_DIVERGENTE/);
  }
  assert.throws(() => conferirCarrinho(lerCarrinho(carrinho()), { protocolo: P, matricula: '1001' }), /CARRINHO_DIVERGENTE/);
});

test('linha do pedido: estado e o único evento permitido', () => {
  assert.deepEqual(linhaDoPedido(lista(linha('Aguardando Pagamento')), P), { estado: 'ORCADO', status: 'Aguardando Pagamento', botao: 'Grid__ctl3_bt_gerarPagamento' });
  assert.equal(linhaDoPedido(lista(linha('Informar valor dos emolumentos', { botao: false })), P).estado, 'AGUARDANDO_CARTORIO');
  assert.equal(linhaDoPedido(lista(linha('Cancelado', { botao: false })), P).estado, 'CANCELADO');
  for (const h of [lista(''), lista(linha('Aguardando Pagamento') + linha('Aguardando Pagamento', { ctl: 4 })),
    lista(linha('Aguardando Pagamento', { botao: false })), lista(linha('Respondido'))]) {
    const r = linhaDoPedido(h, P);
    assert.equal(r.estado, 'DESCONHECIDO'); assert.equal(r.botao, null);
  }
});

test('o botão é da linha do pedido, nunca da vizinha', () => {
  const r = linhaDoPedido(lista(linha('Aguardando Pagamento', { p: 'P26110000001D', ctl: 3 }) + linha('Aguardando Pagamento', { ctl: 7 })), P);
  assert.equal(r.botao, 'Grid__ctl7_bt_gerarPagamento');
});

test('créditos da listagem', () => {
  assert.equal(creditosDaListagem(lista('')), 124.31);
  assert.equal(creditosDaListagem('<p></p>'), null);
});
