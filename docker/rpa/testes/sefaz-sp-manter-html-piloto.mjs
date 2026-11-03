/** Chrome real com TODAS as respostas locais: login200 não é sessão autenticada. */
import assert from 'node:assert/strict';
import { expressaoGetManutencaoSp, classificarManutencaoSp, EMISSOR_SP } from '../src/sefaz-sp/manter.mjs';
import { comChromeHonesto } from '/app/src/navegador-honesto.js';
const autenticado = '<form id="formEmitir"><select id="tipoDocumento"></select></form><button>Sair</button>';
const login = '<h1>Identifique-se no gov.br</h1><input id="accountId"><button>Continuar</button>';
let corpo = autenticado, http = 200, pedidos = 0;
await comChromeHonesto('sp-manter-html-local', async page => {
  await page.setRequestInterception(true);
  page.on('request', r => { pedidos++;return r.respond({ status: http, contentType: 'text/html', body: corpo }); });
  await page.goto(EMISSOR_SP, { waitUntil: 'domcontentloaded' });
  const resultados = [];
  for (const [nome, conteudo, status, esperado] of [
    ['autenticado200', autenticado, 200, 'APLICACAO_ATIVA'],
    ['login200_com_dom_anterior_autenticado', login, 200, 'VERIFICACAO_INDETERMINADA'],
    ['erro200', '<h1>HTTP ERROR 500</h1>', 200, 'VERIFICACAO_INDETERMINADA'],
    ['falha503', '<h1>Indisponível</h1>', 503, 'VERIFICACAO_INDETERMINADA'],
  ]) {
    corpo = conteudo;http = status;
    const r = JSON.parse(await page.evaluate(expressaoGetManutencaoSp));
    assert.equal(classificarManutencaoSp(r), esperado);
    // A página anterior continua com Sair. A decisão depende da NOVA resposta HTTP.
    assert.equal(await page.$eval('button', e => e.textContent), 'Sair');
    resultados.push({ caso: nome, estado: classificarManutencaoSp(r), http: r.http, formulario: r.formulario, sair: r.sair });
  }
  console.log(JSON.stringify({ estado: 'PILOTO_HTML_LOCAL_APROVADO', resultados, pedidos_interceptados: pedidos, rede_real: 0, emissao: false }));
});
