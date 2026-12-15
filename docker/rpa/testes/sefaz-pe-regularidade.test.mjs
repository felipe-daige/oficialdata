import test from 'node:test';
import assert from 'node:assert/strict';
import { randomUUID, createHash } from 'node:crypto';
import { mkdtemp, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { runInNewContext } from 'node:vm';
import { abrirFormularioPe, criarRegularidadePe, interpretarCertidaoPe, lerEntradaPe, observarCertidaoPe, situacaoPe } from '../src/sefaz-pe/regularidade.mjs';
import { criarRegistroPedidos } from '../src/sefaz-estaduais/pedidos.mjs';
import { criarServidorEstadual } from '../src/sefaz-estaduais/servidor.mjs';

test('a situação vem do texto e o PDF original retorna com protocolo e hash', async () => {
  const pdf = Buffer.from('%PDF-fixture');
  const envelope = { http: 200, status: 200, dados: { base64PDF: pdf.toString('base64'),
    listIrregularidades: [], protocolo: 'PE-TESTE-123' } };
  const lida = await interpretarCertidaoPe(envelope, async bytes => {
    assert.deepEqual(bytes, pdf);
    return 'CERTIDÃO DE REGULARIDADE FISCAL\nSituação Fiscal: POSITIVA';
  });
  assert.deepEqual(lida, { estado: 'SUCESSO', situacao: 'POSITIVA', formato_original: 'PDF',
    pdf_tipo: 'ORIGINAL', pdf_base64: pdf.toString('base64'), protocolo: 'PE-TESTE-123',
    irregularidades: [], sha256: createHash('sha256').update(pdf).digest('hex') });
  assert.equal(situacaoPe('Certidão positiva com efeito de negativa'), 'POSITIVA COM EFEITOS DE NEGATIVA');
  assert.equal(situacaoPe('Certidão de Regularidade Fiscal: não constam débitos.'), 'NEGATIVA');
  assert.equal(situacaoPe('Certidão de Regularidade Fiscal. O requerente está em situação regular perante a Fazenda Pública Estadual.'), 'NEGATIVA');
  assert.equal((await interpretarCertidaoPe(envelope, async () => '')).situacao, 'INDETERMINADO');
});

test('500 interno prevalece sobre dados, e irregularidades sem PDF não geram situação', async () => {
  const dados = { protocolo: 123, listIrregularidades: [{ descricao: 'Irregularidade fictícia' }] };
  assert.deepEqual(await interpretarCertidaoPe({ http: 200, status: '500', dados }), {
    estado: 'FALHA', codigo: 'ORIGEM_INDISPONIVEL', recuperavel: false, origem_http: 200, origem_status: 500,
  });
  assert.deepEqual(await interpretarCertidaoPe({ http: 200, status: 200, dados }), {
    estado: 'IRREGULARIDADES_SEM_PDF', protocolo: '123', irregularidades: dados.listIrregularidades,
  });
});

test('autoriza somente o aplicativo PE na leitura positiva e para no restante', async () => {
  for (const permitido of [true, false]) {
    let cliques = 0;
    const page = { goto: async () => {}, clicarPonto: async () => { cliques++; } };
    const tentativa = abrirFormularioPe({
      novaAba: async () => page,
      lerEstado: async () => cliques ? { estado: 'FORMULARIO' } : {
        estado: permitido ? 'CONSENTIMENTO_PE' : 'CONSENTIMENTO_DIVERGENTE', ponto: [10, 10],
      },
    });
    if (permitido) assert.equal(await tentativa, page);
    else await assert.rejects(tentativa, { codigo: 'CONSENTIMENTO_DIVERGENTE' });
    assert.equal(cliques, permitido ? 1 : 0);
  }
});

test('variante sem certificado abre apenas uma nova aba e respeita o freio', async () => {
  let abas = 0;
  let relogins = 0;
  await assert.rejects(abrirFormularioPe({
    novaAba: async () => { abas++; return { goto: async () => {}, close: async () => {} }; },
    lerEstado: async () => ({ estado: 'LOGIN' }),
    relogar: async () => relogins++ === 0
      ? { ok: false, motivo: 'não está no Login Único com a opção de certificado' }
      : { ok: false, motivo: 'FREIO_INTERVALO_MINIMO' },
    somar: () => {},
  }), { codigo: 'FREIO_INTERVALO_MINIMO' });
  assert.equal(abas, 2);
  assert.equal(relogins, 2);
});

test('PE aceita CPF na reserva e não processa novamente após reiniciar o registro', async t => {
  const dir = await mkdtemp(join(tmpdir(), 'sefaz-pe-pedidos-'));
  t.after(() => rm(dir, { recursive: true, force: true }));
  const token = 'somente-teste-token-pe';
  let chamadas = 0;
  const servidor = criarServidorEstadual({ token, ufs: ['PE'],
    peRegularidade: { estado: () => ({ estado: 'SOB_DEMANDA' }), consultar: async () => {
      chamadas++;
      return { estado: 'IRREGULARIDADES_SEM_PDF' };
    } },
    registrar: (uf, corpo, executar) => criarRegistroPedidos(dir, { cpfPe: true })(uf, corpo, executar),
  });
  await new Promise(resolve => servidor.listen(0, '127.0.0.1', resolve));
  t.after(async () => {
    servidor.closeAllConnections();
    await new Promise(resolve => servidor.close(resolve));
  });
  const url = 'http://127.0.0.1:' + servidor.address().port;
  const headers = { Authorization: 'Bearer ' + token };
  const pedido = { documento: '12345678909', pedido_id: randomUUID() };
  const enviar = (rota, corpo = pedido) => fetch(url + rota, { method: 'POST', headers, body: JSON.stringify(corpo) });
  const resultados = await Promise.all([enviar('/sefaz-pe/certidao'), enviar('/sefaz-pe/certidao')]);
  const corpos = await Promise.all(resultados.map(r => r.json()));
  assert.equal(corpos.filter(r => r.estado === 'IRREGULARIDADES_SEM_PDF').length, 1);
  assert.equal(corpos.filter(r => ['PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO', 'REGISTRO_PEDIDO_A_CONFERIR'].includes(r.codigo)).length, 1);
  assert.equal((await (await enviar('/sefaz-pe/certidao')).json()).codigo, 'PEDIDO_JA_RECEBIDO_CONFERIR_RESULTADO');
  const conflito = await enviar('/sefaz-pe/certidao', { ...pedido, documento: '63112970000107' });
  assert.equal((await conflito.json()).codigo, 'PEDIDO_ID_CONFLITANTE');
  assert.equal(chamadas, 1);
  assert.equal((await enviar('/sefaz-sp/certidao')).status, 404);
  assert.equal((await enviar('/sefaz-pe/preparar')).status, 404);
});

test('serviço PE limita a uma execução de Chrome por vez', async () => {
  let resolver;
  const conectar = new Promise(resolve => { resolver = resolve; });
  const servico = criarRegularidadePe({ perfil: '/tmp/perfil-pe', evidencia: '/tmp/evidencia-pe', chave2c: 'fake',
    navegador: { conectar: () => conectar, ativo: () => false, soltar: async () => {} } });
  const primeira = servico.consultar({ documento: '63112970000107' });
  assert.equal((await servico.consultar({ documento: '12345678909' })).codigo, 'ATENDIMENTO_PE_OCUPADO');
  resolver(null);
  await primeira;
  assert.equal(servico.estado().ocupado, false);
});

test('a tela de consentimento exige a origem gov.br e o nome exato do aplicativo', () => {
  const govbr = 'https://sso.acesso.gov.br';
  const portal = 'https://atendimento.sefaz.pe.gov.br';
  const botao = { innerText: 'Autorizar', getClientRects: () => [{}], scrollIntoView: () => {},
    getBoundingClientRect: () => ({ x: 5, y: 5, width: 10, height: 10 }) };
  function estado(origem, app) {
    return runInNewContext('(' + lerEntradaPe.toString() + ')(...' + JSON.stringify([portal, govbr, '/form', 'button']) + ')', {
      document: { body: { innerText: 'Autorização para compartilhamento\n' + app }, querySelectorAll: () => [botao] },
      location: { origin: origem, pathname: '/authorize' },
    }).estado;
  }
  assert.equal(estado(govbr, 'e-Fisco - Sefaz PE'), 'CONSENTIMENTO_PE');
  assert.equal(estado(govbr, 'e-Fisco - Sefaz SP'), 'CONSENTIMENTO_DIVERGENTE');
  assert.equal(estado(govbr, 'e-Fisco - Sefaz PE Terceiros'), 'CONSENTIMENTO_DIVERGENTE');
  assert.equal(estado(portal, 'e-Fisco - Sefaz PE'), 'CONSENTIMENTO_DIVERGENTE');
});

test('captura apenas o XHR do alvo e impede um segundo envio na mesma aba', () => {
  const origem = 'https://atendimento.sefaz.pe.gov.br';
  const rota = '/lowcode/faas/run/IntegracaoSefazCertidao';
  const janela = {};
  class Xhr extends EventTarget {
    open() {}
    send() { this.enviado = true; }
    abort() { this.abortado = true; }
  }
  const doc = '63112970000107';
  runInNewContext('(' + observarCertidaoPe.toString() + ')(...' + JSON.stringify([origem, rota, doc, '2']) + ')', {
    location: { origin: origem, href: origem + '/form' }, XMLHttpRequest: Xhr, window: janela, URL,
  });
  const enviar = (documento, status) => {
    const xhr = new Xhr();
    xhr.open('POST', rota);
    xhr.send(JSON.stringify({ execute: 'certidaoRegularidadeFiscal', data: { tp: 2, nuDoc: documento } }));
    xhr.status = 200;
    xhr.responseText = JSON.stringify({ context: { response: { status, data: { protocolo: 'PE-TESTE' } } } });
    xhr.dispatchEvent(new Event('loadend'));
    return xhr;
  };
  enviar('12345678909', 500);
  assert.equal(janela.resultadoCertidaoPe, undefined);
  assert.equal(enviar(doc, 200).enviado, true);
  assert.equal(janela.resultadoCertidaoPe.dados.protocolo, 'PE-TESTE');
  assert.equal(enviar(doc, 500).abortado, true);
  assert.equal(janela.resultadoCertidaoPe.status, 200);
});
