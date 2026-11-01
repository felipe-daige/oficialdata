/** Piloto Chromium real com respostas interceptadas; não toca origem ou perfil autenticado. */
import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { observarPe, classificarPe, expressaoPe } from '../src/sefaz-pe/diagnostico.mjs';
import { expressaoFontesPortal } from '../src/sefaz-pe/fontes-portal.mjs';

const require = createRequire('/app/package.json');
const puppeteer = require('puppeteer-core');
const root = 'https://atendimento.sefaz.pe.gov.br/portalsefaz/piloto';
const child = 'https://atendimento.sefaz.pe.gov.br/lowcode/form/piloto';
const erro = 'https://sso.acesso.gov.br/login?state=SEGREDO';
const js = 'https://atendimento.sefaz.pe.gov.br/lowcode/forms/PilotoFormController.js';
let externa = 0;
const browser = await puppeteer.launch({ executablePath: '/usr/bin/google-chrome', headless: true,
  args: ['--no-sandbox', '--disable-background-networking', '--disable-component-update',
    '--no-first-run', '--no-default-browser-check'] });
try {
  async function preparar(page) {
    await page.setRequestInterception(true);
    page.on('request', req => {
      if (req.url() === root) return req.respond({ status: 200, contentType: 'text/html; charset=utf-8',
        body: `<iframe src="${child}"></iframe>` });
      if (req.url() === child) return req.respond({ status: 200, contentType: 'text/html; charset=utf-8',
        body: '<span>Olá, NOME PRIVADO</span><h1>Cadastro de Novo Contribuinte</h1>' +
          '<form action="/salvar?token=SEGREDO" method="post">' +
          '<input name="cpf" value="12345678909" required>' +
          '<input type="hidden" name="state" value="SEGREDO"><button ng-click="formatarCpnjCpfIe()">Cadastrar</button></form>' +
          `<script src="${js}"></script>` });
      if (req.url() === js) return req.respond({ status: 200, contentType: 'application/javascript',
        body: 'window.angular={element:()=>({scope:()=>({formatarCpnjCpfIe:function pesquisarNegativa(){throw Error("NAO_EXECUTAR")}})})};' });
      if (req.url() === erro) return req.respond({ status: 403, contentType: 'text/html; charset=utf-8',
        body: 'Erro: 403 Forbidden' });
      if (['https://atendimento.sefaz.pe.gov.br/favicon.ico', 'https://sso.acesso.gov.br/favicon.ico']
        .includes(req.url())) return req.respond({ status: 204 });
      // Nenhuma requisição é liberada para a rede. Requisição inesperada invalida o piloto.
      externa++;
      return req.abort();
    });
  }
  const page = await browser.newPage();
  await preparar(page);
  await page.goto(root, { waitUntil: 'load' });
  const r = await page.evaluate(expressaoPe);
  assert.equal(r.documentos.length, 2);
  assert.equal(r.documentos[0].frames[0].acessivel, true);
  assert.equal(r.documentos[1].marcadores.contaReconhecida, true);
  assert.equal(classificarPe(r)[1].estado, 'AGUARDANDO_CADASTRO_HUMANO');
  assert.doesNotMatch(JSON.stringify(r), /12345678909|NOME PRIVADO|SEGREDO/);
  assert.equal(r.documentos[1].formularios[0].campos.length, 3);
  const fontes = await page.evaluate(expressaoFontesPortal);
  assert.equal(fontes.handlers.length, 1);
  assert.equal(fontes.fontes[0].status, 200);
  assert.match(fontes.handlers[0].codigo, /pesquisarNegativa/);
  assert.doesNotMatch(JSON.stringify(fontes), /12345678909|NOME PRIVADO|SEGREDO/);
  const antiga = await browser.newPage();
  await preparar(antiga);
  await antiga.goto(erro, { waitUntil: 'load' });
  const ruim = await antiga.evaluate(`(${observarPe.toString()})()`);
  const estados = classificarPe({ documentos: [...ruim.documentos, ...r.documentos] });
  assert.equal(estados[0].estado, 'ERRO_AUTENTICACAO');
  assert.equal(estados.at(-1).estado, 'AGUARDANDO_CADASTRO_HUMANO');
  assert.ok(estados.every(e => !e.repetirLogin && !e.emitir));
  assert.equal(externa, 0);
  console.log(JSON.stringify({ chrome_real: true, fixture_interceptada: true, documentos: 2,
    iframe_lido: true, fontes_estaticas_e_handler_lidos: true,
    valores_excluidos: true, estado_cadastro: estados.at(-1).estado,
    erro_antigo_independente: true, requisicoes_liberadas_para_origem: 0, submissoes: 0 }));
} finally { await browser.close(); }
