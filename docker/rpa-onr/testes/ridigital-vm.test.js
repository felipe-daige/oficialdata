import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { normalizarVm, detalheVm, estadoVm } from '../src/onr/ridigital/vm.js';
const fixture = JSON.parse(readFileSync(new URL('./fixtures/ridigital-vm-listagem.json', import.meta.url)));
test('grade real da PJ preserva imóvel, data, valor e download do pedido correto', () => {
 const p=normalizarVm(fixture);
 assert.equal(p.length,2);
 assert.deepEqual(p[0], {numero_pedido:'VM031239928',protocolo:'VM031239928',data:'08/10/2026',matricula:'30438',cartorio:'01º - PARAGUAÇU PAULISTA - SP',valor:'R$ 23,36',status_origem:null,itens:[{anexo_id:'31239928',nome:'Visualização de matrícula',status_origem:null}]});
 assert.equal(detalheVm(p[0].numero_pedido,p[0].itens[0].anexo_id),'https://ridigital.org.br/VisualizarMatricula/PedidoFinalizadoVM.aspx?idpedido=31239928&abrir=1&convenio=');
});
test('ação fiscal não é anexo e pedido/anexo divergentes são recusados',()=>{
 assert.throws(()=>detalheVm('VM031239928','31067994'));
 assert.throws(()=>detalheVm('../Admin','31239928'));
 const f=structuredClone(fixture); f[0].linhas[1].celulas[0].acoes=[];
 assert.deepEqual(normalizarVm(f)[0].itens,[]);
});
test('layout desconhecido falha e ausência de pedido não encerra pedido pago',()=>{
 assert.throws(()=>normalizarVm([]),/LAYOUT/);
 assert.equal(estadoVm('desconhecido'),'PROCESSANDO');
 assert.equal(estadoVm('Aguardando pagamento'),'PROCESSANDO');
});

test('leitura percorre páginas e não declara ausência sobre uma lista truncada', async () => {
  const { lerPaginasVm } = await import('../src/onr/ridigital/vm.js');
  let atual = 1;
  const paginas = { 1: [{ numero_pedido: 'VM000001' }], 2: [{ numero_pedido: 'VM000002' }] };
  const deps = { total: async () => 2, atual: async () => atual, ler: async () => paginas[atual], proxima: async () => { atual++; } };
  assert.deepEqual((await lerPaginasVm(deps)).map(p => p.numero_pedido), ['VM000001', 'VM000002']);
  await assert.rejects(lerPaginasVm({ ...deps, total: async () => 31 }), /incompleta/);
  await assert.rejects(lerPaginasVm({ ...deps, atual: async () => 1, proxima: async () => {} }), /incompleta/);
});

test('janela explícita filtra datas completas e rejeita data que não pode provar ausência', async () => {
 const { filtrarJanelaVm }=await import('../src/onr/ridigital/vm.js');
 const p=normalizarVm(fixture);
 assert.equal(filtrarJanelaVm(p,{desde:'2026-10-08',ate:'2026-10-09'}).length,1);
 assert.throws(()=>filtrarJanelaVm([{...p[0],data:'desconhecida'}],{desde:'2026-10-08'}));
 assert.throws(()=>filtrarJanelaVm(p,{desde:'ontem'}));
});

/**
 * Lote 975 (2026-10-16): a tela devolve o ÚLTIMO filtro da sessão. A "lista completa" vinha filtrada
 * pelo protocolo da busca anterior (VM031342434), o pedido protocolado minutos antes (VM031346102) não
 * aparecia, e a reconciliação concluiu "nada protocolado" sobre um ato pago.
 */
test('listagem sem protocolo limpa o filtro que a sessão trazia e confere que a tela ficou sem ele', async () => {
  const { aplicarFiltroVm } = await import('../src/onr/ridigital/vm.js');
  const tela = { numero: 'VM031342434', matricula: '40457' };
  const enviados = [];
  const d = { campos: async () => ({ ...tela }), filtrar: async v => { enviados.push(v); tela.numero = v; tela.matricula = ''; } };
  await aplicarFiltroVm(d, null);
  assert.deepEqual(enviados, ['']);
  assert.deepEqual(tela, { numero: '', matricula: '' });
});

test('filtro por protocolo é sempre reaplicado e conferido', async () => {
  const { aplicarFiltroVm } = await import('../src/onr/ridigital/vm.js');
  const tela = { numero: 'VM031346102', matricula: '' };
  const enviados = [];
  await aplicarFiltroVm({ campos: async () => ({ ...tela }), filtrar: async v => { enviados.push(v); tela.numero = v; } }, 'VM031346102');
  assert.deepEqual(enviados, ['VM031346102']);
});

test('filtro que a tela não aplicou nunca vira lista que prova ausência', async () => {
  const { aplicarFiltroVm } = await import('../src/onr/ridigital/vm.js');
  // O postback "passa", mas a tela continua com o protocolo antigo.
  const presa = { campos: async () => ({ numero: 'VM031342434', matricula: '' }), filtrar: async () => {} };
  await assert.rejects(() => aplicarFiltroVm(presa, null), /filtro da listagem VM/);
  await assert.rejects(() => aplicarFiltroVm({ campos: async () => null, filtrar: async () => {} }, null), /filtro da listagem VM/);
});
