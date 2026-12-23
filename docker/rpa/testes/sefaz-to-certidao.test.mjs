import test from 'node:test';
import assert from 'node:assert/strict';
import { EventEmitter } from 'node:events';
import { mkdtemp, rm, readdir, readFile } from 'node:fs/promises';
import { conferirIntencaoTo, lerCertidaoTo, lerTextoPdfTo, criarAtendimentoTo, criarAutorizacaoAutonomaTo, criarTokenTo, ENTRADA_TO, IMPRESSAO_TO, SITEKEY_TO } from '../src/sefaz-to/certidao.mjs';

const ID = '3655862b-5c4c-4e87-8f6f-f572c557dc6e';
// PDF real (10/12/2026, CNPJ da casa): negativa nº 8802095.
const PDF = await readFile(new URL('../../../tests/Fixtures/SefazTo/negativa-pj.pdf', import.meta.url));
// Mesmo PDF, na ordem do `pdftotext` (robô) e na do extrator do Laravel (número antes do cabeçalho).
const TEXTO = 'Número da Certidão\nGOVERNO DO ESTADO DO TOCANTINS\nSECRETARIA DA FAZENDA\nCOORDENADORIA DA DÍVIDA ATIVA\n8802095\nValidador\n78870695645436797392036504617969\nCERTIDÃO NEGATIVA DE DÉBITO - PESSOA JURÍDICA\nIDENTIFICAÇÃO DO CONTRIBUINTE:\nRAZÃO SOCIAL:\nCNPJ : 63.112.970/0001-07\nINSCRIÇÃO ESTADUAL:\nFINALIDADE:\nCADASTRO\nHISTÓRICO:\nNÁO CONSTA DÉBITO INSCRITO EM DÍVIDA ATIVA\nO prazo de validade da certidão é de trinta dias contado da data da sua emissão.\nData Emissão: Quinta-feira, 10 de Dezembro de 2026 - 06h 50m 41s\nEmitida Via INTERNET';
const TEXTO_LARAVEL = 'Número da Certidão 8802095 GOVERNO DO ESTADO DO TOCANTINS SECRETARIA DA FAZENDA COORDENADORIA DA DÍVIDA ATIVA 78870695645436797392036504617969 Validador CERTIDÃO NEGATIVA DE DÉBITO - PESSOA JURÍDICA INSCRIÇÃO ESTADUAL: 63.112.970/0001-07 CNPJ : RAZÃO SOCIAL: NÁO CONSTA DÉBITO INSCRITO EM DÍVIDA ATIVA HISTÓRICO: Data Emissão: Quinta-feira, 10 de Dezembro de 2026 - 06h 50m 41s Emitida Via INTERNET';

test('intenção TO: CNPJ ou CPF válido escolhe o campo do formulário', () => {
  assert.equal(conferirIntencaoTo({ documento: '63.112.970/0001-07', pedido_id: ID, responsavel_id: 1 }).campo, 'vNUM_CNPJ');
  assert.equal(conferirIntencaoTo({ documento: '52998224725', pedido_id: ID, responsavel_id: '1' }).campo, 'vNUM_CPF');
  for (const c of [{ documento: '63112970000108', pedido_id: ID, responsavel_id: '1' }, { documento: '63112970000107', pedido_id: 'x', responsavel_id: '1' },
    { documento: '63112970000107', pedido_id: ID, responsavel_id: '1', extra: 1 }]) assert.throws(() => conferirIntencaoTo(c));
});

test('leitura da certidão TO: número, validador, alvo, pessoa e emissão nas duas ordens de extração', () => {
  const esperado = { numero: '8802095', validador: '78870695645436797392036504617969', documento: '63112970000107', emitida: '10/12/2026 06:50:41',
    pessoa: 'JURIDICA', situacao: 'NEGATIVA', confere: true };
  assert.deepEqual(lerCertidaoTo(TEXTO, '63112970000107'), esperado);
  assert.deepEqual(lerCertidaoTo(TEXTO_LARAVEL, '63112970000107'), esperado);
  assert.equal(lerCertidaoTo(TEXTO, '19131243000197').confere, false);
  // CPF com certidão de pessoa jurídica não confere, mesmo que os dígitos coincidissem.
  assert.equal(lerCertidaoTo(TEXTO.replace('63.112.970/0001-07', '529.982.247-25'), '52998224725').confere, false);
  assert.equal(lerCertidaoTo('INFORMAÇÕES PARA ACESSO', '63112970000107').situacao, null);
});

test('pdftotext do nó lê o PDF real da SEFAZ-TO', async () => {
  const r = lerCertidaoTo(await lerTextoPdfTo(PDF), '63112970000107');
  assert.equal(r.numero, '8802095');assert.equal(r.situacao, 'NEGATIVA');assert.equal(r.confere, true);
});

function pagina({ sitekey = SITEKEY_TO, chega = true, pdf = PDF, imprimir, erroLeitura } = {}) {
  const r = { cliques: [], imprimir: 0, comandos: [], valores: { vNUM_CPF: '0', vNUM_CNPJ: '0', vNUM_INSC: '' } };
  let atual = ENTRADA_TO;
  const cdp = new EventEmitter();
  cdp.send = async m => {
    r.comandos.push(m);
    if (m !== 'Fetch.getResponseBody') return {};
    if (erroLeitura) throw erroLeitura;
    return { body: pdf.toString('base64'), base64Encoded: true };
  };
  r.page = Object.assign(new EventEmitter(), {
    goto: async () => {}, url: () => atual, target: () => ({ createCDPSession: async () => cdp }),
    click: async s => { r.cliques.push(s);if (s === '#BUTTON3' && chega) atual = IMPRESSAO_TO; },
    waitForFunction: async () => { if (atual !== IMPRESSAO_TO) throw Error('timeout'); },
    evaluate: async (fn, ...args) => {
      const f = String(fn);
      if (f.includes('GXState')) return sitekey;
      if (f.includes('vNUM_CPF')) { for (const k of Object.keys(r.valores)) r.valores[k] = k === args[0] ? args[1] : '';return { ...r.valores }; }
      if (f.includes('g-recaptcha-response')) return true;
      if (f.includes('Imprimir CND')) {
        r.imprimir++;
        if (imprimir) return imprimir(r.page, cdp);
        setTimeout(() => cdp.emit('Fetch.requestPaused', { requestId: 1, responseStatusCode: 200 }), 5);
        return true;
      }
      return 'INFORMAÇÕES PARA ACESSO';
    },
  });
  return r;
}
async function fixture(t, opts = {}) {
  const base = await mkdtemp('/tmp/to-');t.after(() => rm(base, { recursive: true, force: true }));
  const f = pagina(opts), eventos = [];let tokens = 0;
  const a = criarAtendimentoTo({ base, emitir: true, autorizacao: async p => ({ pedido_id: p.pedido_id, documento: p.documento }),
    token: async () => { tokens++;return { estado: 'TOKEN_PRONTO', token: opts.token === undefined ? 't'.repeat(40) : opts.token, custo_usd: '0.0155' }; },
    registrar: e => eventos.push(e), lerTexto: async () => opts.texto ?? TEXTO,
    comChrome: async (_r, fn) => fn(f.page), tetoPdfMs: opts.tetoPdfMs ?? 2000 });
  return { a, f, base, eventos, tokens: () => tokens };
}
const pedido = { documento: '63112970000107', pedido_id: ID, responsavel_id: '1' };
const confirmar = f => f.cliques.filter(c => c === '#BUTTON3').length;

test('sessão CDP aberta antes de navegar: depois do Confirmar o attach falha e o PDF ainda sai (14/12/2026)', async t => {
  const x = await fixture(t);
  const alvo = x.f.page.target();
  x.f.page.target = () => ({ createCDPSession: async () => {
    if (x.f.cliques.includes('#BUTTON3')) throw Error('Protocol error (Target.attachToTarget): Session with given id not found.');
    return alvo.createCDPSession();
  } });
  const r = await x.a.consultar(pedido);
  assert.equal(r.estado, 'SUCESSO');assert.equal(r.certidao_numero, '8802095');assert.equal(confirmar(x.f), 1);
});

test('emissão TO: um Confirmar, PDF original da origem; repetir só recupera', async t => {
  const x = await fixture(t);
  const r = await x.a.consultar(pedido);
  assert.equal(r.estado, 'SUCESSO');assert.equal(r.situacao, 'NEGATIVA');assert.equal(r.certidao_numero, '8802095');
  assert.equal(r.formato_original, 'PDF');assert.equal(r.emissao_nova, true);assert.equal(Buffer.from(r.pdf_base64, 'base64').equals(PDF), true);
  assert.equal(x.f.valores.vNUM_CNPJ, '63112970000107');assert.equal(x.f.valores.vNUM_CPF, '');
  const de_novo = await x.a.consultar(pedido);
  assert.equal(de_novo.estado, 'SUCESSO');assert.equal(de_novo.emissao_nova, false);assert.equal(x.tokens(), 1);
  assert.equal(confirmar(x.f), 1);assert.equal(x.f.imprimir, 1);
  assert.deepEqual(x.eventos, []);
});

test('sem token ou formulário diferente: nada é enviado', async t => {
  const semToken = await fixture(t, { token: null });
  assert.equal((await semToken.a.consultar(pedido)).codigo, 'TO_TOKEN_SEM_SOLUCAO_SEM_ENVIO');
  assert.equal(confirmar(semToken.f), 0);
  assert.deepEqual(semToken.eventos, [{ evento: 'SEFAZ_TO_FALHA', etapa: 'TOKEN', codigo: 'TO_TOKEN_SEM_SOLUCAO_SEM_ENVIO' }]);
  const outraChave = await fixture(t, { sitekey: 'outra' });
  assert.equal((await outraChave.a.consultar(pedido)).codigo, 'TO_FORMULARIO_DIVERGENTE_SEM_ENVIO');
  assert.equal(outraChave.tokens(), 0);assert.equal(confirmar(outraChave.f), 0);
});

const privado = 'cnpj=' + pedido.documento + '&cookie=SEGREDO';
const urlPdf = 'https://www.sefaz.to.gov.br/cnd/com.cnd.arecrpcnd?' + privado;
const resposta = (url, status) => ({ url: () => url, status: () => status, request: () => ({ method: () => 'POST' }) });
async function lerArquivo(x, nome) {
  const [dir] = await readdir(x.base);
  return JSON.parse(await readFile(x.base + '/' + dir + '/' + nome, 'utf8'));
}

test('TO distingue o HTTP do POST Imprimir do HTTP do PDF, libera a pausa e não repete o pedido', async t => {
  const x = await fixture(t, { tetoPdfMs: 1, imprimir(page, cdp) {
    page.emit('response', resposta(IMPRESSAO_TO + '?' + privado, 200));
    page.emit('response', resposta('https://outra.invalid/?' + privado, 403));
    cdp.emit('Fetch.requestPaused', { requestId: 1, responseStatusCode: 503,
      request: { url: urlPdf, headers: { Cookie: privado } }, responseHeaders: [{ name: 'Set-Cookie', value: privado }] });
    return true;
  } });
  const r = await x.a.consultar(pedido);
  assert.equal(r.codigo, 'TO_PDF_NAO_CAPTURADO_SEM_REENVIO');
  assert.deepEqual(x.f.comandos, ['Fetch.enable', 'Fetch.continueRequest', 'Fetch.disable']);
  const recusa = await lerArquivo(x, 'recusa.json');
  assert.equal(recusa.clicou, true);
  assert.equal(recusa.bytes, 0);
  assert.equal(recusa.http_impressao, 200);
  assert.equal(recusa.http_pdf, 503);
  assert.equal(recusa.fetch_pdf, true);
  assert.equal(recusa.nova_aba, false);
  assert.deepEqual(x.eventos, [{ evento: 'SEFAZ_TO_FALHA', codigo: r.codigo, ...recusa }]);
  assert.doesNotMatch(JSON.stringify(x.eventos), /SEGREDO|63112970000107|https:|cookie/i);
  assert.equal((await x.a.consultar(pedido)).codigo, 'TO_SEM_RESULTADO_GRAVADO');
  assert.equal(x.tokens(), 1);assert.equal(confirmar(x.f), 1);assert.equal(x.f.imprimir, 1);
});

test('TO distingue recusa do POST sem relatório de resposta da página sem pausa de Fetch', async t => {
  const x = await fixture(t, { tetoPdfMs: 0, imprimir(page) {
    page.emit('response', resposta(IMPRESSAO_TO + '?' + privado, 429));
    return true;
  } });
  await x.a.consultar(pedido);
  assert.equal(x.eventos[0].http_impressao, 429);
  assert.equal(x.eventos[0].http_pdf, null);
  assert.equal(x.eventos[0].fetch_pdf, false);
  const y = await fixture(t, { tetoPdfMs: 0, imprimir(page) {
    page.emit('response', resposta(urlPdf, 200));
    return true;
  } });
  await y.a.consultar(pedido);
  assert.equal(y.eventos[0].http_pdf, 200);
  assert.equal(y.eventos[0].fetch_pdf, false);
  assert.equal(y.eventos[0].bytes, 0);
});

test('TO distingue erro de rede de status HTTP e não registra o motivo bruto', async t => {
  const x = await fixture(t, { tetoPdfMs: 0, imprimir(page, cdp) {
    cdp.emit('Fetch.requestPaused', { requestId: 1, responseErrorReason: privado });
    return true;
  } });
  await x.a.consultar(pedido);
  assert.equal(x.eventos[0].falha_rede, true);
  assert.equal(x.eventos[0].fetch_pdf, true);
  assert.equal(x.eventos[0].http_pdf, null);
  assert.doesNotMatch(JSON.stringify(x.eventos), /SEGREDO|63112970000107|https:|cookie/i);
});

test('TO distingue nova aba de ausência de resposta e omite a URL do documento', async t => {
  const aba = Object.assign(new EventEmitter(), { url: () => urlPdf });
  const x = await fixture(t, { tetoPdfMs: 1, imprimir(page) {
    page.emit('popup', aba);
    aba.emit('response', resposta(urlPdf, 403));
    aba.emit('response', resposta(urlPdf, 200));
    return true;
  } });
  assert.equal((await x.a.consultar(pedido)).codigo, 'TO_PDF_NAO_CAPTURADO_SEM_REENVIO');
  const [evento] = x.eventos;
  assert.equal(evento.nova_aba, true);
  assert.equal(evento.pdf_na_aba, true);
  assert.equal(evento.http_pdf_aba, 403);
  assert.equal(evento.http_pdf, null);
  assert.equal(evento.http_impressao, null);
  assert.equal(x.f.page.listenerCount('popup'), 0);
  assert.equal(aba.listenerCount('response'), 0);
  assert.doesNotMatch(JSON.stringify(evento), /SEGREDO|63112970000107|https:|cookie/i);
});

test('TO reconhece o destino quando a aba já abriu e não inventa status da resposta perdida', async t => {
  const x = await fixture(t, { tetoPdfMs: 1, imprimir(page) {
    page.emit('popup', Object.assign(new EventEmitter(), { url: () => urlPdf }));
    return true;
  } });
  await x.a.consultar(pedido);
  const [evento] = x.eventos;
  assert.equal(evento.pdf_na_aba, true);
  assert.equal(evento.http_pdf_aba, null);
  assert.equal(evento.http_pdf, null);
  assert.doesNotMatch(JSON.stringify(evento), /SEGREDO|63112970000107|https:|cookie/i);
});

test('TO guarda o desvio 302 antes de uma casca HTML e continua ambas as respostas', async t => {
  const x = await fixture(t, { tetoPdfMs: 5, pdf: Buffer.from('<html>'), imprimir(page, cdp) {
    for (const status of [302, 200]) cdp.emit('Fetch.requestPaused', { requestId: status, responseStatusCode: status });
    return true;
  } });
  await x.a.consultar(pedido);
  assert.equal(x.eventos[0].http_pdf, 302);
  assert.equal(x.eventos[0].bytes, 6);
  assert.equal(x.f.comandos.filter(m => m === 'Fetch.continueRequest').length, 2);
});

test('TO registra falha ao ler o corpo HTTP 200 e preserva a limpeza mesmo com exceção no clique', async t => {
  const x = await fixture(t, { erroLeitura: Error(privado), tetoPdfMs: 40 });
  await x.a.consultar(pedido);
  assert.equal(x.eventos[0].http_pdf, 200);
  assert.equal(x.eventos[0].falha_leitura, true);
  assert.ok(x.f.comandos.includes('Fetch.continueRequest'));
  const y = await fixture(t, { imprimir() { throw Error(privado); } });
  assert.equal((await y.a.consultar(pedido)).codigo, 'TO_ATO_INDETERMINADO_CONFERIR_RESERVA');
  assert.equal(y.eventos[0].etapa, 'IMPRIMIR');
  assert.equal(y.f.comandos.at(-1), 'Fetch.disable');
  const [dir] = await readdir(y.base);
  const arquivo = (await readdir(y.base + '/' + dir)).find(a => a.startsWith('falha-'));
  assert.doesNotMatch(JSON.stringify([x.eventos, y.eventos, await lerArquivo(y, arquivo)]), /SEGREDO|63112970000107|https:|cookie/i);
});

test('Confirmar sem certidão ou PDF que não confere: não reenvia', async t => {
  const parado = await fixture(t, { chega: false });
  assert.equal((await parado.a.consultar(pedido)).codigo, 'TO_CONFIRMAR_SEM_CERTIDAO_SEM_REENVIO');
  assert.deepEqual(await lerArquivo(parado, 'recusa.json'), { etapa: 'CONFIRMAR' });
  assert.equal((await parado.a.consultar(pedido)).codigo, 'TO_SEM_RESULTADO_GRAVADO');
  assert.equal(confirmar(parado.f), 1);assert.equal(parado.tokens(), 1);
  const outro = await fixture(t, { texto: TEXTO.replace('63.112.970/0001-07', '19.131.243/0001-97') });
  assert.equal((await outro.a.consultar(pedido)).codigo, 'TO_CERTIDAO_NAO_CONFERIDA_SEM_REENVIO');
  const casca = await fixture(t, { pdf: Buffer.from('<!doctype html><embed type="application/pdf">') });
  assert.equal((await casca.a.consultar(pedido)).codigo, 'TO_PDF_NAO_CAPTURADO_SEM_REENVIO');
});

test('sem autorização, ou livro ilegível: nada é reservado', async t => {
  for (const autorizacao of [async () => null, async () => { throw Error('ENOENT'); }]) {
    const base = await mkdtemp('/tmp/to-');t.after(() => rm(base, { recursive: true, force: true }));
    const a = criarAtendimentoTo({ base, emitir: true, autorizacao, token: async () => ({}), comChrome: async () => assert.fail('sem navegador') });
    assert.match((await a.consultar(pedido)).codigo, /^TO_(SEM_AUTORIZACAO_OU_TOKEN|AUTORIZACAO_INDISPONIVEL_SEM_ATO)$/);
    assert.deepEqual(await readdir(base), []);
  }
});

test('autorização autônoma TO respeita o teto do mês', async () => {
  let livro = '';
  const aut = criarAutorizacaoAutonomaTo({ livro: '/x', tetoUsd: 0.04, agora: () => Date.parse('2026-12-10T10:00:00Z'), ler: async () => livro, anexar: async (_f, l) => { livro += l; } });
  assert.ok(await aut({ pedido_id: 'a', documento: '1' }));assert.ok(await aut({ pedido_id: 'b', documento: '1' }));
  assert.equal(await aut({ pedido_id: 'c', documento: '1' }), null);
});

test('token TO aguenta consulta ilegível e devolve o gRecaptchaResponse', async () => {
  const pedidos = [];
  const seq = [{ errorId: 0, taskId: 1 }, 'HTML', { status: 'ready', cost: '0.0155', solution: { gRecaptchaResponse: 'tok'.repeat(10) } }];
  const fetchImpl = async (_u, o) => { pedidos.push(JSON.parse(o.body));const r = seq.shift();return { json: async () => { if (r === 'HTML') throw SyntaxError('<');return r; } }; };
  let t = 0;
  const token = criarTokenTo({ chave: 'k'.repeat(32), fetchImpl, dormir: async () => {}, agora: () => (t += 1000) });
  assert.deepEqual(await token({ url: ENTRADA_TO, sitekey: SITEKEY_TO }), { estado: 'TOKEN_PRONTO', token: 'tok'.repeat(10), custo_usd: '0.0155' });
  assert.deepEqual(pedidos[0].task, { type: 'RecaptchaV2TaskProxyless', websiteURL: ENTRADA_TO, websiteKey: SITEKEY_TO });
});
