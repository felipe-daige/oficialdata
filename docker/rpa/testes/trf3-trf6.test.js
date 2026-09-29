import assert from 'node:assert/strict';
import test from 'node:test';

import { FalhaRpa } from '../src/erros.js';
import { resultadosPorChave } from '../src/em-paralelo.js';
import { conferirPausa, lerResultado, pedirCertidoes as pedirCertidoesTrf3, registrarDesfecho, tipoDocumento, zerarPausa } from '../src/trf3/certidao.js';
import { DESCRICAO_TIPO, especie, lerRespostaPje, mascarar, pedirCertidoes as pedirCertidoesTrf6 } from '../src/trf6/certidao.js';

/**
 * Leitura das respostas do TRF3 e do PJe do TRF6 contra o que foi MEDIDO em 2026-09-28.
 *
 * O que importa: só certidão de verdade vira `emitida`; "evento inesperado" é desfecho da origem
 * (não se cobra, não se repete); token recusado é recuperável; e o 403 do PJe com `id` é o
 * "consta" — nunca uma falha.
 *
 *   docker exec oficialdata-rpa-cjf-1 sh -c 'cd /app && node --test testes/trf3-trf6.test.js'
 */

const GERAR = 'https://web.trf3.jus.br/certidao-regional/CertidaoCivelEleitoralCriminal/Gerar';
const FORM = 'https://web.trf3.jus.br/certidao-regional/CertidaoCivelEleitoralCriminal/SolicitarDadosCertidao';

test('TRF3: tipo de documento pelo tamanho', () => {
  assert.equal(tipoDocumento('084.036.521-78'), 'CPF');
  assert.equal(tipoDocumento('63.112.970/0001-07'), 'CNPJ');
  assert.throws(() => tipoDocumento('123'), /CPF \(11\) ou CNPJ/);
});

test('TRF3: negativa e positiva são certidão emitida', () => {
  const neg = 'CERTIDÃO JUDICIAL CÍVEL\n\nAbrangência - Regional\n\nN. 2026/000006718317\n\nCERTIFICAMOS, na forma da lei, que, consultando os sistemas processuais abaixo indicados, NÃO CONSTAM, até a presente data e hora, PROCESSOS de classes CÍVEIS';
  const pos = 'CERTIDÃO JUDICIAL CÍVEL\n\nN. 2026/000006718422\n\nCERTIFICAMOS, na forma da lei, que, consultando os sistemas processuais abaixo indicados, CONSTAM, até a presente data e hora, PROCESSOS de classes CÍVEIS em tramitação contra: MERCADO LIVRE BRASIL LTDA\n\n1. Registro n. 5001870-66.2025.4.03.6121';
  assert.deepEqual(lerResultado({ url: GERAR, texto: neg }), { estado: 'SUCESSO', emitida: true });
  assert.deepEqual(lerResultado({ url: GERAR, texto: pos }), { estado: 'SUCESSO', emitida: true });
});

test('TRF3: "evento inesperado" é a origem não emitindo, sem erro nosso', () => {
  const r = lerResultado({ url: FORM, texto: '\n\nOcorreu um evento inesperado. Se a situação persistir, contate o administrador do sistema.\n\nSolicitação de certidão' });
  assert.equal(r.estado, 'SUCESSO');
  assert.equal(r.emitida, false);
  assert.equal(r.motivo, 'origem-nao-emite');
});

test('TRF3: documento inválido é recusa da origem', () => {
  const r = lerResultado({ url: FORM, texto: 'Solicitação de certidão', avisos: 'CPF inválido' });
  assert.equal(r.documento_recusado, true);
  assert.equal(r.emitida, false);
});

test('TRF3: formulário de volta sem recado é recuperável, nunca "nada consta"', () => {
  assert.throws(
    () => lerResultado({ url: FORM, texto: 'Solicitação de certidão\nTipo de certidão' }),
    (e) => e.codigo === 'FORMA_INESPERADA' && e.recuperavel === true,
  );
  // Página da certidão sem a frase de veredito também não passa
  assert.throws(() => lerResultado({ url: GERAR, texto: 'CERTIDÃO JUDICIAL CÍVEL' }), (e) => e.codigo === 'FORMA_INESPERADA');
});

test('TRF3: conexão derrubada ou /Gerar em branco é origem instável (retry), nunca certidão', () => {
  assert.throws(
    () => lerResultado({ url: 'chrome-error://chromewebdata/', texto: 'Não é possível acessar esse site ERR_HTTP2_PROTOCOL_ERROR' }),
    (e) => e.codigo === 'FONTE_EM_MANUTENCAO' && e.recuperavel === true,
  );
  assert.throws(() => lerResultado({ url: GERAR, texto: '' }), (e) => e.codigo === 'FONTE_EM_MANUTENCAO');
});

test('TRF6: espécie, máscara e catálogo de tipos', () => {
  assert.equal(especie('08403652178'), 'PFS');
  assert.equal(especie('63112970000107'), 'PJS');
  assert.equal(mascarar('63112970000107'), '63.112.970/0001-07');
  assert.equal(mascarar('08403652178'), '084.036.521-78');
  assert.equal(DESCRICAO_TIPO.criminal, 'Criminal');
});

test('TRF6 PJe: 200 PDF é negativa', () => {
  assert.deepEqual(lerRespostaPje(200, 'application/pdf', ''), { situacao: 'negativa' });
});

test('TRF6 PJe: 403 JSON com id é CONSTA (pedido de análise aberto)', () => {
  const r = lerRespostaPje(403, 'application/json', '{"documento":"16.513.178/0001-76","isRaizCNPJ":false,"nome":"UNIMED","tipo":{"id":1,"descricao":"Cível"},"tipoDocumento":"CNPJ","id":17572151}');
  assert.deepEqual(r, { situacao: 'consta', pedido_id: 17572151, nome: 'UNIMED' });
});

test('TRF6 PJe: token recusado é recuperável', () => {
  assert.throws(
    () => lerRespostaPje(403, 'text/plain;charset=UTF-8', 'Chamada com recaptcha V3 falhou. Retorno com success false.'),
    (e) => e.codigo === 'CAPTCHA_RECUSADO' && e.recuperavel === true,
  );
});

test('TRF6 PJe: 500 é origem fora, forma nova é inesperada', () => {
  assert.throws(() => lerRespostaPje(500, 'text/html', '<html>Internal Server Error</html>'), (e) => e.codigo === 'FONTE_EM_MANUTENCAO');
  assert.throws(() => lerRespostaPje(400, 'application/json', '{"message":"x"}'), (e) => e.codigo === 'FORMA_INESPERADA');
});

test('lote: cada tipo leva o próprio desfecho, e a falha de um não derruba os outros', () => {
  const r = resultadosPorChave(['CIVEL', 'CRIMINAL', 'ELEITORAL'], [
    { status: 'fulfilled', value: { estado: 'SUCESSO', emitida: true } },
    { status: 'rejected', reason: new FalhaRpa('DESAFIO_ANTIBOT', 'O Turnstile do TRF3 não liberou o token.', { recuperavel: true }) },
    { status: 'rejected', reason: new Error('boom') },
  ]);
  assert.deepEqual(r.CIVEL, { estado: 'SUCESSO', emitida: true });
  assert.equal(r.CRIMINAL.estado, 'FALHA');
  assert.equal(r.CRIMINAL.codigo, 'DESAFIO_ANTIBOT');
  assert.equal(r.CRIMINAL.recuperavel, true);
  assert.equal(r.ELEITORAL.estado, 'FALHA');
  assert.equal(r.ELEITORAL.recuperavel, true);
});

test('lote: tipo inválido recusa o pedido inteiro ANTES de abrir navegador', async () => {
  await assert.rejects(pedirCertidoesTrf3({ documento: '63112970000107', tipos: ['CIVEL', 'TRABALHISTA'] }), /tipo de certidão desconhecido: TRABALHISTA/);
  await assert.rejects(pedirCertidoesTrf3({ documento: '63112970000107', tipos: [] }), /sem tipos/);
  await assert.rejects(pedirCertidoesTrf6({ documento: '63112970000107', pedidos: [{ tipo: 'civel' }, { tipo: 'fiscal' }] }), /tipo de certidão desconhecido: fiscal/);
  await assert.rejects(pedirCertidoesTrf6({ documento: '123', pedidos: [{ tipo: 'civel' }] }), /CPF \(11\) ou CNPJ/);
});

test('TRF3 pausa: 2 emissões seguidas em branco pausam 15 min; sucesso no meio zera a conta', () => {
  zerarPausa();
  const branco = () => new FalhaRpa('FONTE_EM_MANUTENCAO', 'O TRF3 não respondeu à emissão', { recuperavel: true });
  const t = 1_000_000;

  registrarDesfecho(branco(), t);
  registrarDesfecho(null, t);
  registrarDesfecho(branco(), t);
  assert.doesNotThrow(() => conferirPausa(t), 'um branco isolado não pausa');

  // Captcha perdido não é bloqueio da origem — não conta.
  registrarDesfecho(new FalhaRpa('DESAFIO_ANTIBOT', 'Turnstile', { recuperavel: true }), t);
  registrarDesfecho(branco(), t);
  assert.throws(() => conferirPausa(t + 1000), (e) => e.codigo === 'FONTE_EM_MANUTENCAO' && e.recuperavel === true && /em pausa/.test(e.message));
  assert.throws(() => conferirPausa(t + 14 * 60 * 1000));
  assert.doesNotThrow(() => conferirPausa(t + 15 * 60 * 1000 + 1));
  zerarPausa();
});

test('TRF3 pausa: lote recusado na porta, sem abrir navegador', async () => {
  zerarPausa();
  const branco = new FalhaRpa('FONTE_EM_MANUTENCAO', 'branco', { recuperavel: true });
  registrarDesfecho(branco);
  registrarDesfecho(branco);
  await assert.rejects(pedirCertidoesTrf3({ documento: '63112970000107', tipos: ['CIVEL', 'CRIMINAL'] }), /em pausa/);
  zerarPausa();
});
