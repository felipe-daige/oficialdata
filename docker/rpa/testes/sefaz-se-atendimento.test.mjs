import test from 'node:test';import assert from 'node:assert/strict';
import { mkdtemp, rm, readdir } from 'node:fs/promises';
import { tmpdir } from 'node:os';import { join } from 'node:path';import { randomUUID } from 'node:crypto';
import { criarAtendimentoSe, planoSe, conferirIntencaoSe, lerEmissaoSe, urlReportSe, MAX_TENTATIVAS_SE } from '../src/sefaz-se/certidao.mjs';
import { callbackCertificadoSe, vinculoConfirmadoSe } from '../src/sefaz-se/login.mjs';

const CNPJ = '63112970000107', CPF = '52998224725';
const pedido = (documento = CNPJ) => ({ documento, responsavel_id: '42', pedido_id: randomUUID() });
const pdf = Buffer.from('%PDF-1.7 certidao teste');
const emissao = doc => ({ emitida: true, tpCertidao: 'N', nrCertidao: '795055', anoCertidao: '2026', templateCertidao: 'SIC_CertidaoNegativaPFNaoCad', nrAutenticacao: '20261209OKCSWS' });
async function base(t) { const b = await mkdtemp(join(tmpdir(), 'se-'));t.after(() => rm(b, { recursive: true, force: true }));return b; }
const chrome = (fn, conta) => async (_rotulo, tarefa) => { conta && conta.n++;return tarefa({ fake: true }); };

test('SE aceita CNPJ e CPF válidos, com o botão e o tipo do aplicativo; recusa DV errado e campo extra', () => {
  assert.deepEqual(planoSe('63.112.970/0001-07'), { documento: CNPJ, botao: 'CNPJ', tpPessoa: 'PJN' });
  assert.deepEqual(planoSe('529.982.247-25'), { documento: CPF, botao: 'CPF', tpPessoa: 'PF' });
  for (const d of ['63112970000108', '52998224726', '11111111111', '123', '']) assert.throws(() => planoSe(d));
  assert.throws(() => conferirIntencaoSe({ ...pedido(), extra: 1 }));
  assert.throws(() => conferirIntencaoSe({ ...pedido(), pedido_id: 'x' }));
});

test('SE lê a emissão só do mesmo documento e devolve a mensagem da origem na recusa', () => {
  const ok = JSON.stringify({ cdRetorno: 201, msgUsuario: 'Operação realizada com sucesso', dados: { cdPessoa: CPF, tpCertidao: 'N', anoCertidao: 2026, nrCertidao: 795055, nrAutenticacao: '20261209OKCSWS', templateCertidao: 'SIC_CertidaoNegativaPFNaoCad' } });
  const e = lerEmissaoSe(201, ok, CPF);
  assert.equal(e.emitida, true);assert.equal(e.nrCertidao, '795055');
  assert.equal(urlReportSe(e), 'https://integracao-fazendario.apps.sefaz.se.gov.br/report/fazendario/sic/imprimirCertidao/SIC_CertidaoNegativaPFNaoCad?nrCertidao=795055&anoCertidao=2026');
  assert.equal(lerEmissaoSe(201, ok, CNPJ).emitida, false);
  const recusa = lerEmissaoSe(400, JSON.stringify({ cdRetorno: 400, msgUsuario: 'Contribuinte possui pendências.' }), CNPJ);
  assert.deepEqual(recusa, { emitida: false, http: 400, mensagem: 'Contribuinte possui pendências.' });
  assert.equal(lerEmissaoSe(502, '<html>', CNPJ).mensagem, null);
});

test('SE emite, grava e devolve o mesmo PDF depois sem abrir navegador', async t => {
  const b = await base(t), p = pedido(CPF), conta = { n: 0 };
  const a = criarAtendimentoSe({ base: b, emitir: true, comChrome: chrome(null, conta), executar: async (_page, plano) => {
    assert.equal(plano.botao, 'CPF');return { emissao: emissao(plano.documento), pdf }; } });
  const r = await a.consultar(p);
  assert.equal(r.estado, 'SUCESSO');assert.equal(Buffer.from(r.pdf_base64, 'base64').toString(), pdf.toString());
  assert.equal(r.numero_certidao, '795055/2026');assert.equal(r.custo_externo_reais, 0);
  const de_novo = await a.consultar(p);
  assert.equal(de_novo.recuperacao, 'ARQUIVO_LOCAL');assert.equal(conta.n, 1);
  assert.equal((await a.recuperar(p)).estado, 'SUCESSO');
  assert.equal((await a.consultar({ ...p, documento: CNPJ })).codigo, 'INTENCAO_SE_CONFLITANTE');
  assert.equal((await a.consultar({ ...p, responsavel_id: '43' })).codigo, 'INTENCAO_SE_CONFLITANTE');
});

test('SE desligado não abre navegador; recusa da origem fica gravada e não volta ao portal', async t => {
  const b = await base(t), conta = { n: 0 };
  assert.equal((await criarAtendimentoSe({ base: b, comChrome: chrome(null, conta) }).consultar(pedido())).codigo, 'EMISSAO_SE_DESLIGADA');
  assert.equal(conta.n, 0);
  const p = pedido();
  const a = criarAtendimentoSe({ base: b, emitir: true, comChrome: chrome(null, conta),
    executar: async () => ({ emissao: { emitida: false, http: 400, mensagem: 'Contribuinte possui pendências.' } }) });
  const r = await a.consultar(p);
  assert.equal(r.codigo, 'SE_NAO_EMITIU');assert.equal(r.origem_respondeu, true);assert.equal(r.mensagem_origem, 'Contribuinte possui pendências.');
  assert.equal((await a.consultar(p)).codigo, 'SE_NAO_EMITIU');assert.equal(conta.n, 1);
});

test('SE falha sem PDF pode repetir até o teto por pedido', async t => {
  const b = await base(t), p = pedido(), conta = { n: 0 };
  const a = criarAtendimentoSe({ base: b, emitir: true, comChrome: chrome(null, conta), executar: async () => { throw Error('VINCULO_SE_SEM_CONFIRMACAO'); } });
  for (let i = 1; i <= MAX_TENTATIVAS_SE; i++) {
    const r = await a.consultar(p);assert.equal(r.codigo, 'SE_FALHOU_SEM_PDF');assert.equal(r.tentativa, i);assert.equal(r.recuperavel, true);
  }
  assert.equal((await a.consultar(p)).codigo, 'SE_TENTATIVAS_ESGOTADAS');assert.equal(conta.n, MAX_TENTATIVAS_SE);
  const ok = criarAtendimentoSe({ base: b, emitir: true, comChrome: chrome(), executar: async () => ({ emissao: emissao(), pdf: Buffer.from('<html>') }) });
  assert.equal((await ok.consultar(pedido())).codigo, 'SE_FALHOU_SEM_PDF');
  assert.equal((await readdir(b)).length, 2);
});

test('SE tempo esgotado vira falha repetível', async t => {
  const b = await base(t);
  const a = criarAtendimentoSe({ base: b, emitir: true, limiteMs: 30, comChrome: chrome(), executar: () => new Promise(() => {}) });
  const r = await a.consultar(pedido());assert.equal(r.codigo, 'SE_FALHOU_SEM_PDF');assert.equal(r.motivo, 'SE_TEMPO_ESGOTADO');
});

test('SE login: callback só do broker da origem; vínculo exige 204 e token 200 depois', () => {
  const destino = 'https://portal-cert.apps.sefaz.se.gov.br/auth/realms/fazendario/protocol/openid-connect/auth?x=1';
  const cb = 'https://portal.apps.sefaz.se.gov.br/auth/realms/fazendario/broker/login-certificado/endpoint?code=abc&state=s';
  assert.equal(callbackCertificadoSe({ http: 302, location: cb }, destino), cb);
  assert.throws(() => callbackCertificadoSe({ http: 200, location: cb }, destino));
  assert.throws(() => callbackCertificadoSe({ http: 302, location: 'https://evil.example/endpoint' }, destino));
  assert.equal(vinculoConfirmadoSe([{ rota: 'token', http: 200, t: 1 }, { rota: 'vinculo', http: 204, t: 5 }, { rota: 'token', http: 200, t: 6 }], 2), true);
  assert.equal(vinculoConfirmadoSe([{ rota: 'vinculo', http: 204, t: 5 }], 2), false);
  assert.equal(vinculoConfirmadoSe([{ rota: 'vinculo', http: 204, t: 1 }, { rota: 'token', http: 200, t: 6 }], 2), false);
});
