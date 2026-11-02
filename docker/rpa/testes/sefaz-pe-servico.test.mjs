import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { ServicoPe, socketConsentidoPe } from '../src/sefaz-pe/servico.mjs';
import { createServer } from 'node:http';
import { WebSocketServer } from 'ws';

test('handshake PE aguarda consentimento atrasado e respeita orçamento próprio', async t => {
  const http = createServer();
  const wss = new WebSocketServer({ noServer: true });
  const sockets = new Set();
  http.on('connection', socket => { sockets.add(socket);socket.on('close', () => sockets.delete(socket)); });
  http.on('upgrade', (req, socket, head) => {
    setTimeout(() => { if (!socket.destroyed) wss.handleUpgrade(req, socket, head, ws => ws.close()); }, 100);
  });
  await new Promise(resolve => http.listen(0, '127.0.0.1', resolve));
  t.after(async () => { for (const s of sockets) s.destroy();wss.close();await new Promise(r => http.close(r)); });
  const url = `ws://127.0.0.1:${http.address().port}`;
  const conectar = ms => new Promise(resolve => {
    const Socket = socketConsentidoPe(ms), ws = new Socket(url);
    ws.on('open', () => { resolve(true);ws.close(); });
    ws.on('error', () => resolve(false));
  });
  assert.equal(await conectar(20), false);
  assert.equal(await conectar(2000), true);
});

const documento = '63112970000107';
const pdf = Buffer.from('%PDF-1.4\nfixture local\n%%EOF');
const sha256 = createHash('sha256').update(pdf).digest('hex');
async function fixture(t, captura) {
  const dir = await mkdtemp('/tmp/pe-servico-teste-');
  let conexoes = 0, desconexoes = 0;
  const pagina = { url: () => 'https://atendimento.sefaz.pe.gov.br/portalsefaz',
    avaliar: async () => ({ tipo_cnpj: true }), soltar: async () => {} };
  const browser = { isConnected: () => true, pages: async () => [pagina],
    disconnect: async () => { desconexoes++; } };
  const servico = new ServicoPe({ perfil: () => dir, saida: () => join(dir, 'atos'),
    conectar: async () => { conexoes++;return browser; }, capturar: captura });
  t.after(async () => { await servico.soltar();await rm(dir, { recursive: true }); });
  return { servico, dir, conexoes: () => conexoes, desconexoes: () => desconexoes };
}

test('sem configuração não pede consentimento nem inicia navegador', async () => {
  const s = new ServicoPe({ perfil: () => '', conectar: () => assert.fail('Não conectar') });
  assert.equal((await s.preparar()).estado, 'RPA_NAO_CONFIGURADO');
});

test('sondagem usa só DOM carregado, sem preparar conexão, navegar ou emitir', async t => {
  const s = new ServicoPe({ conectar: () => assert.fail('Não conectar') });
  assert.equal((await s.sondar()).estado, 'AGUARDANDO_HUMANO');
  const f = await fixture(t, () => assert.fail('Não emitir'));
  await f.servico.preparar();await f.servico.preparando;
  f.servico.browser.pages = async () => [{ url: () => 'https://atendimento.sefaz.pe.gov.br/portalsefaz',
    avaliar: async () => ({ documentos: [{ url: 'https://atendimento.sefaz.pe.gov.br/portalsefaz',
      pronto: 'complete', marcadores: { exigeLogin: true }, formularios: [] }] }), soltar: async () => {} }];
  const r = await f.servico.sondar();assert.equal(r.emissao, false);
  assert.equal(r.estados[0].estado, 'AGUARDANDO_LOGIN_HUMANO');assert.equal(f.conexoes(), 1);
});

test('consulta sem sessão e alvo não homologado não reconectam ou emitem', async () => {
  const s = new ServicoPe({ conectar: () => assert.fail('Consulta nunca conecta'), capturar: () => assert.fail('Sem emissão') });
  assert.equal((await s.consultar({ documento })).codigo, 'AGUARDANDO_HUMANO');
  assert.equal((await s.consultar({ documento: '19131243000197' })).codigo, 'ALVO_NAO_HOMOLOGADO');
});

test('sonda expõe contrato público somente do GPF exato, sem DOM bruto ou valores pessoais', async t => {
  const f = await fixture(t, () => assert.fail('Não emitir'));
  await f.servico.preparar();await f.servico.preparando;
  const url = 'https://efisco.sefaz.pe.gov.br/sfi_trb_gpf/PREmitirCertidaoNegativaNarrativaDebitoFiscal';
  const contrato = { url, pronto: 'complete', marcadores: { gpf: true }, status: 200,
    formularios: [{ nome: 'frm', campos: [{ nome: 'tipo', tipo: 'select-one', visivel: true,
      opcoes: [{ rotulo: 'CNPJ', codigo: '2' }] }] }], scripts: [], linksPublicos: [],
    corpo: 'NUNCA_EXPORTAR', valores: 'SEGREDO' };
  f.servico.browser.pages = async () => [{ url: () => url,
    avaliar: async () => ({ documentos: [contrato, { ...contrato, url: 'https://efisco.sefaz.pe.gov.br/outra' }] }),
    soltar: async () => {} }];
  const r = await f.servico.sondar();assert.equal(r.contratos_gpf.length, 1);
  assert.equal(r.contratos_gpf[0].formularios[0].campos[0].opcoes[0].rotulo, 'CNPJ');
  assert.doesNotMatch(JSON.stringify(r), /NUNCA_EXPORTAR|SEGREDO/);assert.equal(r.emissao, false);
});

test('preparações concorrentes compartilham uma conexão consentida e encerramento só desconecta', async t => {
  const f = await fixture(t, () => assert.fail('Preparar não emite'));
  await Promise.all([f.servico.preparar(), f.servico.preparar()]);
  await f.servico.preparando;
  assert.equal(f.conexoes(), 1);
  assert.equal(f.servico.estado().estado, 'CONEXAO_EXISTENTE');
  await f.servico.preparar();
  assert.equal(f.conexoes(), 1);
});

test('captura original usa a conexão preparada, persiste marcador e serializa pedido concorrente', async t => {
  let continuar;
  const espera = new Promise(r => { continuar = r; });
  let atos = 0;
  const f = await fixture(t, async (_p, doc, opts) => {
    atos++;assert.equal(doc, documento);assert.equal(opts.confirmo, true);
    await opts.marcarInicio({ documento: doc });await espera;
    return { bytes: pdf, sha256 };
  });
  await f.servico.preparar();await f.servico.preparando;
  const primeiro = f.servico.consultar({ documento });
  const segundo = await f.servico.consultar({ documento });
  assert.equal(segundo.codigo, 'SESSAO_OCUPADA');
  continuar();
  const r = await primeiro;
  assert.equal(r.estado, 'SUCESSO');
  assert.deepEqual(Buffer.from(r.pdf_base64, 'base64'), pdf);
  assert.equal(r.sha256, sha256);
  assert.equal(atos, 1);
  assert.equal(f.conexoes(), 1);

});

test('falha após marcador conserva ambiguidade sem reenvio ou reconexão', async t => {
  let atos = 0;
  const f = await fixture(t, async (_p, _doc, opts) => {
    atos++;await opts.marcarInicio({ documento });throw Error('Resposta perdida');
  });
  await f.servico.preparar();await f.servico.preparando;
  const r = await f.servico.consultar({ documento });
  assert.equal(r.codigo, 'RESULTADO_INDETERMINADO_SEM_REPETICAO');
  assert.equal(r.solicitacao_iniciada, true);
  assert.equal(r.recuperavel, false);
  assert.equal(atos, 1);
  assert.equal(f.conexoes(), 1);
  assert.equal((await f.servico.consultar({ documento })).codigo, 'CONFERIR_ATO_ANTERIOR');
  assert.equal(atos, 1);
  const marcador = JSON.parse(await readFile(join(f.dir, 'atos/ato-a-conferir.json')));
  assert.equal(marcador.documento, documento);
  await f.servico.soltar();
  const novo = new ServicoPe({ perfil: () => f.dir, saida: () => join(f.dir, 'atos'),
    conectar: () => assert.fail('Ambiguidade persistida impede reconexão') });
  await novo.preparar();await novo.preparando;
  assert.equal(novo.estado().estado, 'CONFERIR_ATO_ANTERIOR');
  assert.equal((await novo.consultar({ documento: '44230464000160' })).codigo, 'CONFERIR_ATO_ANTERIOR');
  await novo.soltar();
});

test('dois pedidos autorizados reutilizam conexão e guardam bytes em diretórios distintos', async t => {
  const documentos = [documento, '44230464000160'];
  const f = await fixture(t, async (_p, doc, opts) => {
    await opts.marcarInicio({ documento: doc });
    const bytes = Buffer.from('%PDF-1.4\n' + doc + '\n%%EOF');
    return { bytes, sha256: createHash('sha256').update(bytes).digest('hex') };
  });
  await f.servico.preparar();await f.servico.preparando;
  for (const doc of documentos) {
    const r = await f.servico.consultar({ documento: doc });
    assert.equal(r.estado, 'SUCESSO');
    assert.match(Buffer.from(r.pdf_base64, 'base64').toString(), new RegExp(doc));
    await assert.rejects(readFile(join(f.dir, 'atos/ato-a-conferir.json')), { code: 'ENOENT' });
  }
  const { readdir } = await import('node:fs/promises');
  const dirs = await readdir(join(f.dir, 'atos'));
  assert.equal(dirs.length, 2);
  const salvos = await Promise.all(dirs.map(d => readFile(join(f.dir, 'atos', d, 'documento-original.pdf'), 'utf8')));
  for (const doc of documentos) assert.equal(salvos.filter(s => s.includes(doc)).length, 1);
  assert.equal(f.conexoes(), 1);
});

test('falha de preparação expõe só motivo fechado, sem inferir expiração do login', async t => {
  const f = await fixture(t, () => assert.fail('Não emitir'));
  f.servico.conectar = async () => { throw Object.assign(Error('ws://NAO_EXPORTAR/?token=privado'),
    { code: 'CDP_TIMEOUT', operacao: 'Browser.getVersion' }); };
  await f.servico.preparar();await f.servico.preparando;
  assert.equal(f.servico.estado().motivo_conexao, 'PRIMEIRO_COMANDO_CDP_EXPIRADO');
  assert.equal(f.servico.estado().estado, 'AGUARDANDO_HUMANO');
  assert.doesNotMatch(JSON.stringify(f.servico.estado()), /NAO_EXPORTAR|privado|login_expirado/);
});

test('outro atendente não assume o perfil PE e não remove trava da conexão original', async t => {
  const f = await fixture(t, () => assert.fail('Não emitir'));
  await f.servico.preparar();await f.servico.preparando;
  const outro = new ServicoPe({ perfil: () => f.dir, saida: () => join(f.dir, 'atos'),
    conectar: () => assert.fail('Perfil já tem dono') });
  await outro.preparar();await outro.preparando;
  assert.equal(outro.estado().motivo_conexao, 'PERFIL_EM_INSPECAO');
  await outro.soltar();
  await readFile(f.servico.trava);
  assert.equal(f.servico.estado().estado, 'CONEXAO_EXISTENTE');
});
