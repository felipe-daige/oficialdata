import assert from 'node:assert/strict';
import test from 'node:test';

import puppeteer from 'puppeteer-core';

/**
 * 🔴 O teste que existe por causa de um erro real.
 *
 * A primeira versão do login usava `page.type()` e concluiu que a senha da conta (14 caracteres)
 * não cabia no campo do portal (`#txtSenha`, `maxlength="10"`) — e chegou a BLOQUEAR o login por
 * isso. Estava errado: `maxlength` restringe entrada do usuário (teclado, colagem) e **não**
 * restringe atribuição programática. O `value` inteiro é o que o WebForms serializa no postback.
 *
 * Rodar contra chromium de verdade, e não contra uma suposição:
 *   docker exec oficialdata-rpa-1 sh -c 'cd /app && node --test "testes/*.test.js"'
 */
const comBrowser = async (tarefa) => {
  const browser = await puppeteer.launch({
    executablePath: process.env.RPA_CHROMIUM ?? '/usr/bin/chromium',
    headless: true,
    args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-gpu', '--disable-crash-reporter', '--disable-breakpad'],
  });

  try {
    return await tarefa(browser);
  } finally {
    await browser.close();
  }
};

// 14 caracteres sintéticos: nenhuma credencial real entra em arquivo de teste.
const SENHA = 'ABCDEFGHIJKLMN';
const CAMPO = '<input id="s" type="password" maxlength="10">';

test('page.type() TRUNCA no maxlength — é este o comportamento que enganou', async () => {
  const chars = await comBrowser(async (b) => {
    const p = await b.newPage();
    await p.setContent(CAMPO);
    await p.type('#s', SENHA);
    return p.$eval('#s', (e) => e.value.length);
  });

  assert.equal(chars, 10);
});

test('atribuição de value passa a senha INTEIRA, apesar do maxlength', async () => {
  const chars = await comBrowser(async (b) => {
    const p = await b.newPage();
    await p.setContent(CAMPO);
    await p.evaluate((v) => {
      const campo = document.querySelector('#s');
      campo.value = v;
    }, SENHA);
    return p.$eval('#s', (e) => e.value.length);
  });

  assert.equal(chars, SENHA.length);
});

test('o form serializa os 14 caracteres — é isso que chega no servidor', async () => {
  const serializado = await comBrowser(async (b) => {
    const p = await b.newPage();
    await p.setContent(`<form id="f"><input name="txtSenha" id="s" type="password" maxlength="10"></form>`);
    await p.evaluate((v) => {
      document.querySelector('#s').value = v;
    }, SENHA);

    // `FormData` é exatamente o que o navegador manda no POST do WebForms.
    return p.evaluate(() => new FormData(document.querySelector('#f')).get('txtSenha'));
  });

  assert.equal(serializado, SENHA, 'o maxlength não sobrevive à serialização do formulário');
});
