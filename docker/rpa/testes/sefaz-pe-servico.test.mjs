import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtemp, rm } from 'node:fs/promises';
import { join } from 'node:path';
import { createHash } from 'node:crypto';
import { ServicoPe } from '../src/sefaz-pe/servico.mjs';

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
  return { servico, conexoes: () => conexoes, desconexoes: () => desconexoes };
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
});
