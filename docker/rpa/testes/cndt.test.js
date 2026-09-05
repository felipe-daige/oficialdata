import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { deflateSync } from 'node:zlib';

import puppeteer from 'puppeteer-core';

/**
 * CNDT / TST — seletores e helpers contra o que foi MEDIDO a R$ 0 em 2026-09-01.
 *
 * O DOM abaixo reproduz a ESTRUTURA da view de emissão real (captura completa em
 * `assets-privados/referencias/cndt/emissao-view.html`, fora do git). Inline, como o `telaCriacaoLimpa`
 * do TJMG, para o teste rodar no MESMO runtime de produção sem depender de arquivo montado.
 *
 * O que estes testes existem para pegar:
 *  1. A escapada do `:` nos ids do JSF (`#gerarCertidaoForm\\:cpfCnpj`).
 *  2. O ramo de `validarForm()`: captcha próprio (#idCampoResposta) vs reCAPTCHA (#g-recaptcha-response).
 *  3. Os 3 estados do PDF — e que "POSITIVA COM EFEITOS DE NEGATIVA" é REGULAR, não "consta".
 *  4. A máscara do CPF/CNPJ (a origem tem onkeyup=formataCnpjCpf e espera mascarado).
 *
 * Roda contra chromium de verdade:
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 */
const seletores = JSON.parse(readFileSync(new URL('../seletores.json', import.meta.url), 'utf8'));
const cndt = seletores.alvos.cndt;

/** Estrutura medida da landing (`GET /inicio.faces`). */
const telaLanding = `<html><body>
<form id="j_id_jsp_992698495_2" name="j_id_jsp_992698495_2" method="post" action="/inicio.faces">
  <input type="submit" name="j_id_jsp_992698495_2:j_id_jsp_992698495_3" value="Emitir Certidão">
  <input type="submit" name="j_id_jsp_992698495_2:j_id_jsp_992698495_4" value="Validar Certidão">
  <input type="hidden" name="javax.faces.ViewState" value="abc123">
</form></body></html>`;

/** Estrutura medida da view de emissão (`gerarCertidaoForm`), ramo do captcha PRÓPRIO. */
const telaEmissaoPropria = `<html><body>
<form id="gerarCertidaoForm" name="gerarCertidaoForm" method="post" action="/inicio.faces">
  <input id="gerarCertidaoForm:podeFazerDownload" type="hidden" name="gerarCertidaoForm:podeFazerDownload" value="false">
  <div id="divFormulario">
    <input id="gerarCertidaoForm:cpfCnpj" type="text" name="gerarCertidaoForm:cpfCnpj" maxlength="18" onkeyup="javascript:formataCnpjCpf(this);">
    <img alt="Captcha para permitir a consulta." id="idImgBase64">
    <input type="text" name="resposta" id="idCampoResposta" style="text-transform: lowercase;">
    <input value="" name="tokenDesafio" id="tokenDesafio" type="hidden">
    <audio id="idAudioCaptcha"></audio>
  </div>
  <input id="gerarCertidaoForm:btnEmitirCertidao" name="gerarCertidaoForm:btnEmitirCertidao" type="button" value="Emitir Certidão"
    onclick="emitirCertidao();A4J.AJAX.Submit('gerarCertidaoForm',event,{});return false;">
  <input id="gerarCertidaoForm:btnEmitirCertidaoEEnviarPorEmail" name="gerarCertidaoForm:btnEmitirCertidaoEEnviarPorEmail" type="button" value="Enviar">
  <div style="display:none" id="divSucesso"><span id="mensagemSucessoCertidaoEmitida">Certidão EMITIDA com sucesso.</span></div>
  <div style="display:none" id="divErro"></div>
  <div id="mensagens"></div>
  <input type="hidden" name="javax.faces.ViewState" value="def456">
</form></body></html>`;

/** Ramo ALTERNATIVO: a origem serve reCAPTCHA v2 no lugar do captcha próprio. */
const telaEmissaoRecaptcha = `<html><body>
<form id="gerarCertidaoForm" name="gerarCertidaoForm">
  <input id="gerarCertidaoForm:cpfCnpj" type="text" name="gerarCertidaoForm:cpfCnpj" maxlength="18">
  <input id="gerarCertidaoForm:podeFazerDownload" type="hidden" value="false">
  <img id="idImgBase64">
  <div class="g-recaptcha"></div>
  <textarea id="g-recaptcha-response" name="g-recaptcha-response" style="display:none"></textarea>
  <input id="gerarCertidaoForm:btnEmitirCertidao" type="button" value="Emitir Certidão">
</form></body></html>`;

const comPagina = async (html, tarefa) => {
  const browser = await puppeteer.launch({
    executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/chromium',
    headless: true,
    args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-gpu', '--disable-crash-reporter', '--disable-breakpad'],
  });
  try {
    const page = await browser.newPage();
    await page.setContent(html);
    return await tarefa(page);
  } finally {
    await browser.close();
  }
};

// ── Função pura: máscara do documento ────────────────────────────────────────────

test('mascararDocumento devolve o formato que a origem espera', async () => {
  const { mascararDocumento } = await import('../src/cndt/emissao.js');

  assert.equal(mascararDocumento('12345678000195'), '12.345.678/0001-95');
  assert.equal(mascararDocumento('11.222.333/0001-81'), '11.222.333/0001-81');
  assert.equal(mascararDocumento('12345678909'), '123.456.789-09');
  assert.throws(() => mascararDocumento('123'), /CPF \(11\) ou CNPJ \(14/);
});

// ── Função pura: os 3 estados do PDF ─────────────────────────────────────────────

test('classePeloTexto separa os 3 estados, e "com efeitos de negativa" é REGULAR', async () => {
  const { classePeloTexto } = await import('../src/cndt/emissao.js');

  assert.equal(classePeloTexto('... CERTIDÃO NEGATIVA de Débitos Trabalhistas ...'), 'NEGATIVA');
  assert.equal(
    classePeloTexto('CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS EM NOME DE FULANO, COM EFEITOS DE NEGATIVA'),
    'POSITIVA_COM_EFEITO_NEGATIVA',
  );
  assert.equal(classePeloTexto('CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS em nome de ...'), 'POSITIVA');
  assert.equal(classePeloTexto('página de erro, timeout, qualquer coisa'), null);
});

// ── textoDoPdf: texto cru E stream FlateDecode ──────────────────────────────────

/** PDF mínimo com o texto dentro de um stream FlateDecode — como a certidão real pode vir. */
const pdfComprimido = (texto) => {
  const stream = deflateSync(Buffer.from(`BT (${texto}) Tj ET`, 'latin1'));

  return Buffer.concat([
    Buffer.from('%PDF-1.4\n1 0 obj\n<< /Length '.concat(stream.length, ' /Filter /FlateDecode >>\nstream\n'), 'latin1'),
    stream,
    Buffer.from('\nendstream\nendobj\n%%EOF', 'latin1'),
  ]);
};

test('textoDoPdf acha o marcador quando o texto está num stream comprimido', async () => {
  const { textoDoPdf, classePeloTexto } = await import('../src/cndt/emissao.js');

  const bytes = pdfComprimido('CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS');
  // sem inflar, o marcador não aparece nos bytes crus
  assert.equal(bytes.toString('latin1').includes('CERTIDÃO NEGATIVA'), false);

  assert.match(textoDoPdf(bytes), /CERTID[ÃA]O NEGATIVA/);
  assert.equal(classePeloTexto(textoDoPdf(bytes)), 'NEGATIVA');
});

test('textoDoPdf também lê o marcador quando o content stream NÃO está comprimido', async () => {
  const { textoDoPdf, classePeloTexto } = await import('../src/cndt/emissao.js');

  // content stream sem /Filter — o texto vem em operadores (...)Tj, como no PDF real, só que cru
  const bytes = Buffer.from(
    '%PDF-1.4\n1 0 obj\n<< /Length 90 >>\nstream\n'
    + 'BT /F1 12 Tf (CERTIDÃO POSITIVA DE DÉBITOS TRABALHISTAS) Tj (, COM EFEITOS DE NEGATIVA) Tj ET\n'
    + 'endstream\nendobj\n%%EOF',
    'latin1',
  );

  assert.equal(classePeloTexto(textoDoPdf(bytes)), 'POSITIVA_COM_EFEITO_NEGATIVA');
});

test('textoDoPdf ignora stream que não infla, sem lançar', async () => {
  const { textoDoPdf } = await import('../src/cndt/emissao.js');

  const bytes = Buffer.from('%PDF-1.4\nstream\n\x00\x01\x02lixo binário que não é zlib\nendstream\n%%EOF', 'latin1');
  assert.doesNotThrow(() => textoDoPdf(bytes));
});

test('textoDoPdf preserva o "Certidão nº" — o parser fino do número roda no Laravel (F5)', async () => {
  const { textoDoPdf } = await import('../src/cndt/emissao.js');

  const bytes = pdfComprimido('CERTIDÃO NEGATIVA DE DÉBITOS TRABALHISTAS Certidão nº: 73893848/2026 Expedição: 01/09/2026');
  const texto = textoDoPdf(bytes);

  // o contêiner NÃO extrai mais o número (saiu daqui na F5) — só garante que ele chega inteiro
  // ao Laravel, que aplica `CndtFonte::codigoValidador()` (a mesma regex que valida).
  assert.match(texto, /Certidão nº:\s*73893848\/2026/);
});

// ── classificarErroEmissao: mensagem da tela → código ───────────────────────────

test('classificarErroEmissao separa captcha recusado, sessão expirada e o resto', async () => {
  const { classificarErroEmissao } = await import('../src/cndt/emissao.js');

  assert.deepEqual(
    classificarErroEmissao('Os caracteres digitados não conferem com a imagem.'),
    { codigo: 'CAPTCHA_RECUSADO', recuperavel: true },
  );
  assert.deepEqual(
    classificarErroEmissao('Código de segurança inválido'),
    { codigo: 'CAPTCHA_RECUSADO', recuperavel: true },
  );
  assert.deepEqual(
    classificarErroEmissao('Sua sessão expirou. ViewState não encontrado.'),
    { codigo: 'SESSAO_EXPIRADA', recuperavel: true },
  );
  assert.deepEqual(
    classificarErroEmissao('Ocorreu um erro inesperado no processamento.'),
    { codigo: 'FORMA_INESPERADA', recuperavel: false },
  );
  assert.deepEqual(
    classificarErroEmissao(''),
    { codigo: 'FORMA_INESPERADA', recuperavel: false },
  );
});

// ── O caminho do PDF entregue ao Laravel começa em `rpa/`, não `app/rpa/` ───────

test('o módulo devolve o PDF num caminho relativo a storage/app começando em rpa/', async () => {
  // 🔴 `ComprovanteArquivador::adotarArquivoDoRpa` recusa caminho que não começa em `rpa/`.
  // Mesma convenção do tjmg/certidao.js (`caminhoRelativo: rpa/tjmg/...`). Trava por leitura do
  // fonte porque `emitir()` exige chromium + a trava de emissão ligada.
  const fonte = readFileSync(new URL('../src/cndt/emissao.js', import.meta.url), 'utf8');

  assert.match(fonte, /pdfCaminhoLaravel:\s*join\('rpa',\s*rel\)/);
  assert.equal(/join\('app\/rpa'/.test(fonte), false, "não pode voltar para join('app/rpa', rel)");
});

// ── Seletores contra o JSON ─────────────────────────────────────────────────────

test('o bloco alvos.cndt existe e traz as chaves que o módulo usa', () => {
  assert.ok(cndt, 'seletores.json precisa de alvos.cndt');
  for (const k of ['urls', 'landing', 'emissao', 'resultado', 'pdf']) {
    assert.ok(cndt[k], `alvos.cndt.${k} ausente`);
  }
  for (const k of ['cpfCnpj', 'resposta', 'tokenDesafio', 'imagemCaptcha', 'emitir', 'podeFazerDownload']) {
    assert.ok(cndt.emissao[k]?.css, `alvos.cndt.emissao.${k}.css ausente`);
  }
  assert.equal(cndt.resultado.mensagemSucessoTexto.textoEsperado, 'Certidão EMITIDA com sucesso.');
});

// ── Seletores contra a estrutura medida ────────────────────────────────────────

test('todo seletor crítico da emissão casa na estrutura medida', async () => {
  await comPagina(telaEmissaoPropria, async (page) => {
    for (const [nome, def] of Object.entries(cndt.emissao)) {
      if (!def.critico) continue;
      const achou = await page.evaluate((css) => document.querySelectorAll(css).length, def.css);
      assert.ok(achou > 0, `seletor crítico emissao.${nome} (${def.css}) não casou`);
    }
    // Únicos no DOM — um duplicado quebraria a leitura do desafio.
    for (const k of ['imagemCaptcha', 'tokenDesafio', 'podeFazerDownload', 'resposta', 'emitir']) {
      const n = await page.evaluate((css) => document.querySelectorAll(css).length, cndt.emissao[k].css);
      assert.equal(n, 1, `${k} tem de ser único`);
    }
  });
});

test('a landing traz o botão "Emitir Certidão" e o ViewState', async () => {
  await comPagina(telaLanding, async (page) => {
    const valor = await page.evaluate((css) => document.querySelector(css)?.value ?? null, cndt.landing.emitir.css);
    assert.equal(valor, 'Emitir Certidão');
    const vs = await page.evaluate((css) => document.querySelectorAll(css).length, cndt.landing.viewstate.css);
    assert.equal(vs, 1);
  });
});

test('detecção de ramo: próprio quando há #idCampoResposta, reCAPTCHA quando não', async () => {
  await comPagina(telaEmissaoPropria, async (page) => {
    const proprio = await page.evaluate((css) => document.querySelector(css) !== null, cndt.emissao.resposta.css);
    assert.ok(proprio, '#idCampoResposta tem de existir no ramo que o F1 resolve');
  });

  await comPagina(telaEmissaoRecaptcha, async (page) => {
    const proprio = await page.evaluate((css) => document.querySelector(css) !== null, cndt.emissao.resposta.css);
    const recaptcha = await page.evaluate((css) => document.querySelector(css) !== null, cndt.emissao.recaptchaResponse.css);
    assert.equal(proprio, false);
    assert.equal(recaptcha, true, '#g-recaptcha-response marca o ramo alternativo');
  });
});

// ── Invariante 1: sem marcador positivo, não é "emitida" ───────────────────────

test('#divSucesso nasce oculto — sucesso só depois do a4j', async () => {
  await comPagina(telaEmissaoPropria, async (page) => {
    const visivel = await page.evaluate((css) => {
      const e = document.querySelector(css);
      if (!e) return false;
      const st = getComputedStyle(e);
      return st.display !== 'none' && st.visibility !== 'hidden' && e.getClientRects().length > 0;
    }, cndt.resultado.sucesso.css);
    assert.equal(visivel, false, '#divSucesso visível na carga limpa seria um falso "emitida"');
  });
});

// ── preencher() escreve por atribuição (maxlength não trunca value) ────────────

test('escrever no cpfCnpj por atribuição não é truncado pelo maxlength=18', async () => {
  await comPagina(telaEmissaoPropria, async (page) => {
    const mascara = '12.345.678/0001-95'; // 18 chars, no limite
    const len = await page.evaluate((css, v) => {
      const c = document.querySelector(css);
      c.value = v;
      return c.value.length;
    }, cndt.emissao.cpfCnpj.css, mascara);
    assert.equal(len, mascara.length);
  });
});

// ── O regex do pfnc ────────────────────────────────────────────────────────────

test('o regex do pfnc extrai o número da navegação de download', () => {
  const re = new RegExp(cndt.resultado.pfnc.regex);
  const m = "window.parent.location = '/emissaoCertidao?pfnc=25523017515160096';".match(re);
  assert.equal(m?.[1], '25523017515160096');
});
